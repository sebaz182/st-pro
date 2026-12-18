<?php

use App\Actions\WorkOrders\StartDiagnosis;
use App\Enums\PermissionName;
use App\Enums\WorkOrderOutcome;
use App\Enums\WorkOrderStatus;
use App\Exceptions\StaleWorkOrderException;
use App\Models\User;
use App\Models\WorkOrder;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/Support.php';

beforeEach(function () {
    seedPermissions();
    $this->admin = User::factory()->admin()->create();
});

test('tomar una OT recibida la pasa a diagnóstico y deja la línea de tiempo y el log', function () {
    $order = WorkOrder::factory()->received()->create();

    $this->actingAs($this->admin)->post(route('work-orders.start-diagnosis', $order))->assertRedirect()->assertSessionHas('success');

    $order->refresh();
    $change = $order->statusChanges()->latest('id')->first();

    expect($order->status)->toBe(WorkOrderStatus::InDiagnosis)
        ->and($order->status_changed_at->isToday())->toBeTrue()
        ->and($change->from_status)->toBe('received')
        ->and($change->to_status)->toBe('in_diagnosis')
        ->and($change->changed_by)->toBe($this->admin->id);

    $log = Activity::query()->where('subject_type', 'work_order')->where('event', 'updated')->latest('id')->firstOrFail();
    expect($log->properties['old']['status'])->toBe('received')->and($log->properties['attributes']['status'])->toBe('in_diagnosis');
});

test('quien toma la OT sin técnico queda asignado solo si es técnico', function () {
    $tech = userWithPermissions([PermissionName::WorkOrdersView, PermissionName::WorkOrdersDiagnose], User::factory()->technician()->create());
    $first = WorkOrder::factory()->received()->create();

    $this->actingAs($tech)->post(route('work-orders.start-diagnosis', $first));
    expect($first->fresh()->technician_id)->toBe($tech->id);

    // Not a technician: it stays unassigned.
    $second = WorkOrder::factory()->received()->create();
    $this->actingAs($this->admin)->post(route('work-orders.start-diagnosis', $second));
    expect($second->fresh()->technician_id)->toBeNull();

    // Already assigned to somebody else: not reassigned (decision D4).
    $other = User::factory()->technician()->create();
    $third = WorkOrder::factory()->received()->create(['technician_id' => $other->id]);
    $this->actingAs($tech)->post(route('work-orders.start-diagnosis', $third));
    expect($third->fresh()->technician_id)->toBe($other->id)->and($third->fresh()->status)->toBe(WorkOrderStatus::InDiagnosis);
});

test('estado cambiado: 409 en JSON y vuelta atrás con mensaje en Inertia, sin tocar nada', function () {
    $order = WorkOrder::factory()->inDiagnosis()->create();

    $this->actingAs($this->admin)->postJson(route('work-orders.start-diagnosis', $order))
        ->assertStatus(409)->assertJsonPath('message', __('work_orders.errors.stale'));

    $this->from(route('work-orders.show', $order))->post(route('work-orders.start-diagnosis', $order), [], ['X-Inertia' => 'true'])
        ->assertRedirect(route('work-orders.show', $order))
        ->assertSessionHas('error', __('work_orders.errors.stale'));

    expect($order->fresh()->status)->toBe(WorkOrderStatus::InDiagnosis)->and($order->statusChanges()->count())->toBe(0);
});

test('la acción verifica el estado bajo lock aunque el modelo en memoria esté viejo', function () {
    $order = WorkOrder::factory()->received()->create();
    $stale = WorkOrder::query()->findOrFail($order->id);

    $order->forceFill(['status' => WorkOrderStatus::InDiagnosis])->save();

    expect(fn () => app(StartDiagnosis::class)->handle($this->admin, $stale))->toThrow(StaleWorkOrderException::class);
});

