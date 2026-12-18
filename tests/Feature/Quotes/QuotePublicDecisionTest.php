<?php

use App\Actions\Quotes\AcceptQuote;
use App\Actions\Quotes\ReviseQuote;
use App\Actions\Quotes\SaveQuoteDraft;
use App\Actions\Quotes\SendQuote;
use App\Enums\QuoteDecisionChannel;
use App\Enums\QuoteStatus;
use App\Enums\WorkOrderOutcome;
use App\Enums\WorkOrderStatus;
use App\Models\Client;
use App\Models\Quote;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\AppSettings;
use App\Support\PublicToken;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/Support.php';

beforeEach(function () {
    seedPermissions();
    $this->admin = User::factory()->admin()->create();
    $client = Client::factory()->create(['name' => 'Ana Pérez Reservada', 'mobile_phone' => '341 555-1234', 'document_number' => '30111222']);
    $this->order = diagnosedOrder([
        'client_id' => $client->id,
        'device_password' => 'S3cretaXYZ', 'device_password_type' => 'password',
        'pickup_code' => 'K7M4P2',
        'diagnosis' => 'Diagnóstico interno reservado.',
    ]);
    // The factory makes 40-character tokens; the real ones have 43.
    $token = PublicToken::generate();
    $this->order->forceFill(['public_token' => $token['token'], 'public_token_hash' => $token['hash']])->save();
    $this->order->notes()->create(['body' => 'Nota interna reservada']);
    $this->quote = sendQuoteFor($this->order, $this->admin);
    $this->token = $this->order->public_token;
});

function decisionUrl(string $action, WorkOrder $order, Quote $quote, ?string $token = null): string
{
    return route("public-quote.{$action}", ['token' => $token ?? $order->public_token, 'number' => $quote->number]);
}

function statusUrl(WorkOrder $order): string
{
    return route('public-status.show', $order->public_token);
}

test('la página pública muestra el presupuesto pendiente desde el snapshot, con los formularios', function () {
    $html = $this->get(statusUrl($this->order))->assertOk()->getContent();

    expect($html)->toContain($this->quote->code)->toContain('Conector de carga')->toContain('Saldo a abonar')
        ->toContain('12.469,12')
        ->toContain('action="'.decisionUrl('accept', $this->order, $this->quote).'"')
        ->toContain('action="'.decisionUrl('reject', $this->order, $this->quote).'"')
        ->toContain('name="_token"')->toContain('name="revision" value="1"')
        ->toContain('name="confirmed"')->toContain('required');

    // It reads the snapshot, never the live rows: editing them changes nothing.
    DB::table('quote_lines')->where('quote_id', $this->quote->id)->update(['description' => 'Cambiada a mano', 'line_total' => 1]);
    DB::table('quotes')->where('id', $this->quote->id)->update(['total' => 1]);

    expect($this->get(statusUrl($this->order))->getContent())->toContain('Conector de carga')->not->toContain('Cambiada a mano');
});

test('la página pública no muestra datos del cliente, serie, diagnóstico, notas, contraseña, código, IP ni PDF', function () {
    $html = $this->get(statusUrl($this->order))->getContent();

    expect($html)->not->toContain('Ana Pérez')->not->toContain('555-1234')->not->toContain('30111222')
        ->not->toContain((string) $this->order->device->serial_number)
        ->not->toContain('Diagnóstico interno')->not->toContain('Nota interna')
        ->not->toContain('S3cretaXYZ')->not->toContain('K7M4P2')
        ->not->toContain('quotes/'.$this->quote->id.'/pdf')->not->toContain('.pdf')
        ->not->toContain('<script');
});

test('lleva X-Frame-Options y frame-ancestors, también en el GET y en el 404', function () {
    foreach ([$this->get(statusUrl($this->order)), $this->get(route('public-status.show', str_repeat('a', 43)))] as $response) {
        expect($response->headers->get('X-Frame-Options'))->toBe('DENY')
            ->and($response->headers->get('Content-Security-Policy'))->toBe("frame-ancestors 'none'");
    }

    $this->post(decisionUrl('accept', $this->order, $this->quote), ['revision' => 1, 'confirmed' => '1'])
        ->assertRedirect(statusUrl($this->order));
});

