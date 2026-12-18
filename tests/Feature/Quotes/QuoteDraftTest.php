<?php

use App\Actions\Quotes\CreateQuote;
use App\Actions\Quotes\DiscardQuoteDraft;
use App\Actions\Quotes\SaveQuoteDraft;
use App\Actions\Quotes\SendQuote;
use App\Enums\QuoteKind;
use App\Enums\QuoteStatus;
use App\Enums\VatMode;
use App\Enums\WorkOrderStatus;
use App\Exceptions\StaleWorkOrderException;
use App\Models\Quote;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\AppSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/Support.php';

beforeEach(function () {
    seedPermissions();
    $this->admin = User::factory()->admin()->create();
});

test('crear en diagnóstico arma un borrador inicial con el IVA y el diagnóstico deducible de la configuración', function () {
    $settings = AppSettings::instance();
    $settings->set('workshop.vat_mode', 'itemized');
    $settings->set('workshop.vat_rate', 10.5);
    $order = diagnosedOrder(['diagnosis_fee' => 5000]);

    $quote = app(CreateQuote::class)->handle($this->admin, $order);

    expect($quote->status)->toBe(QuoteStatus::Draft)->and($quote->kind)->toBe(QuoteKind::Initial)
        ->and($quote->revision)->toBe(1)->and($quote->number)->toBeNull()
        ->and($quote->vat_mode)->toBe(VatMode::Itemized)->and($quote->vat_rate)->toBe('10.50')
        ->and($quote->deduction_amount)->toBe('5000.00')->and($quote->created_by)->toBe($this->admin->id)
        ->and($order->fresh()->status)->toBe(WorkOrderStatus::InDiagnosis);
});

test('si el diagnóstico no es deducible no se descuenta', function () {
    AppSettings::instance()->set('workshop.diagnosis_fee_deductible', false);

    $quote = app(CreateQuote::class)->handle($this->admin, diagnosedOrder(['diagnosis_fee' => 5000]));

    expect($quote->deduction_amount)->toBe('0.00')->and($quote->vat_mode)->toBe(VatMode::Included)->and($quote->vat_rate)->toBeNull();
});

test('en reparación crea una ampliación sin deducción', function () {
    $order = WorkOrder::factory()->inRepair()->create(['diagnosis_fee' => 5000]);

    $quote = app(CreateQuote::class)->handle($this->admin, $order);

    expect($quote->kind)->toBe(QuoteKind::Extension)->and($quote->deduction_amount)->toBe('0.00');
});

test('solo se crea en diagnóstico o en reparación', function (string $state) {
    $order = WorkOrder::factory()->{$state}()->create();

    app(CreateQuote::class)->handle($this->admin, $order);
})->with(['received', 'awaitingApproval', 'waitingParts', 'readyForPickup', 'delivered', 'cancelled'])->throws(StaleWorkOrderException::class);

test('una OT tiene como máximo un borrador', function () {
    $order = diagnosedOrder();
    app(CreateQuote::class)->handle($this->admin, $order);

    expect(fn () => app(CreateQuote::class)->handle($this->admin, $order))->toThrow(ValidationException::class);
    expect(Quote::query()->where('work_order_id', $order->id)->count())->toBe(1);
});

test('guardar reemplaza las líneas y recalcula en el servidor, ignorando los totales del navegador', function () {
    $order = diagnosedOrder();
    $draft = app(CreateQuote::class)->handle($this->admin, $order);

    $this->actingAs($this->admin)->put(route('work-orders.quotes.update', [$order, $draft]), quotePayload([
        'vat_mode' => 'itemized',
        'vat_rate' => '21',
        'total' => '1.00',
        'subtotal' => '1.00',
        'status' => 'accepted',
        'notes_for_client' => '  Garantía de 90 días.  ',
    ]))->assertRedirect()->assertSessionHas('success');

    $draft->refresh();
    expect($draft->subtotal)->toBe('12469.12')->and($draft->vat_amount)->toBe('2618.52')->and($draft->total)->toBe('15087.64')
        ->and($draft->amount_due)->toBe('15087.64')->and($draft->vat_rate)->toBe('21.00')
        ->and($draft->status)->toBe(QuoteStatus::Draft)->and($draft->notes_for_client)->toBe('Garantía de 90 días.')
        ->and($draft->lines)->toHaveCount(2)->and($draft->lines->pluck('line_total')->all())->toBe(['10000.00', '2469.12']);

    $this->actingAs($this->admin)->put(route('work-orders.quotes.update', [$order, $draft]), quotePayload([
        'lines' => [['kind' => 'other', 'description' => 'Revisión', 'quantity' => '1', 'unit_price' => '0']],
    ]))->assertRedirect();

    $draft->refresh();
    expect($draft->lines)->toHaveCount(1)->and($draft->total)->toBe('0.00')->and($draft->vat_rate)->toBeNull();
});

