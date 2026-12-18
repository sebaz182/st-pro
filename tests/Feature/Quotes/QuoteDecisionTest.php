<?php

use App\Actions\Quotes\AcceptQuote;
use App\Actions\Quotes\CreateQuote;
use App\Actions\Quotes\DiscardQuoteDraft;
use App\Actions\Quotes\ExpireQuotes;
use App\Actions\Quotes\RejectQuote;
use App\Actions\Quotes\ReviseQuote;
use App\Actions\Quotes\SaveQuoteDraft;
use App\Actions\Quotes\SendQuote;
use App\Enums\PermissionName;
use App\Enums\QuoteDecisionChannel;
use App\Enums\QuoteKind;
use App\Enums\QuoteStatus;
use App\Enums\WorkOrderOutcome;
use App\Enums\WorkOrderStatus;
use App\Events\QuoteDecided;
use App\Events\QuoteSent;
use App\Exceptions\StaleWorkOrderException;
use App\Models\Quote;
use App\Models\User;
use App\Models\WorkOrder;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/Support.php';

beforeEach(function () {
    seedPermissions();
    $this->admin = User::factory()->admin()->create();
});

function acceptAtCounter(User $actor, WorkOrder $order, Quote $quote, bool $late = false): Quote
{
    return app(AcceptQuote::class)->handle($actor, $order, $quote, QuoteDecisionChannel::Counter, acceptLate: $late);
}

function rejectAtCounter(User $actor, WorkOrder $order, Quote $quote, ?string $reason = null): Quote
{
    return app(RejectQuote::class)->handle($actor, $order, $quote, QuoteDecisionChannel::Counter, $reason);
}

test('aceptar en el mostrador pasa la OT a reparación y registra la decisión', function () {
    Event::fake([QuoteDecided::class]);
    $order = diagnosedOrder();
    $quote = sendQuoteFor($order, $this->admin);

    $this->actingAs($this->admin)->post(route('work-orders.quotes.accept', [$order, $quote]), ['channel' => 'phone'])
        ->assertRedirect(route('work-orders.show', $order))->assertSessionHas('success');

    $quote->refresh();
    expect($quote->status)->toBe(QuoteStatus::Accepted)->and($quote->decision_channel)->toBe(QuoteDecisionChannel::Phone)
        ->and($quote->decided_by)->toBe($this->admin->id)->and($quote->decided_at)->not->toBeNull()
        ->and($quote->decision_ip)->toBeNull()->and($quote->accepted_late)->toBeFalse()
        ->and($order->fresh()->status)->toBe(WorkOrderStatus::InRepair)
        ->and(Activity::query()->where('event', 'quote_accepted')->where('subject_id', $quote->id)->where('causer_id', $this->admin->id)->exists())->toBeTrue();
    Event::assertDispatched(QuoteDecided::class);
});

test('aceptar desde el link público guarda la IP, sin usuario y sin causante', function () {
    $order = diagnosedOrder();
    $quote = sendQuoteFor($order, $this->admin);

    $this->actingAs($this->admin);
    app(AcceptQuote::class)->handle(null, $order, $quote, QuoteDecisionChannel::PublicLink, '203.0.113.7');

    $quote->refresh();
    $log = Activity::query()->where('event', 'quote_accepted')->where('subject_id', $quote->id)->first();
    expect($quote->decided_by)->toBeNull()->and($quote->decision_ip)->toBe('203.0.113.7')->and($quote->decision_channel)->toBe(QuoteDecisionChannel::PublicLink)
        ->and($log->causer_id)->toBeNull()->and($log->properties['ip'])->toBe('203.0.113.7');
});

test('solo la decisión por el link va sin usuario', function () {
    $order = diagnosedOrder();
    $quote = sendQuoteFor($order, $this->admin);

    app(AcceptQuote::class)->handle(null, $order, $quote, QuoteDecisionChannel::Counter);
})->throws(LogicException::class);

test('el canal public_link nunca lo registra el personal por HTTP', function () {
    $order = diagnosedOrder();
    $quote = sendQuoteFor($order, $this->admin);

    $this->actingAs($this->admin)->postJson(route('work-orders.quotes.accept', [$order, $quote]), ['channel' => 'public_link'])
        ->assertUnprocessable()->assertJsonValidationErrors('channel');
    $this->actingAs($this->admin)->postJson(route('work-orders.quotes.reject', [$order, $quote]), [])->assertUnprocessable();
    expect($quote->fresh()->status)->toBe(QuoteStatus::Sent);
});

