<?php

use App\Actions\WorkOrders\CreateWorkOrder;
use App\Enums\PermissionName as P;
use App\Models\Client;
use App\Models\User;
use App\Support\AppSettings;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support.php';

beforeEach(function () {
    seedPermissions();
    $this->admin = User::factory()->admin()->create();
});

function workshopPayload(array $overrides = []): array
{
    return [
        'work_order_prefix' => 'REP-',
        'work_order_start' => 100,
        'diagnosis_fee' => 8500.5,
        'intake_checklist_required' => true,
        'label_width_mm' => 58,
        'label_height_mm' => 40,
        'pickup_code_enabled' => false,
        'intake_terms' => 'Condiciones propias.',
        'pickup_info' => 'Lunes a viernes.',
        ...$overrides,
    ];
}

test('la pantalla recibe los valores actuales y el mínimo del próximo número', function () {
    $this->actingAs($this->admin)->get(route('workshop-settings.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/Workshop')
            ->where('settings.work_order_prefix', 'OT-')
            ->where('settings.work_order_start', 1)
            ->where('settings.label_width_mm', 62)
            ->where('settings.pickup_code_enabled', true)
            ->where('min_next_number', 1)
            ->where('can.update', true)
            ->has('default_terms'));
});

test('guarda los parámetros y la numeración usa el prefijo y el número inicial nuevos', function () {
    $this->actingAs($this->admin)->put(route('workshop-settings.update'), workshopPayload())
        ->assertRedirect(route('workshop-settings.edit'))->assertSessionHas('success');

    $settings = AppSettings::instance();
    expect($settings->get('numbering.work_order_prefix'))->toBe('REP-')
        ->and($settings->get('workshop.diagnosis_fee'))->toBe(8500.5)
        ->and($settings->bool('workshop.intake_checklist_required'))->toBeTrue()
        ->and($settings->get('workshop.label_height_mm'))->toBe(40)
        ->and($settings->bool('workshop.pickup_code_enabled'))->toBeFalse();

    $order = app(CreateWorkOrder::class)->handle($this->admin, intakePayload(Client::factory()->create()));

    expect($order->number)->toBe(100)
        ->and($order->code)->toBe('REP-000100')
        ->and((float) $order->diagnosis_fee)->toBe(8500.5)
        ->and($order->pickup_code)->toBeNull();
});

test('la numeración no baja: con órdenes ya numeradas un número menor se rechaza', function () {
    app(CreateWorkOrder::class)->handle($this->admin, intakePayload(Client::factory()->create()));
    app(CreateWorkOrder::class)->handle($this->admin, intakePayload(Client::factory()->create()));

    $this->actingAs($this->admin)->put(route('workshop-settings.update'), workshopPayload(['work_order_start' => 1]))
        ->assertSessionHasErrors('work_order_start');
    $this->actingAs($this->admin)->put(route('workshop-settings.update'), workshopPayload(['work_order_start' => 2]))
        ->assertSessionHasErrors('work_order_start');

    expect(DB::table('sequences')->where('name', 'work_orders')->value('last_value'))->toBe(2);

    $this->actingAs($this->admin)->put(route('workshop-settings.update'), workshopPayload(['work_order_start' => 3]))
        ->assertSessionHasNoErrors();
    expect(app(CreateWorkOrder::class)->handle($this->admin, intakePayload(Client::factory()->create()))->number)->toBe(3);
});

test('subir el próximo número con órdenes ya numeradas lo salta, sin bajar nunca', function () {
    app(CreateWorkOrder::class)->handle($this->admin, intakePayload(Client::factory()->create()));

    $this->actingAs($this->admin)->put(route('workshop-settings.update'), workshopPayload(['work_order_start' => 500]))
        ->assertSessionHasNoErrors();

    expect(app(CreateWorkOrder::class)->handle($this->admin, intakePayload(Client::factory()->create()))->number)->toBe(500);
});

test('valida cada campo con mensajes en español', function (string $field, mixed $value) {
    $this->actingAs($this->admin)->put(route('workshop-settings.update'), workshopPayload([$field => $value]))
        ->assertSessionHasErrors($field);
})->with([
    'prefijo con símbolos' => ['work_order_prefix', 'OT_$'],
    'prefijo vacío' => ['work_order_prefix', ''],
    'prefijo largo' => ['work_order_prefix', 'ABCDEFGHIJK'],
    'inicio cero' => ['work_order_start', 0],
    'monto negativo' => ['diagnosis_fee', -1],
    'ancho chico' => ['label_width_mm', 10],
    'alto grande' => ['label_height_mm', 500],
    'condiciones largas' => ['intake_terms', str_repeat('a', 2001)],
    'control en retiro' => ['pickup_info', "Ho\x00la"],
]);