test('aceptar desde el link: canal public_link, IP, sin usuario, la OT pasa a reparación y el log queda sin causante', function () {
    $this->post(decisionUrl('accept', $this->order, $this->quote), ['revision' => 1, 'confirmed' => '1'])
        ->assertRedirect(statusUrl($this->order))->assertSessionHas('success');

    $quote = $this->quote->fresh();
    expect($quote->status)->toBe(QuoteStatus::Accepted)->and($quote->decision_channel)->toBe(QuoteDecisionChannel::PublicLink)
        ->and($quote->decided_by)->toBeNull()->and($quote->decision_ip)->toBe('127.0.0.1')
        ->and($quote->decided_at)->not->toBeNull()->and($quote->accepted_late)->toBeFalse()
        ->and($this->order->fresh()->status)->toBe(WorkOrderStatus::InRepair);

    $log = Activity::query()->where('event', 'quote_accepted')->where('subject_id', $this->quote->id)->first();
    expect($log->causer_id)->toBeNull()->and($log->properties['ip'])->toBe('127.0.0.1')
        ->and(json_encode($log->properties))->not->toContain($this->token);
});

test('después de aceptar, la página dice "Aceptaste" y ya no muestra montos ni formularios', function () {
    $html = $this->followingRedirects()->post(decisionUrl('accept', $this->order, $this->quote), ['revision' => 1, 'confirmed' => '1'])->getContent();

    expect($html)->toContain('Registramos que aceptaste')->toContain('Aceptaste el presupuesto el')
        ->not->toContain('12.469,12')->not->toContain('name="revision"');
});

test('aceptar exige marcar la casilla', function () {
    $this->post(decisionUrl('accept', $this->order, $this->quote), ['revision' => 1])
        ->assertRedirect(statusUrl($this->order))->assertSessionHasErrors('confirmed');

    expect($this->quote->fresh()->status)->toBe(QuoteStatus::Sent)->and($this->order->fresh()->status)->toBe(WorkOrderStatus::AwaitingApproval);
});

test('rechazar desde el link con motivo: la OT queda lista para retirar con resultado "presupuesto rechazado"', function () {
    $this->post(decisionUrl('reject', $this->order, $this->quote), ['revision' => 1, 'reason' => 'Es caro <b>y</b> no me sirve'])
        ->assertRedirect(statusUrl($this->order))->assertSessionHas('success');

    $quote = $this->quote->fresh();
    expect($quote->status)->toBe(QuoteStatus::Rejected)->and($quote->decision_channel)->toBe(QuoteDecisionChannel::PublicLink)
        ->and($quote->decided_by)->toBeNull()->and($quote->decision_ip)->toBe('127.0.0.1')
        ->and($quote->rejection_reason)->toBe('Es caro <b>y</b> no me sirve')
        ->and($this->order->fresh()->status)->toBe(WorkOrderStatus::ReadyForPickup)
        ->and($this->order->fresh()->outcome)->toBe(WorkOrderOutcome::QuoteRejected);
});

test('el motivo tiene largo máximo y no admite caracteres de control', function () {
    $this->post(decisionUrl('reject', $this->order, $this->quote), ['revision' => 1, 'reason' => str_repeat('a', 501)])->assertSessionHasErrors('reason');
    $this->post(decisionUrl('reject', $this->order, $this->quote), ['revision' => 1, 'reason' => "ho\x00la"])->assertSessionHasErrors('reason');

    expect($this->quote->fresh()->status)->toBe(QuoteStatus::Sent);
});