test('el doble clic: la segunda decisión da 409 y no cambia nada', function () {
    $order = diagnosedOrder();
    $quote = sendQuoteFor($order, $this->admin);
    $this->actingAs($this->admin)->post(route('work-orders.quotes.accept', [$order, $quote]), ['channel' => 'counter']);

    $this->actingAs($this->admin)->postJson(route('work-orders.quotes.accept', [$order, $quote]), ['channel' => 'counter'])->assertStatus(409);
    $this->actingAs($this->admin)->postJson(route('work-orders.quotes.reject', [$order, $quote]), ['channel' => 'counter'])->assertStatus(409);

    expect($quote->fresh()->status)->toBe(QuoteStatus::Accepted)->and($order->fresh()->status)->toBe(WorkOrderStatus::InRepair);
});

test('rechazar un inicial deja la OT lista con quote_rejected y el motivo', function () {
    $order = diagnosedOrder();
    $quote = sendQuoteFor($order, $this->admin);

    $this->actingAs($this->admin)->post(route('work-orders.quotes.reject', [$order, $quote]), ['channel' => 'counter', 'reason' => ' Le resultó caro '])
        ->assertRedirect()->assertSessionHas('success');

    $order->refresh();
    expect($quote->fresh()->status)->toBe(QuoteStatus::Rejected)->and($quote->fresh()->rejection_reason)->toBe('Le resultó caro')
        ->and($order->status)->toBe(WorkOrderStatus::ReadyForPickup)->and($order->outcome)->toBe(WorkOrderOutcome::QuoteRejected)
        ->and($order->ready_at)->not->toBeNull();
});

test('rechazar una ampliación vuelve a reparación y deja el motivo opcional', function () {
    $order = WorkOrder::factory()->inRepair()->create(['diagnosis_fee' => 5000]);
    $extension = sendQuoteFor($order, $this->admin);

    expect($extension->kind)->toBe(QuoteKind::Extension)->and($extension->deduction_amount)->toBe('0.00')
        ->and($order->fresh()->status)->toBe(WorkOrderStatus::AwaitingApproval);

    rejectAtCounter($this->admin, $order, $extension);

    expect($order->fresh()->status)->toBe(WorkOrderStatus::InRepair)->and($order->fresh()->outcome)->toBeNull()
        ->and($extension->fresh()->rejection_reason)->toBeNull();
});

test('aceptar una ampliación vuelve a reparación', function () {
    $order = WorkOrder::factory()->inRepair()->create();
    $extension = sendQuoteFor($order, $this->admin);

    acceptAtCounter($this->admin, $order, $extension);

    expect($order->fresh()->status)->toBe(WorkOrderStatus::InRepair)->and($extension->fresh()->status)->toBe(QuoteStatus::Accepted);
});

test('la revisión de un pendiente comparte número, pasa el anterior a reemplazado y deja la OT donde está', function () {
    Event::fake([QuoteSent::class]);
    $order = diagnosedOrder();
    $first = sendQuoteFor($order, $this->admin);

    $this->actingAs($this->admin)->post(route('work-orders.quotes.revise', [$order, $first]))->assertRedirect();
    $draft = Quote::query()->where('status', 'draft')->firstOrFail();

    expect($draft->number)->toBe($first->number)->and($draft->revision)->toBe(2)->and($draft->previous_quote_id)->toBe($first->id)
        ->and($draft->lines)->toHaveCount(2)->and($draft->total)->toBe($first->total)
        ->and($first->fresh()->status)->toBe(QuoteStatus::Sent);

    $second = app(SendQuote::class)->handle($this->admin, $order, $draft);

    expect($second->code)->toBe('P-000001/2')->and($first->fresh()->status)->toBe(QuoteStatus::Superseded)
        ->and($order->fresh()->status)->toBe(WorkOrderStatus::AwaitingApproval)
        ->and($order->pendingQuote->id)->toBe($second->id)
        ->and(Activity::query()->where('event', 'quote_superseded')->where('subject_id', $first->id)->exists())->toBeTrue();
    Event::assertDispatchedTimes(QuoteSent::class, 2);
});

