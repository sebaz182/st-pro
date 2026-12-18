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
