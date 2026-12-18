<?php

use App\Actions\WorkOrders\CreateWorkOrder;
use App\Models\Client;
use App\Models\User;
use App\Support\AppSettings;
use App\Support\AppUrl;
use App\Support\QrCode;
use chillerlan\QRCode\QRCode as QrReader;

require_once __DIR__.'/Support.php';

beforeEach(function () {
    seedPermissions();
    $this->admin = User::factory()->admin()->create();
    $this->order = app(CreateWorkOrder::class)->handle($this->admin, intakePayload(Client::factory()->create(['name' => 'Ana Pérez', 'mobile_phone' => '341 555-1234']), null, [
        'device_password' => 'S3cretaXYZ',
        'device_password_type' => 'password',
    ]));
});

test('la etiqueta HTML trae el tamaño configurado en @page y una sola etiqueta', function () {
    AppSettings::instance()->set('workshop.label_width_mm', 50);
    AppSettings::instance()->set('workshop.label_height_mm', 30);

    $response = $this->actingAs($this->admin)->get(route('work-orders.label', $this->order))->assertOk();
    $html = $response->getContent();

    expect($response->headers->get('Content-Type'))->toContain('text/html')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($html)->toContain('@page { size: 50mm 30mm; margin: 0; }')
        ->and(substr_count($html, 'class="page"'))->toBe(1)
        ->and(substr_count($html, '<img'))->toBe(1)
        ->and($html)->toContain($this->order->code)->toContain('Ana Pérez')->toContain('341 555-1234');
});

test('la etiqueta no lleva la contraseña, el código de retiro ni el token público', function () {
    $html = $this->actingAs($this->admin)->get(route('work-orders.label', $this->order))->getContent();

    expect($html)->not->toContain('S3cretaXYZ')
        ->not->toContain($this->order->pickup_code)
        ->not->toContain($this->order->public_token);
});

test('el QR de la etiqueta es el interno: /ot/{número}', function () {
    $html = $this->actingAs($this->admin)->get(route('work-orders.label', $this->order))->getContent();
    preg_match('/<img src="data:image\/svg\+xml;base64,([^"]+)"/', $html, $match);

    expect($match)->not->toBeEmpty()
        ->and(base64_decode($match[1]))->toContain('<svg');

    $url = AppUrl::route('work-orders.short', ['number' => $this->order->number]);
    expect((new QrReader)->readFromBlob(base64_decode(explode(',', QrCode::png($url))[1]))->data)->toBe($url);
});

test('la etiqueta en PDF usa el papel del tamaño configurado', function () {
    AppSettings::instance()->set('workshop.label_width_mm', 62);
    AppSettings::instance()->set('workshop.label_height_mm', 29);

    $response = $this->actingAs($this->admin)->get(route('work-orders.label', ['workOrder' => $this->order, 'format' => 'pdf']))->assertOk();
    $pdf = $response->getContent();

    // MediaBox in points: 62 x 72 / 25.4 = 175.75 and 29 x 72 / 25.4 = 82.2
    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($pdf)->toStartWith('%PDF')
        ->and($pdf)->toMatch('/MediaBox\s*\[\s*0(\.0+)?\s+0(\.0+)?\s+175\.7\d*\s+82\.2\d*\s*\]/')
        ->and(preg_match_all('/\/Type\s*\/Page\b(?!s)/', $pdf))->toBe(1)
        ->and($pdf)->not->toContain('S3cretaXYZ');
});

test('un tamaño fuera de rango se acota', function () {
    AppSettings::instance()->set('workshop.label_width_mm', 9999);
    AppSettings::instance()->set('workshop.label_height_mm', 1);

    $html = $this->actingAs($this->admin)->get(route('work-orders.label', $this->order))->getContent();

    expect($html)->toContain('@page { size: 120mm 15mm; margin: 0; }');
});

test('la etiqueta pide work_orders.view', function () {
    $this->actingAs(orderUser([], withView: false))->get(route('work-orders.label', $this->order))->assertForbidden();
    $this->actingAs(orderUser())->get(route('work-orders.label', $this->order))->assertOk();
    auth()->logout();
    $this->get(route('work-orders.label', $this->order))->assertRedirect(route('login'));
});

test('/ot/{número}: con permiso redirige a la ficha', function () {
    $this->actingAs(orderUser())->get('/ot/'.$this->order->number)->assertRedirect(route('work-orders.show', $this->order));
});

test('/ot/{número}: sin permiso da 403 exista o no, y con permiso un número inexistente da 404', function () {
    $user = orderUser([], withView: false);

    $this->actingAs($user)->get('/ot/'.$this->order->number)->assertForbidden();
    $this->actingAs($user)->get('/ot/987654')->assertForbidden();
    $this->actingAs(orderUser())->get('/ot/987654')->assertNotFound();
    $this->actingAs(orderUser())->get('/ot/12345678901234567890')->assertNotFound();
    $this->actingAs(orderUser())->get('/ot/abc')->assertNotFound();
});

test('/ot/{número}: sin sesión manda al login', function () {
    $this->get('/ot/'.$this->order->number)->assertRedirect(route('login'));
});

test('/ot/{número}: una orden eliminada da 404', function () {
    $this->order->delete();

    $this->actingAs(orderUser())->get('/ot/'.$this->order->number)->assertNotFound();
});