test('la revisión de un vencido lo reemplaza y no quedan dos pendientes', function () {
    $order = diagnosedOrder();
    $first = sendQuoteFor($order, $this->admin);
    $first->forceFill(['status' => QuoteStatus::Expired])->save();

    $draft = app(ReviseQuote::class)->handle($this->admin, $order, $first);
    $second = app(SendQuote::class)->handle($this->admin, $order, $draft);

    expect($first->fresh()->status)->toBe(QuoteStatus::Superseded)
        ->and(Quote::query()->where('work_order_id', $order->id)->pending()->count())->toBe(1)
        ->and($second->status)->toBe(QuoteStatus::Sent);
});

test('desde quote_rejected se revisa, y al enviar se limpia el resultado y la OT vuelve a esperar aprobación', function () {
    $order = diagnosedOrder();
    $first = sendQuoteFor($order, $this->admin);
    rejectAtCounter($this->admin, $order, $first, 'Caro');

    $draft = app(ReviseQuote::class)->handle($this->admin, $order, $first);
    app(SaveQuoteDraft::class)->handle($this->admin, $order, $draft, quotePayload(['lines' => [['kind' => 'labor', 'description' => 'Mano de obra', 'quantity' => '1', 'unit_price' => '5000']]]));
    $second = app(SendQuote::class)->handle($this->admin, $order, $draft->refresh());

    $order->refresh();
    expect($order->status)->toBe(WorkOrderStatus::AwaitingApproval)->and($order->outcome)->toBeNull()->and($order->ready_at)->toBeNull()
        ->and($first->fresh()->status)->toBe(QuoteStatus::Rejected)
        ->and($second->code)->toBe('P-000001/2');

    acceptAtCounter($this->admin, $order, $second);
    expect($order->fresh()->status)->toBe(WorkOrderStatus::InRepair);
});

test('no se revisa en otros estados ni un presupuesto que no corresponde', function () {
    $order = diagnosedOrder();
    $first = sendQuoteFor($order, $this->admin);
    acceptAtCounter($this->admin, $order, $first);

    expect(fn () => app(ReviseQuote::class)->handle($this->admin, $order, $first))->toThrow(StaleWorkOrderException::class);

    $rejectedOrder = diagnosedOrder();
    $a = sendQuoteFor($rejectedOrder, $this->admin);
    rejectAtCounter($this->admin, $rejectedOrder, $a);
    $draft = app(ReviseQuote::class)->handle($this->admin, $rejectedOrder, $a);
    // The draft is open: a second revision from the same quote is refused.
    expect(fn () => app(ReviseQuote::class)->handle($this->admin, $rejectedOrder, $a))->toThrow(ValidationException::class);
    expect($draft->revision)->toBe(2);
});

test('una revisión no se envía si el anterior ya se decidió: la OT cambió', function () {
    $order = diagnosedOrder();
    $first = sendQuoteFor($order, $this->admin);
    $draft = app(ReviseQuote::class)->handle($this->admin, $order, $first);
    app(SaveQuoteDraft::class)->handle($this->admin, $order, $draft, quotePayload());

    // The client accepts from the link while the revision is being prepared.
    app(AcceptQuote::class)->handle(null, $order, $first, QuoteDecisionChannel::PublicLink, '198.51.100.1');

    expect(Quote::query()->whereKey($draft->id)->exists())->toBeFalse('aceptar descarta la revisión en preparación')
        ->and($order->fresh()->status)->toBe(WorkOrderStatus::InRepair);
});

test('rechazar un inicial conserva el borrador de su revisión; rechazar una ampliación lo descarta', function () {
    $order = diagnosedOrder();
    $first = sendQuoteFor($order, $this->admin);
    $draft = app(ReviseQuote::class)->handle($this->admin, $order, $first);
    rejectAtCounter($this->admin, $order, $first);

    expect($draft->fresh())->not->toBeNull()->and($order->fresh()->status)->toBe(WorkOrderStatus::ReadyForPickup);

    $repair = WorkOrder::factory()->inRepair()->create();
    $extension = sendQuoteFor($repair, $this->admin);
    $extDraft = app(ReviseQuote::class)->handle($this->admin, $repair, $extension);
    rejectAtCounter($this->admin, $repair, $extension);

    expect(Quote::query()->whereKey($extDraft->id)->exists())->toBeFalse();
});

