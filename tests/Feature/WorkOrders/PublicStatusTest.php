<?php

use App\Actions\WorkOrders\CreateWorkOrder;
use App\Models\Client;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\AppSettings;
use App\Support\BusinessClock;
use App\Support\PublicToken;
use Illuminate\Support\Facades\RateLimiter;

require_once __DIR__.'/Support.php';

beforeEach(function () {
    seedPermissions();
    $this->admin = User::factory()->admin()->create();
    $this->client = Client::factory()->create(['name' => 'Ana Pérez', 'mobile_phone' => '341 555-1234']);
    $this->order = app(CreateWorkOrder::class)->handle($this->admin, intakePayload($this->client, null, [
        'problem_description' => 'Falla secreta del equipo',
        'device_password' => 'S3cretaXYZ',
        'device_password_type' => 'password',
    ]));
    $this->order->forceFill(['diagnosis' => 'Diagnóstico interno reservado', 'technician_id' => User::factory()->create(['name' => 'Tecnico Reservado'])->id])->save();
    $this->order->notes()->create(['body' => 'Nota interna reservada']);
});

function publicUrl(WorkOrder $order): string
{
    return route('public-status.show', $order->fresh()->public_token);
}

test('muestra solo lo permitido, sin sesión', function () {
    $this->order->forceFill(['estimated_delivery_on' => '2027-01-20'])->save();

    $response = $this->get(publicUrl($this->order))->assertOk();
    $html = $response->getContent();

    expect($html)->toContain($this->order->code)
        ->toContain('Recibida')
        ->toContain('Recibimos tu equipo')
        ->toContain($this->order->device->type->name)
        ->toContain('20/01/2027')
        ->toContain(now()->setTimezone(BusinessClock::timezone())->format('d/m/Y'));
});

test('no muestra datos del cliente, serie, falla, diagnóstico, técnico, notas, montos ni contraseña', function () {
    $this->order->forceFill(['diagnosis_fee' => 12345.67])->save();
    $html = $this->get(publicUrl($this->order))->getContent();

    expect($html)->not->toContain('Ana Pérez')
        ->not->toContain('555-1234')
        ->not->toContain((string) $this->order->device->serial_number)
        ->not->toContain('Falla secreta')
        ->not->toContain('Diagnóstico interno')
        ->not->toContain('Tecnico Reservado')
        ->not->toContain('Nota interna')
        ->not->toContain('12.345')
        ->not->toContain('12345')
        ->not->toContain('S3cretaXYZ')
        ->not->toContain($this->order->pickup_code)
        ->not->toContain($this->order->public_token);
});

test('cuando está lista muestra cómo retirarla; antes no', function () {
    AppSettings::instance()->set('workshop.pickup_info', 'Retirá de lunes a viernes de 9 a 18.');

    expect($this->get(publicUrl($this->order))->getContent())->not->toContain('Retirá de lunes');

    $this->order->forceFill(['status' => 'ready_for_pickup'])->save();

    expect($this->get(publicUrl($this->order))->getContent())->toContain('Retirá de lunes')->toContain('Tu equipo está listo');
});

test('lleva las cabeceras de privacidad', function () {
    $response = $this->get(publicUrl($this->order));

    expect($response->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow')
        ->and($response->headers->get('Referrer-Policy'))->toBe('no-referrer')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->getContent())->toContain('noindex')
        ->and($response->getContent())->not->toContain('data-page')
        ->and($response->getContent())->not->toContain('<script');
});

test('la fecha tentativa no se muestra en una orden cerrada', function () {
    $this->order->forceFill(['estimated_delivery_on' => '2027-01-20', 'status' => 'delivered'])->save();

    expect($this->get(publicUrl($this->order))->getContent())->not->toContain('20/01/2027');
});

test('404 uniforme: token inexistente, mal formado, orden anulada y eliminada', function () {
    $valid = publicUrl($this->order);
    $unknown = route('public-status.show', PublicToken::generate()['token']);
    $malformed = route('public-status.show', 'corto');

    $bodies = [$this->get($unknown), $this->get($malformed), $this->get(route('public-status.show', str_repeat('a', 200)))];

    $this->order->forceFill(['status' => 'cancelled'])->save();
    $bodies[] = $this->get($valid);

    $this->order->forceFill(['status' => 'received'])->save();
    $this->order->delete();
    $bodies[] = $this->get($valid);

    foreach ($bodies as $response) {
        $response->assertNotFound();
        expect($response->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow');
    }

    expect(collect($bodies)->map(fn ($r) => $r->getContent())->unique())->toHaveCount(1)
        ->and($bodies[0]->getContent())->not->toContain($this->order->code);
});

test('throttle por IP: pasadas 30 consultas por minuto da 429', function () {
    RateLimiter::clear('ps|127.0.0.1');
    $url = publicUrl($this->order);

    foreach (range(1, 30) as $i) {
        $this->get($url)->assertOk();
    }

    $this->get($url)->assertTooManyRequests();
    $this->get(route('public-status.show', PublicToken::generate()['token']))->assertTooManyRequests();
});

test('es pública: no pide sesión y no depende de ella', function () {
    $this->get(publicUrl($this->order))->assertOk();
    $this->actingAs($this->admin)->get(publicUrl($this->order))->assertOk();
});