test('cada transición solo sale de sus estados: el resto da 409', function (string $route, array $payload, array $allowedFrom) {
    $all = ['received', 'inDiagnosis', 'awaitingApproval', 'inRepair', 'waitingParts', 'readyForPickup', 'delivered', 'abandoned', 'cancelled'];

    foreach ($all as $state) {
        $order = WorkOrder::factory()->{$state}()->create(['diagnosis' => 'Diagnóstico cargado', 'work_performed' => 'Trabajo hecho']);
        $response = $this->actingAs($this->admin)->postJson(route($route, $order), $payload);

        if (in_array($state, $allowedFrom, true)) {
            expect($response->status())->not->toBe(409, "{$route} desde {$state}");
        } else {
            expect($response->status())->toBe(409, "{$route} desde {$state}");
            expect($order->fresh()->status->value)->toBe((string) $order->status->value);
        }
    }
})->with([
    'start-diagnosis' => ['work-orders.start-diagnosis', [], ['received']],
    'pause' => ['work-orders.pause', ['reason' => 'Falta el repuesto'], ['inRepair']],
    'resume' => ['work-orders.resume', [], ['waitingParts']],
    'withdraw' => ['work-orders.withdraw', [], ['received', 'inDiagnosis', 'awaitingApproval']],
    'cancel' => ['work-orders.cancel', ['reason' => 'Error'], ['received', 'inDiagnosis']],
]);

test('marcar lista desde diagnóstico: sin reparación o sin falla, con diagnóstico', function () {
    $order = WorkOrder::factory()->inDiagnosis()->create(['diagnosis' => 'Placa quemada']);

    $this->actingAs($this->admin)->post(route('work-orders.ready', $order), ['outcome' => 'not_repairable'])->assertSessionHasNoErrors();

    $order->refresh();
    expect($order->status)->toBe(WorkOrderStatus::ReadyForPickup)
        ->and($order->outcome)->toBe(WorkOrderOutcome::NotRepairable)
        ->and($order->ready_at)->not->toBeNull()
        ->and($order->statusChanges()->latest('id')->first()->outcome)->toBe('not_repairable');
});

test('desde diagnóstico, "reparado" no vale y sin diagnóstico cargado da 422', function () {
    $order = WorkOrder::factory()->inDiagnosis()->create(['diagnosis' => 'Placa quemada']);
    $this->actingAs($this->admin)->post(route('work-orders.ready', $order), ['outcome' => 'repaired'])->assertSessionHasErrors('outcome');

    $noDiagnosis = WorkOrder::factory()->inDiagnosis()->create(['diagnosis' => null]);
    $this->post(route('work-orders.ready', $noDiagnosis), ['outcome' => 'no_fault_found'])->assertSessionHasErrors('outcome');

    expect($order->fresh()->status)->toBe(WorkOrderStatus::InDiagnosis)->and($noDiagnosis->fresh()->status)->toBe(WorkOrderStatus::InDiagnosis);
});

test('desde reparación o espera de repuesto: reparado o sin reparación, con el trabajo realizado', function (string $state, string $outcome) {
    $order = WorkOrder::factory()->{$state}()->create(['work_performed' => null]);

    $this->actingAs($this->admin)->post(route('work-orders.ready', $order), ['outcome' => $outcome])->assertSessionHasErrors('work_performed');
    expect($order->fresh()->status->value)->not->toBe('ready_for_pickup');

    $this->post(route('work-orders.ready', $order), ['outcome' => $outcome, 'work_performed' => 'Se cambió la placa'])->assertSessionHasNoErrors();

    $order->refresh();
    expect($order->status)->toBe(WorkOrderStatus::ReadyForPickup)
        ->and($order->outcome->value)->toBe($outcome)
        ->and($order->work_performed)->toBe('Se cambió la placa');
})->with([
    ['inRepair', 'repaired'],
    ['inRepair', 'not_repairable'],
    ['waitingParts', 'repaired'],
]);

test('desde reparación no vale "sin falla encontrada"', function () {
    $order = WorkOrder::factory()->inRepair()->create();

    $this->actingAs($this->admin)->post(route('work-orders.ready', $order), ['outcome' => 'no_fault_found', 'work_performed' => 'x'])
        ->assertSessionHasErrors('outcome');
});

test('pausar pide motivo, lo guarda en la línea de tiempo y reanudar vuelve a reparación', function () {
    $order = WorkOrder::factory()->inRepair()->create();

    $this->actingAs($this->admin)->post(route('work-orders.pause', $order), [])->assertSessionHasErrors('reason');
    $this->post(route('work-orders.pause', $order), ['reason' => 'Esperando la pantalla'])->assertSessionHasNoErrors();

    expect($order->fresh()->status)->toBe(WorkOrderStatus::WaitingParts)
        ->and($order->statusChanges()->latest('id')->first()->reason)->toBe('Esperando la pantalla');

    $this->post(route('work-orders.resume', $order))->assertSessionHasNoErrors();
    expect($order->fresh()->status)->toBe(WorkOrderStatus::InRepair);
});