test('un presupuesto vencido exige confirmar la aceptación fuera de término y queda en el log', function () {
    $order = diagnosedOrder();
    $quote = sendQuoteFor($order, $this->admin);
    $quote->forceFill(['status' => QuoteStatus::Expired])->save();

    $this->actingAs($this->admin)->postJson(route('work-orders.quotes.accept', [$order, $quote]), ['channel' => 'phone'])
        ->assertUnprocessable()->assertJsonValidationErrors('accept_late');
    expect($quote->fresh()->status)->toBe(QuoteStatus::Expired);

    $this->actingAs($this->admin)->post(route('work-orders.quotes.accept', [$order, $quote]), ['channel' => 'phone', 'accept_late' => true])->assertRedirect();

    $quote->refresh();
    expect($quote->status)->toBe(QuoteStatus::Accepted)->and($quote->accepted_late)->toBeTrue()
        ->and(Activity::query()->where('event', 'quote_accepted_late')->where('subject_id', $quote->id)->exists())->toBeTrue()
        ->and($order->fresh()->status)->toBe(WorkOrderStatus::InRepair);
});

test('un enviado con la fecha vencida se trata como vencido aunque el comando no haya corrido', function () {
    $order = diagnosedOrder();
    $quote = sendQuoteFor($order, $this->admin);
    $quote->forceFill(['valid_until' => now()->subDay()->toDateString()])->save();

    expect($quote->fresh()->isEffectivelyExpired())->toBeTrue();
    expect(fn () => acceptAtCounter($this->admin, $order, $quote))->toThrow(ValidationException::class);
    // The client from the link can neither accept nor reject it.
    expect(fn () => app(AcceptQuote::class)->handle(null, $order, $quote, QuoteDecisionChannel::PublicLink, '198.51.100.1'))->toThrow(StaleWorkOrderException::class);
    expect(fn () => app(RejectQuote::class)->handle(null, $order, $quote, QuoteDecisionChannel::PublicLink, null, '198.51.100.1'))->toThrow(StaleWorkOrderException::class);

    // The staff can reject it without confirmation and accept it out of term.
    acceptAtCounter($this->admin, $order, $quote, late: true);
    expect($quote->fresh()->accepted_late)->toBeTrue();
});

test('un vencido se puede rechazar en el mostrador', function () {
    $order = diagnosedOrder();
    $quote = sendQuoteFor($order, $this->admin);
    $quote->forceFill(['status' => QuoteStatus::Expired])->save();

    rejectAtCounter($this->admin, $order, $quote);

    expect($quote->fresh()->status)->toBe(QuoteStatus::Rejected);
});

test('ExpireQuotes vence solo los enviados con la validez terminada y deja el evento sin causante', function () {
    $order = diagnosedOrder();
    $past = sendQuoteFor($order, $this->admin);
    $past->forceFill(['valid_until' => now()->subDay()->toDateString()])->save();
    $today = sendQuoteFor(diagnosedOrder(), $this->admin);
    $today->forceFill(['valid_until' => now()->toDateString()])->save();
    $future = sendQuoteFor(diagnosedOrder(), $this->admin);

    $count = app(ExpireQuotes::class)->handle();

    expect($count)->toBe(1)->and($past->fresh()->status)->toBe(QuoteStatus::Expired)
        ->and($today->fresh()->status)->toBe(QuoteStatus::Sent)->and($future->fresh()->status)->toBe(QuoteStatus::Sent)
        ->and($order->fresh()->status)->toBe(WorkOrderStatus::AwaitingApproval)
        ->and(Activity::query()->where('event', 'quote_expired')->where('subject_id', $past->id)->whereNull('causer_id')->exists())->toBeTrue()
        ->and(app(ExpireQuotes::class)->handle())->toBe(0);
});

test('workshop:daily vence los presupuestos y está programado a las 00:15', function () {
    $quote = sendQuoteFor(diagnosedOrder(), $this->admin);
    $quote->forceFill(['valid_until' => now()->subDays(2)->toDateString()])->save();

    $this->artisan('workshop:daily')->expectsOutputToContain('1')->assertSuccessful();

    expect($quote->fresh()->status)->toBe(QuoteStatus::Expired);

    $event = collect(app(Schedule::class)->events())
        ->first(fn ($e) => str_contains($e->command, 'workshop:daily'));
    expect($event)->not->toBeNull()->and($event->expression)->toBe('15 0 * * *')->and($event->withoutOverlapping)->toBeTrue();
});