test('el descuento del diagnóstico mayor al total deja el saldo en cero', function () {
    $draft = app(CreateQuote::class)->handle($this->admin, $order = diagnosedOrder(['diagnosis_fee' => 50000]));

    $saved = app(SaveQuoteDraft::class)->handle($this->admin, $order, $draft, quotePayload());

    expect($saved->total)->toBe('12469.12')->and($saved->deduction_amount)->toBe('50000.00')->and($saved->amount_due)->toBe('0.00');
});

test('guardar un borrador no escribe en el log', function () {
    $order = diagnosedOrder();
    $draft = app(CreateQuote::class)->handle($this->admin, $order);
    $before = Activity::query()->count();

    app(SaveQuoteDraft::class)->handle($this->admin, $order, $draft, quotePayload());

    expect(Activity::query()->count())->toBe($before);
});

test('la validación del borrador', function (array $overrides, string $field) {
    $order = diagnosedOrder();
    $draft = app(CreateQuote::class)->handle($this->admin, $order);

    $this->actingAs($this->admin)->putJson(route('work-orders.quotes.update', [$order, $draft]), quotePayload($overrides))
        ->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'sin líneas' => [['lines' => []], 'lines'],
    'más de 50 líneas' => [['lines' => array_fill(0, 51, ['kind' => 'other', 'description' => 'x', 'quantity' => '1', 'unit_price' => '1'])], 'lines'],
    'tipo inválido' => [['lines' => [['kind' => 'magia', 'description' => 'x', 'quantity' => '1', 'unit_price' => '1']]], 'lines.0.kind'],
    'sin descripción' => [['lines' => [['kind' => 'part', 'description' => '', 'quantity' => '1', 'unit_price' => '1']]], 'lines.0.description'],
    'cantidad cero' => [['lines' => [['kind' => 'part', 'description' => 'x', 'quantity' => '0', 'unit_price' => '1']]], 'lines.0.quantity'],
    'cantidad como número' => [['lines' => [['kind' => 'part', 'description' => 'x', 'quantity' => 1.5, 'unit_price' => '1']]], 'lines.0.quantity'],
    'cantidad con tres decimales' => [['lines' => [['kind' => 'part', 'description' => 'x', 'quantity' => '1.234', 'unit_price' => '1']]], 'lines.0.quantity'],
    'cantidad enorme' => [['lines' => [['kind' => 'part', 'description' => 'x', 'quantity' => '10000', 'unit_price' => '1']]], 'lines.0.quantity'],
    'precio negativo' => [['lines' => [['kind' => 'part', 'description' => 'x', 'quantity' => '1', 'unit_price' => '-1']]], 'lines.0.unit_price'],
    'precio enorme' => [['lines' => [['kind' => 'part', 'description' => 'x', 'quantity' => '1', 'unit_price' => '100000000']]], 'lines.0.unit_price'],
    'IVA sin alícuota' => [['vat_mode' => 'itemized', 'vat_rate' => null], 'vat_rate'],
    'alícuota inválida' => [['vat_mode' => 'itemized', 'vat_rate' => '15'], 'vat_rate'],
    'modo inválido' => [['vat_mode' => 'otro'], 'vat_mode'],
    'nota larga' => [['notes_for_client' => str_repeat('a', 2001)], 'notes_for_client'],
]);

test('un total que no entra en decimal(12,2) da 422 y no guarda nada', function () {
    $order = diagnosedOrder();
    $draft = app(CreateQuote::class)->handle($this->admin, $order);
    $line = ['kind' => 'part', 'description' => 'x', 'quantity' => '9999.99', 'unit_price' => '99999999.99'];

    $this->actingAs($this->admin)->putJson(route('work-orders.quotes.update', [$order, $draft]), quotePayload(['lines' => [$line]]))
        ->assertUnprocessable()->assertJsonValidationErrors('lines');

    expect($draft->fresh()->lines()->count())->toBe(0);
});

test('descartar borra el borrador, deja el evento y no consume números', function () {
    $order = diagnosedOrder();
    $draft = app(CreateQuote::class)->handle($this->admin, $order);
    app(DiscardQuoteDraft::class)->handle($this->admin, $order, $draft);

    expect(Quote::query()->count())->toBe(0)
        ->and(Activity::query()->where('event', 'quote_discarded')->where('subject_id', $draft->id)->exists())->toBeTrue()
        ->and(DB::table('sequences')->where('name', 'quotes')->exists())->toBeFalse();

    $sent = sendQuoteFor($order, $this->admin);

    expect($sent->number)->toBe(1);
});