test('idempotente: repetir la misma respuesta no registra otra; la contraria avisa que ya respondió', function () {
    $payload = ['revision' => 1, 'confirmed' => '1'];
    $this->post(decisionUrl('accept', $this->order, $this->quote), $payload);
    $decidedAt = $this->quote->fresh()->decided_at;

    $this->post(decisionUrl('accept', $this->order, $this->quote), $payload)->assertRedirect(statusUrl($this->order))
        ->assertSessionHas('success')->assertSessionMissing('error');

    expect(Activity::query()->where('event', 'quote_accepted')->count())->toBe(1)
        ->and($this->quote->fresh()->decided_at->equalTo($decidedAt))->toBeTrue();

    $this->post(decisionUrl('reject', $this->order, $this->quote), ['revision' => 1])->assertRedirect(statusUrl($this->order))
        ->assertSessionHas('error', fn ($m) => str_contains($m, 'Ya registramos tu respuesta del'));

    expect($this->quote->fresh()->status)->toBe(QuoteStatus::Accepted);
});

test('decisión cruzada con el mostrador: si el personal ya respondió, el link no cambia nada', function () {
    app(AcceptQuote::class)->handle($this->admin, $this->order, $this->quote, QuoteDecisionChannel::Phone);

    $this->post(decisionUrl('reject', $this->order, $this->quote), ['revision' => 1])
        ->assertSessionHas('error', fn ($m) => str_contains($m, 'Ya registramos tu respuesta'));

    expect($this->quote->fresh()->status)->toBe(QuoteStatus::Accepted)->and($this->quote->fresh()->decision_channel)->toBe(QuoteDecisionChannel::Phone);
});

test('una revisión vieja no se acepta: "el presupuesto cambió" y la nueva sigue pendiente', function () {
    $revision = app(ReviseQuote::class)->handle($this->admin, $this->order, $this->quote);
    app(SaveQuoteDraft::class)->handle($this->admin, $this->order, $revision, quotePayload());
    $second = app(SendQuote::class)->handle($this->admin, $this->order, $revision->refresh());

    expect($this->quote->fresh()->status)->toBe(QuoteStatus::Superseded);

    // The page offers the new one only.
    expect($this->get(statusUrl($this->order))->getContent())->toContain('name="revision" value="2"')->not->toContain('name="revision" value="1"');

    $this->post(decisionUrl('accept', $this->order, $second), ['revision' => 1, 'confirmed' => '1'])
        ->assertSessionHas('error', fn ($m) => str_contains($m, 'cambió'));

    expect($second->fresh()->status)->toBe(QuoteStatus::Sent)->and($this->order->fresh()->status)->toBe(WorkOrderStatus::AwaitingApproval);

    $this->post(decisionUrl('accept', $this->order, $second), ['revision' => 2, 'confirmed' => '1'])->assertSessionHas('success');
    expect($second->fresh()->status)->toBe(QuoteStatus::Accepted);
});

test('un presupuesto vencido no se decide desde el link, ni marcado ni por fecha', function () {
    DB::table('quotes')->where('id', $this->quote->id)->update(['valid_until' => now()->subDays(2)->toDateString()]);

    $html = $this->get(statusUrl($this->order))->getContent();
    expect($html)->toContain('venció el')->not->toContain('name="confirmed"');

    foreach (['accept', 'reject'] as $action) {
        $this->post(decisionUrl($action, $this->order, $this->quote), ['revision' => 1, 'confirmed' => '1'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'venció'));
    }

    expect($this->quote->fresh()->status)->toBe(QuoteStatus::Sent);

    DB::table('quotes')->where('id', $this->quote->id)->update(['status' => QuoteStatus::Expired->value]);
    $this->post(decisionUrl('accept', $this->order, $this->quote), ['revision' => 1, 'confirmed' => '1'])->assertSessionHas('error');
    expect($this->quote->fresh()->status)->toBe(QuoteStatus::Expired)->and($this->order->fresh()->status)->toBe(WorkOrderStatus::AwaitingApproval);
});