test('el retiro sin reparar deja la OT lista con resultado "retirado" y motivo opcional', function (string $state) {
    $order = WorkOrder::factory()->{$state}()->create();

    $this->actingAs($this->admin)->post(route('work-orders.withdraw', $order), ['reason' => 'Lo busca el cliente'])->assertSessionHasNoErrors();

    $order->refresh();
    expect($order->status)->toBe(WorkOrderStatus::ReadyForPickup)
        ->and($order->outcome)->toBe(WorkOrderOutcome::Withdrawn)
        ->and($order->ready_at)->not->toBeNull()
        ->and($order->statusChanges()->latest('id')->first()->reason)->toBe('Lo busca el cliente');
})->with(['received', 'inDiagnosis', 'awaitingApproval']);

test('el retiro sin reparar no pide motivo', function () {
    $order = WorkOrder::factory()->received()->create();

    $this->actingAs($this->admin)->post(route('work-orders.withdraw', $order))->assertSessionHasNoErrors();

    expect($order->fresh()->status)->toBe(WorkOrderStatus::ReadyForPickup);
});

test('anular pide motivo, borra la contraseña y conserva el número', function () {
    $order = WorkOrder::factory()->received()->withDevicePassword('pin', '4321')->create();

    $this->actingAs($this->admin)->post(route('work-orders.cancel', $order), [])->assertSessionHasErrors('reason');
    expect($order->fresh()->device_password)->toBe('4321');

    $this->post(route('work-orders.cancel', $order), ['reason' => 'Se cargó dos veces'])->assertSessionHasNoErrors();

    $order->refresh();
    expect($order->status)->toBe(WorkOrderStatus::Cancelled)
        ->and($order->device_password)->toBeNull()
        ->and($order->device_password_erased_at)->not->toBeNull()
        ->and($order->cancelled_at)->not->toBeNull()
        ->and($order->cancelled_by)->toBe($this->admin->id)
        ->and($order->cancel_reason)->toBe('Se cargó dos veces')
        ->and(WorkOrder::query()->whereKey($order->id)->exists())->toBeTrue();
});

test('una OT anulada o entregada no admite más transiciones', function (string $state) {
    $order = WorkOrder::factory()->{$state}()->create();

    foreach (['start-diagnosis', 'resume', 'withdraw'] as $route) {
        $this->actingAs($this->admin)->postJson(route("work-orders.{$route}", $order))->assertStatus(409);
    }
})->with(['cancelled', 'delivered']);

test('una OT de cliente eliminado es de solo lectura: 422 en las acciones', function () {
    $order = WorkOrder::factory()->received()->create();
    $order->client->delete();

    $this->actingAs($this->admin)->postJson(route('work-orders.start-diagnosis', $order))->assertStatus(422)->assertJsonValidationErrors('work_order');
    $this->postJson(route('work-orders.cancel', $order), ['reason' => 'x'])->assertStatus(422);
    $this->postJson(route('work-orders.assign', $order), ['technician_id' => null])->assertStatus(422);
    $this->putJson(route('work-orders.update', $order), ['problem_description' => 'Cambio'])->assertStatus(422);

    expect($order->fresh()->status)->toBe(WorkOrderStatus::Received);

    // The card still opens.
    $this->get(route('work-orders.show', $order))->assertOk();
});

test('las acciones disponibles de la ficha combinan permiso y estado', function () {
    $tech = userWithPermissions([PermissionName::WorkOrdersView, PermissionName::WorkOrdersDiagnose, PermissionName::WorkOrdersDecide], User::factory()->technician()->create());

    $received = WorkOrder::factory()->received()->create()->load('client');
    $repair = WorkOrder::factory()->inRepair()->create()->load('client');

    $a = $received->availableActions($tech);
    $b = $repair->availableActions($tech);

    expect($a['start_diagnosis'])->toBeTrue()->and($a['pause'])->toBeFalse()->and($a['cancel'])->toBeFalse()->and($a['assign'])->toBeFalse()->and($a['withdraw'])->toBeTrue()
        ->and($b['start_diagnosis'])->toBeFalse()->and($b['pause'])->toBeTrue()->and($b['mark_ready'])->toBeTrue()->and($b['withdraw'])->toBeFalse();
});