test('el descarte por HTTP vuelve a la ficha y un presupuesto enviado no se descarta', function () {
    $order = diagnosedOrder();
    $draft = app(CreateQuote::class)->handle($this->admin, $order);

    $this->actingAs($this->admin)->delete(route('work-orders.quotes.destroy', [$order, $draft]))
        ->assertRedirect(route('work-orders.show', $order));

    $order2 = diagnosedOrder();
    $sent = sendQuoteFor($order2, $this->admin);

    $this->actingAs($this->admin)->deleteJson(route('work-orders.quotes.destroy', [$order2, $sent]))->assertStatus(409);
    expect($sent->fresh())->not->toBeNull();
});

test('editar, guardar o enviar un presupuesto que no es borrador da 409', function () {
    $order = diagnosedOrder();
    $sent = sendQuoteFor($order, $this->admin);
    $before = $sent->fresh()->total;

    $this->actingAs($this->admin)->putJson(route('work-orders.quotes.update', [$order, $sent]), quotePayload(['lines' => [['kind' => 'part', 'description' => 'x', 'quantity' => '1', 'unit_price' => '1']]]))->assertStatus(409);
    $this->actingAs($this->admin)->postJson(route('work-orders.quotes.send', [$order, $sent]))->assertStatus(409);

    expect($sent->fresh()->total)->toBe($before)->and($sent->fresh()->lines)->toHaveCount(2);
});

test('el editor solo abre un borrador; uno enviado redirige a la vista', function () {
    $order = diagnosedOrder();
    $draft = app(CreateQuote::class)->handle($this->admin, $order);

    $this->actingAs($this->admin)->get(route('work-orders.quotes.edit', [$order, $draft]))
        ->assertInertia(fn ($page) => $page->component('work-orders/quotes/Edit')
            ->where('quote.status', 'draft')->where('work_order.device', $order->device->name)->has('defaults.vat_mode')->has('defaults.vat_rate')->where('urls.update', route('work-orders.quotes.update', [$order, $draft]))
            ->missing('quote.snapshot')->missing('quote.decision_ip'));

    $this->actingAs($this->admin)->get(route('work-orders.quotes.show', [$order, $draft]))
        ->assertRedirect(route('work-orders.quotes.edit', [$order, $draft]));

    $sentOrder = diagnosedOrder();
    $sent = sendQuoteFor($sentOrder, $this->admin);

    $this->actingAs($this->admin)->get(route('work-orders.quotes.edit', [$sentOrder, $sent]))
        ->assertRedirect(route('work-orders.quotes.show', [$sentOrder, $sent]));
    $this->actingAs($this->admin)->get(route('work-orders.quotes.show', [$sentOrder, $sent]))
        ->assertInertia(fn ($page) => $page->component('work-orders/quotes/Show')->where('work_order.device', $sentOrder->device->name)->has('urls.public_link')->where('quote.code', $sent->code)->has('quote.lines', 2)
            ->missing('quote.snapshot')->missing('quote.decision_ip'));
});

test('enviar: sin líneas, sin diagnóstico o con fecha pasada da 422 y no consume número', function () {
    $order = diagnosedOrder();
    $draft = app(CreateQuote::class)->handle($this->admin, $order);

    expect(fn () => app(SendQuote::class)->handle($this->admin, $order, $draft))->toThrow(ValidationException::class);

    app(SaveQuoteDraft::class)->handle($this->admin, $order, $draft, quotePayload());

    $this->actingAs($this->admin)->postJson(route('work-orders.quotes.send', [$order, $draft]), ['estimated_delivery_on' => now()->subDay()->toDateString()])
        ->assertUnprocessable()->assertJsonValidationErrors('estimated_delivery_on');

    $order->forceFill(['estimated_delivery_on' => now()->subDay()->toDateString()])->save();
    expect(fn () => app(SendQuote::class)->handle($this->admin, $order, $draft->refresh()))->toThrow(ValidationException::class);

    $noDiagnosis = diagnosedOrder(['diagnosis' => null]);
    $other = app(CreateQuote::class)->handle($this->admin, $noDiagnosis);
    app(SaveQuoteDraft::class)->handle($this->admin, $noDiagnosis, $other, quotePayload());
    expect(fn () => app(SendQuote::class)->handle($this->admin, $noDiagnosis, $other->refresh()))->toThrow(ValidationException::class);

    expect(DB::table('sequences')->where('name', 'quotes')->value('last_value'))->toBeNull()
        ->and($order->fresh()->status)->toBe(WorkOrderStatus::InDiagnosis)->and($draft->fresh()->status)->toBe(QuoteStatus::Draft);
});