test('con la decisión pública apagada los POST dan 404 y la página no muestra formularios', function () {
    AppSettings::instance()->set('workshop.public_quote_decision', false);

    $html = $this->get(statusUrl($this->order))->assertOk()->getContent();
    expect($html)->toContain($this->quote->code)->toContain('Para aceptarlo comunicate con nosotros')
        ->not->toContain('name="revision"')->not->toContain('<form');

    foreach (['accept', 'reject'] as $action) {
        $this->post(decisionUrl($action, $this->order, $this->quote), ['revision' => 1, 'confirmed' => '1'])->assertNotFound();
    }

    expect($this->quote->fresh()->status)->toBe(QuoteStatus::Sent);
});

test('token inválido, OT anulada o número ajeno: la misma 404 de siempre', function () {
    $other = diagnosedOrder();
    $otherQuote = sendQuoteFor($other, $this->admin);
    $payload = ['revision' => 1, 'confirmed' => '1'];

    $notFound = $this->get(route('public-status.show', str_repeat('a', 43)))->assertNotFound()->getContent();

    $responses = [
        // Unknown and malformed tokens.
        $this->post(route('public-quote.accept', [str_repeat('a', 43), 1]), $payload),
        $this->post(route('public-quote.accept', ['corto', 1]), $payload),
        // A number of another work order.
        $this->post(route('public-quote.accept', [$this->token, $otherQuote->number]), $payload),
        // A number that does not exist.
        $this->post(route('public-quote.reject', [$this->token, 999999]), $payload),
    ];

    $this->order->forceFill(['status' => 'cancelled'])->save();
    $responses[] = $this->post(decisionUrl('accept', $this->order, $this->quote), $payload);

    foreach ($responses as $response) {
        $response->assertNotFound();
        expect($response->getContent())->toBe($notFound);
    }

    expect($this->quote->fresh()->status)->toBe(QuoteStatus::Sent)->and($otherQuote->fresh()->status)->toBe(QuoteStatus::Sent);
});

test('un GET nunca decide', function () {
    foreach (['accept', 'reject'] as $action) {
        $this->get(decisionUrl($action, $this->order, $this->quote))->assertStatus(405);
    }

    expect($this->quote->fresh()->status)->toBe(QuoteStatus::Sent);
});

test('sin token CSRF da 419, con una página propia, y no cambia nada', function () {
    app()->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
    {
        protected function runningUnitTests()
        {
            return false;
        }
    });

    $response = $this->post(decisionUrl('accept', $this->order, $this->quote), ['revision' => 1, 'confirmed' => '1'])->assertStatus(419);

    expect($response->getContent())->toContain('La página venció')->toContain(statusUrl($this->order))
        ->and($response->headers->get('X-Frame-Options'))->toBe('DENY')
        ->and($this->quote->fresh()->status)->toBe(QuoteStatus::Sent);
});

test('throttle: 5 por minuto por IP', function () {
    foreach (range(1, 5) as $i) {
        $this->post(decisionUrl('accept', $this->order, $this->quote), ['revision' => 'x'])->assertRedirect();
    }

    $this->post(decisionUrl('accept', $this->order, $this->quote), ['revision' => 1, 'confirmed' => '1'])->assertStatus(429);
    expect($this->quote->fresh()->status)->toBe(QuoteStatus::Sent);
});

test('throttle: 20 por hora por link, aunque vengan de IPs distintas', function () {
    foreach (range(1, 20) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.$i])
            ->post(decisionUrl('accept', $this->order, $this->quote), ['revision' => 'x'])->assertRedirect();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
        ->post(decisionUrl('accept', $this->order, $this->quote), ['revision' => 1, 'confirmed' => '1'])->assertStatus(429);
});

test('el último presupuesto decidido por el personal también se ve como "Aceptaste"', function () {
    app(AcceptQuote::class)->handle($this->admin, $this->order, $this->quote, QuoteDecisionChannel::Counter);

    $html = $this->get(statusUrl($this->order))->getContent();
    expect($html)->toContain('Aceptaste el presupuesto el')->not->toContain('12.469,12')->not->toContain('<form');
});
