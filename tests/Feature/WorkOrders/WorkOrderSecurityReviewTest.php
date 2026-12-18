<?php

use App\Models\Client;
use App\Models\User;
use App\Models\WorkOrder;

require_once __DIR__.'/Support.php';
require_once __DIR__.'/../Devices/Support.php';

/*
 * Findings of the security review of Step 4 (sub-step 4.5).
 */

beforeEach(function () {
    seedPermissions();
    $this->admin = User::factory()->admin()->create();
    $this->client = Client::factory()->create();
});

test('si el ingreso no valida, la contraseña del equipo no queda en la sesión (old input)', function () {
    $this->actingAs($this->admin)->post(route('work-orders.store'), intakePayload($this->client, null, [
        'problem_description' => '',
        'brought_by_name' => 'Juan Flash',
        'device_password_type' => 'password',
        'device_password' => 'Secreta-En-Sesion-1',
    ]))->assertSessionHasErrors('problem_description');

    $old = session()->getOldInput();

    expect($old)->toHaveKey('brought_by_name')
        ->and($old)->not->toHaveKey('device_password')
        ->and(serialize(session()->all()))->not->toContain('Secreta-En-Sesion-1');
});

test('si la edición no valida, la contraseña del equipo no queda en la sesión (old input)', function () {
    $order = WorkOrder::factory()->received()->create();

    $this->actingAs($this->admin)->put(route('work-orders.update', $order), [
        'problem_description' => '',
        'device_password_type' => 'pin',
        'device_password' => '98765432',
    ])->assertSessionHasErrors('problem_description');

    expect(session()->getOldInput())->not->toHaveKey('device_password')
        ->and(serialize(session()->all()))->not->toContain('98765432');
});

test('técnico, diagnóstico, fecha tentativa y trabajo realizado no son asignables en masa', function () {
    $order = WorkOrder::factory()->received()->create();
    $technician = User::factory()->technician()->create();

    $order->fill([
        'technician_id' => $technician->id,
        'diagnosis' => 'Inyectado',
        'estimated_delivery_on' => '2030-01-01',
        'work_performed' => 'Inyectado',
    ]);

    expect($order->technician_id)->toBeNull()
        ->and($order->diagnosis)->toBeNull()
        ->and($order->estimated_delivery_on)->toBeNull()
        ->and($order->work_performed)->toBeNull();
});

test('la edición del ingreso no cambia técnico, diagnóstico ni campos de cierre aunque vengan en el pedido', function () {
    $order = WorkOrder::factory()->received()->create();
    $technician = User::factory()->technician()->create();

    $this->actingAs($this->admin)->put(route('work-orders.update', $order), [
        'problem_description' => 'Sigue sin encender',
        'technician_id' => $technician->id,
        'diagnosis' => 'Inyectado',
        'estimated_delivery_on' => '2030-01-01',
        'work_performed' => 'Inyectado',
        'status' => 'delivered',
    ])->assertSessionHasNoErrors();

    $fresh = $order->fresh();

    expect($fresh->problem_description)->toBe('Sigue sin encender')
        ->and($fresh->technician_id)->toBeNull()
        ->and($fresh->diagnosis)->toBeNull()
        ->and($fresh->estimated_delivery_on)->toBeNull()
        ->and($fresh->work_performed)->toBeNull()
        ->and($fresh->status->value)->toBe('received');
});