test('enviar numera, congela, fija la validez y pasa la OT a esperando aprobación', function () {
    AppSettings::instance()->set('workshop.quote_validity_days', 10);
    $order = diagnosedOrder();
    $draft = app(CreateQuote::class)->handle($this->admin, $order);
    app(SaveQuoteDraft::class)->handle($this->admin, $order, $draft, quotePayload());

    $this->actingAs($this->admin)->post(route('work-orders.quotes.send', [$order, $draft]))
        ->assertRedirect(route('work-orders.show', $order))->assertSessionHas('success');

    $sent = $draft->fresh();
    expect($sent->status)->toBe(QuoteStatus::Sent)->and($sent->number)->toBe(1)->and($sent->code)->toBe('P-000001')
        ->and($sent->valid_until->toDateString())->toBe(now()->addDays(10)->toDateString())
        ->and($sent->estimated_delivery_on->toDateString())->toBe($order->estimated_delivery_on->toDateString())
        ->and($sent->sent_by)->toBe($this->admin->id)->and($sent->sent_at)->not->toBeNull()
        ->and($order->fresh()->status)->toBe(WorkOrderStatus::AwaitingApproval)
        ->and($order->pendingQuote->id)->toBe($sent->id)
        ->and(Activity::query()->where('event', 'quote_sent')->where('subject_id', $sent->id)->exists())->toBeTrue();

    $second = sendQuoteFor(diagnosedOrder(), $this->admin);
    expect($second->number)->toBe(2);
});

test('el diálogo de envío puede corregir la validez y la fecha tentativa, y el cambio de fecha queda en el log', function () {
    $order = diagnosedOrder();
    $draft = app(CreateQuote::class)->handle($this->admin, $order);
    app(SaveQuoteDraft::class)->handle($this->admin, $order, $draft, quotePayload());
    $date = now()->addDays(9)->toDateString();
    $until = now()->addDays(30)->toDateString();

    $this->actingAs($this->admin)->post(route('work-orders.quotes.send', [$order, $draft]), ['valid_until' => $until, 'estimated_delivery_on' => $date])->assertRedirect();

    expect($draft->fresh()->valid_until->toDateString())->toBe($until)->and($order->fresh()->estimated_delivery_on->toDateString())->toBe($date)
        ->and(Activity::query()->where('event', 'estimated_delivery_changed')->where('subject_id', $order->id)->exists())->toBeTrue();
});

test('la validez fuera de rango o una fecha mal escrita dan 422', function (array $payload, string $field) {
    $order = diagnosedOrder();
    $draft = app(CreateQuote::class)->handle($this->admin, $order);
    app(SaveQuoteDraft::class)->handle($this->admin, $order, $draft, quotePayload());

    $this->actingAs($this->admin)->postJson(route('work-orders.quotes.send', [$order, $draft]), $payload)
        ->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'validez pasada' => [['valid_until' => '2000-01-01'], 'valid_until'],
    'validez a más de 90 días' => [['valid_until' => '2999-01-01'], 'valid_until'],
    'formato' => [['valid_until' => '31/12/2026'], 'valid_until'],
    'entrega pasada' => [['estimated_delivery_on' => '2000-01-01'], 'estimated_delivery_on'],
]);

test('cambiar la configuración no altera un presupuesto enviado ni un borrador existente', function () {
    $order = diagnosedOrder();
    $sent = sendQuoteFor($order, $this->admin, ['vat_mode' => 'itemized', 'vat_rate' => '21']);
    $draftOrder = diagnosedOrder();
    $draft = app(CreateQuote::class)->handle($this->admin, $draftOrder);

    $settings = AppSettings::instance();
    $settings->set('workshop.vat_mode', 'itemized');
    $settings->set('workshop.vat_rate', 27);
    $settings->set('numbering.quote_prefix', 'PRES-');

    $sent->refresh();
    expect($sent->vat_mode)->toBe(VatMode::Itemized)->and($sent->vat_rate)->toBe('21.00')->and($sent->total)->toBe('15087.64')
        ->and($draft->fresh()->vat_mode)->toBe(VatMode::Included);
});

test('el número no se repite aunque se creen y descarten borradores en el medio', function () {
    $a = sendQuoteFor(diagnosedOrder(), $this->admin);
    $orderB = diagnosedOrder();
    $draftB = app(CreateQuote::class)->handle($this->admin, $orderB);
    app(DiscardQuoteDraft::class)->handle($this->admin, $orderB, $draftB);
    $c = sendQuoteFor(diagnosedOrder(), $this->admin);

    expect([$a->number, $c->number])->toBe([1, 2]);
});

test('el borrador de otra OT no se puede guardar con la ruta de esta', function () {
    $order = diagnosedOrder();
    $other = diagnosedOrder();
    $draft = app(CreateQuote::class)->handle($this->admin, $other);

    expect(fn () => app(SaveQuoteDraft::class)->handle($this->admin, $order, $draft, quotePayload()))->toThrow(StaleWorkOrderException::class);
});