test('la validez termina al final de ese día: hoy todavía vale', function () {
    $order = diagnosedOrder();
    $quote = sendQuoteFor($order, $this->admin);
    $quote->forceFill(['valid_until' => now()->toDateString()])->save();

    expect($quote->fresh()->isEffectivelyExpired())->toBeFalse();

    Carbon::setTestNow(now()->addDay()->addHour());
    expect($quote->fresh()->isEffectivelyExpired())->toBeTrue();
    Carbon::setTestNow();
});

test('retirar con un presupuesto pendiente lo rechaza con el motivo del retiro', function () {
    $order = diagnosedOrder();
    $quote = sendQuoteFor($order, $this->admin);

    $this->actingAs($this->admin)->post(route('work-orders.withdraw', $order), ['reason' => 'No le conviene'])->assertRedirect();

    $quote->refresh();
    expect($quote->status)->toBe(QuoteStatus::Rejected)->and($quote->decision_channel)->toBe(QuoteDecisionChannel::Counter)
        ->and($quote->decided_by)->toBe($this->admin->id)->and($quote->rejection_reason)->toBe('Retiro sin reparar: No le conviene')
        ->and($order->fresh()->outcome)->toBe(WorkOrderOutcome::Withdrawn)->and($order->fresh()->status)->toBe(WorkOrderStatus::ReadyForPickup);
});

test('retirar con un presupuesto aceptado (esperando una ampliación) da 422 y no cambia nada', function () {
    $order = diagnosedOrder();
    $first = sendQuoteFor($order, $this->admin);
    acceptAtCounter($this->admin, $order, $first);
    $extension = sendQuoteFor($order, $this->admin);

    $this->actingAs($this->admin)->postJson(route('work-orders.withdraw', $order), [])->assertUnprocessable()->assertJsonValidationErrors('work_order');

    expect($extension->fresh()->status)->toBe(QuoteStatus::Sent)->and($order->fresh()->status)->toBe(WorkOrderStatus::AwaitingApproval);

    // The way out: reject the extension and mark the work order ready.
    rejectAtCounter($this->admin, $order, $extension);
    $this->actingAs($this->admin)->post(route('work-orders.ready', $order), ['outcome' => 'repaired', 'work_performed' => 'Listo'])->assertRedirect();
    expect($order->fresh()->status)->toBe(WorkOrderStatus::ReadyForPickup);
});

test('anular, marcar lista y retirar borran el borrador abierto', function (string $how) {
    $order = diagnosedOrder();
    app(CreateQuote::class)->handle($this->admin, $order);

    match ($how) {
        'cancel' => $this->actingAs($this->admin)->post(route('work-orders.cancel', $order), ['reason' => 'Error de carga']),
        'ready' => $this->actingAs($this->admin)->post(route('work-orders.ready', $order), ['outcome' => 'no_fault_found']),
        'withdraw' => $this->actingAs($this->admin)->post(route('work-orders.withdraw', $order)),
    };

    expect(Quote::query()->where('work_order_id', $order->id)->count())->toBe(0)
        ->and(Activity::query()->where('event', 'quote_discarded')->exists())->toBeTrue();
})->with(['cancel', 'ready', 'withdraw']);

test('marcar lista desde reparación borra el borrador de una ampliación', function () {
    $order = WorkOrder::factory()->inRepair()->create();
    app(CreateQuote::class)->handle($this->admin, $order);

    $this->actingAs($this->admin)->post(route('work-orders.ready', $order), ['outcome' => 'repaired', 'work_performed' => 'Hecho'])->assertRedirect();

    expect(Quote::query()->where('work_order_id', $order->id)->count())->toBe(0);
});

test('la OT que cambió bajo el presupuesto da 409 al guardar o enviar', function () {
    $order = diagnosedOrder();
    $draft = app(CreateQuote::class)->handle($this->admin, $order);
    $order->forceFill(['status' => WorkOrderStatus::WaitingParts])->save();

    $this->actingAs($this->admin)->putJson(route('work-orders.quotes.update', [$order, $draft]), quotePayload())->assertStatus(409);
    $this->actingAs($this->admin)->postJson(route('work-orders.quotes.send', [$order, $draft]))->assertStatus(409);
});