test('las condiciones vacías vuelven al texto por defecto', function () {
    $this->actingAs($this->admin)->put(route('workshop-settings.update'), workshopPayload(['intake_terms' => '  ']))->assertSessionHasNoErrors();

    expect(AppSettings::instance()->get('workshop.intake_terms'))->toBeNull();
});

test('sin settings.workshop da 403 en ver y guardar', function () {
    $user = userWithPermissions([P::SettingsBusiness]);

    $this->actingAs($user)->get(route('workshop-settings.edit'))->assertForbidden();
    $this->actingAs($user)->put(route('workshop-settings.update'), workshopPayload())->assertForbidden();
    $this->actingAs(userWithPermissions([P::SettingsWorkshop]))->get(route('workshop-settings.edit'))->assertOk();
});

test('sin sesión manda al login', function () {
    $this->get(route('workshop-settings.edit'))->assertRedirect(route('login'));
});

test('la pantalla trae los parámetros de presupuestos con sus valores por defecto', function () {
    $this->actingAs($this->admin)->get(route('workshop-settings.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('settings.quote_prefix', 'P-')
            ->where('settings.diagnosis_fee_deductible', true)
            ->where('settings.quote_validity_days', 15)
            ->where('settings.vat_mode', 'included')
            ->where('settings.vat_rate', '21.00')
            ->where('settings.public_quote_decision', true)
            ->has('vat_modes', 2)->where('vat_rates', ['10.50', '21.00', '27.00']));
});

test('guarda los parámetros de presupuestos', function () {
    $this->actingAs($this->admin)->put(route('workshop-settings.update'), workshopPayload([
        'quote_prefix' => 'PRE-',
        'diagnosis_fee_deductible' => false,
        'quote_validity_days' => 30,
        'vat_mode' => 'itemized',
        'vat_rate' => '10.50',
        'prices_text' => 'Precios finales al público',
        'public_quote_decision' => false,
    ]))->assertRedirect(route('workshop-settings.edit'));

    $settings = AppSettings::instance();
    expect($settings->get('numbering.quote_prefix'))->toBe('PRE-')
        ->and($settings->bool('workshop.diagnosis_fee_deductible', true))->toBeFalse()
        ->and($settings->get('workshop.quote_validity_days'))->toBe(30)
        ->and($settings->get('workshop.vat_mode'))->toBe('itemized')
        ->and((float) $settings->get('workshop.vat_rate'))->toBe(10.5)
        ->and($settings->get('workshop.prices_text'))->toBe('Precios finales al público')
        ->and($settings->bool('workshop.public_quote_decision', true))->toBeFalse();
});

test('cambiar la configuración de presupuestos no altera un presupuesto ya enviado', function () {
    require_once __DIR__.'/../Quotes/Support.php';
    $order = diagnosedOrder();
    $quote = sendQuoteFor($order, $this->admin);
    $total = $quote->total;

    $this->actingAs($this->admin)->put(route('workshop-settings.update'), workshopPayload([
        'vat_mode' => 'itemized', 'vat_rate' => '27', 'quote_prefix' => 'ZZ-',
    ]))->assertSessionHasNoErrors();

    $quote->refresh();
    expect($quote->vat_mode->value)->toBe('included')->and($quote->total)->toBe($total)->and($quote->snapshot['quote']['code'])->toBe('P-000001');
});

test('valida los parámetros de presupuestos', function (array $overrides, string $field) {
    $this->actingAs($this->admin)->put(route('workshop-settings.update'), workshopPayload($overrides))->assertSessionHasErrors($field);
})->with([
    'prefijo con símbolos' => [['quote_prefix' => 'P_1!'], 'quote_prefix'],
    'prefijo largo' => [['quote_prefix' => str_repeat('A', 11)], 'quote_prefix'],
    'validez cero' => [['quote_validity_days' => 0], 'quote_validity_days'],
    'validez mayor a 90' => [['quote_validity_days' => 91], 'quote_validity_days'],
    'modo inválido' => [['vat_mode' => 'otro'], 'vat_mode'],
    'alícuota inválida' => [['vat_mode' => 'itemized', 'vat_rate' => '19'], 'vat_rate'],
    'alícuota obligatoria en IVA discriminado' => [['vat_mode' => 'itemized', 'vat_rate' => null], 'vat_rate'],
    'texto de precios largo' => [['prices_text' => str_repeat('a', 201)], 'prices_text'],
    'decisión pública no booleana' => [['public_quote_decision' => 'quizás'], 'public_quote_decision'],
]);

test('sin permiso no se guardan los parámetros de presupuestos', function () {
    $this->actingAs(userWithAllPermissionsExcept(P::SettingsWorkshop))->put(route('workshop-settings.update'), workshopPayload(['quote_prefix' => 'XX-']))->assertForbidden();
});