test('un solo pendiente y un solo borrador por OT a lo largo del flujo', function () {
    $order = diagnosedOrder();
    $a = sendQuoteFor($order, $this->admin);
    $b = app(SendQuote::class)->handle($this->admin, $order, app(SaveQuoteDraft::class)->handle(
        $this->admin,
        $order,
        $d = app(ReviseQuote::class)->handle($this->admin, $order, $a),
        quotePayload(),
    )->refresh());

    expect($d->id)->toBe($b->id)
        ->and(Quote::query()->where('work_order_id', $order->id)->pending()->count())->toBe(1)
        ->and(Quote::query()->where('work_order_id', $order->id)->drafts()->count())->toBe(0);
});

test('la ficha de la OT manda los presupuestos y las acciones disponibles según permiso y estado', function () {
    $order = diagnosedOrder();
    $tech = userWithPermissions([PermissionName::WorkOrdersView, PermissionName::WorkOrdersQuote]);

    expect($order->availableActions($tech))->toMatchArray(['create_quote' => true, 'create_extension' => false, 'edit_quote' => false, 'revise_quote' => false, 'decide_quote' => false]);

    $draft = app(CreateQuote::class)->handle($this->admin, $order);
    $order->refresh()->unsetRelations();
    expect($order->availableActions($tech))->toMatchArray(['create_quote' => false, 'edit_quote' => true, 'discard_quote' => true]);

    app(SaveQuoteDraft::class)->handle($this->admin, $order, $draft, quotePayload());
    app(SendQuote::class)->handle($this->admin, $order, $draft->refresh());
    $order->refresh()->unsetRelations();
    $reception = userWithPermissions([PermissionName::WorkOrdersView, PermissionName::WorkOrdersDecide]);

    expect($order->availableActions($tech))->toMatchArray(['create_quote' => false, 'edit_quote' => false, 'revise_quote' => true, 'decide_quote' => false])
        ->and($order->availableActions($reception))->toMatchArray(['revise_quote' => false, 'decide_quote' => true]);

    $this->actingAs($this->admin)->get(route('work-orders.show', $order))
        ->assertInertia(fn ($page) => $page->has('quotes', 1)->has('quote_channels', 4)->where('quotes.0.status', 'sent')->where('quotes.0.can.accept', true)
            ->missing('quotes.0.snapshot')->missing('quotes.0.decision_ip'));
});

test('el filtro quote_expired del listado trae las OT esperando aprobación con el presupuesto vencido', function () {
    $expired = diagnosedOrder();
    $q1 = sendQuoteFor($expired, $this->admin);
    $q1->forceFill(['status' => QuoteStatus::Expired])->save();
    $pastSent = diagnosedOrder();
    $q2 = sendQuoteFor($pastSent, $this->admin);
    $q2->forceFill(['valid_until' => now()->subDay()->toDateString()])->save();
    $valid = diagnosedOrder();
    sendQuoteFor($valid, $this->admin);

    $this->actingAs($this->admin)->get(route('work-orders.index', ['tab' => 'all', 'quote_expired' => 1]))
        ->assertInertia(fn ($page) => $page->has('orders.data', 2)->where('orders.data.0.quote_expired', true)->where('filters.quote_expired', true));

    $this->actingAs($this->admin)->get(route('work-orders.index', ['tab' => 'all']))
        ->assertInertia(fn ($page) => $page->has('orders.data', 3));
});

test('el historial de la OT incluye los eventos de sus presupuestos, también el del borrador descartado', function () {
    $order = diagnosedOrder();
    $draft = app(CreateQuote::class)->handle($this->admin, $order);
    app(DiscardQuoteDraft::class)->handle($this->admin, $order, $draft);
    sendQuoteFor($order, $this->admin);

    $this->actingAs($this->admin)->get(route('work-orders.history', $order))
        ->assertInertia(function ($page) {
            $events = collect($page->toArray()['props']['activities']['data'])->pluck('event');
            expect($events->all())->toContain('quote_created', 'quote_discarded', 'quote_sent');
        });
});
