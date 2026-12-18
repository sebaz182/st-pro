<?php

use App\Enums\PermissionName;
use App\Enums\PermissionName as P;
use App\Models\Client;
use App\Models\Device;
use App\Models\DeviceType;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Testing\TestResponse;

/**
 * Valid payload of an intake for an existing device of the client. The device
 * type gets a checklist (screen, charging) and accessories.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function intakePayload(Client $client, ?Device $device = null, array $overrides = []): array
{
    if ($device === null) {
        $type = DeviceType::factory()->create([
            'intake_checklist' => [['key' => 'screen', 'label' => 'Pantalla'], ['key' => 'charging', 'label' => 'Carga']],
            'accessory_options' => ['Cargador', 'Funda'],
        ]);
        $device = Device::factory()->forClient($client)->create(['device_type_id' => $type->id]);
    }

    return [
        'client_id' => $client->id,
        'device_id' => $device->id,
        'problem_description' => 'No enciende.',
        'intake_checklist' => [
            ['key' => 'screen', 'result' => 'works', 'note' => null],
            ['key' => 'charging', 'result' => 'fails', 'note' => 'Conector flojo'],
        ],
        'accessories' => ['Cargador'],
        'accessories_other' => 'Caja original',
        'physical_condition' => 'Rayones leves.',
        'data_backup_authorized' => true,
        'notify_client' => true,
        ...$overrides,
    ];
}

/**
 * A user holding exactly these permissions (plus work_orders.view unless told otherwise).
 *
 * @param  list<PermissionName>  $permissions
 */
function orderUser(array $permissions = [], bool $withView = true): User
{
    return userWithPermissions($withView ? [PermissionName::WorkOrdersView, ...$permissions] : $permissions);
}

function orderInStatus(string $state = 'received', array $attributes = []): WorkOrder
{
    return WorkOrder::factory()->{$state}()->create($attributes);
}

/**
 * Every route of the module: [method, URL builder, payload builder, permissions that grant it].
 * Notes are the only ones with two ways in (own note with update, any note with notes_all).
 *
 * @return array<string, array{0: string, 1: Closure, 2: Closure, 3: list<P>}>
 */
function permissionMatrix(): array
{
    $none = fn () => [];

    return [
        'index' => ['GET', fn () => route('work-orders.index'), $none, [P::WorkOrdersView]],
        'create' => ['GET', fn () => route('work-orders.create'), $none, [P::WorkOrdersCreate]],
        'store' => ['POST', fn () => route('work-orders.store'), fn () => intakePayload(Client::factory()->create()), [P::WorkOrdersCreate]],
        'show' => ['GET', fn ($o) => route('work-orders.show', $o), $none, [P::WorkOrdersView]],
        'edit' => ['GET', fn ($o) => route('work-orders.edit', $o), $none, [P::WorkOrdersUpdate]],
        'update' => ['PUT', fn ($o) => route('work-orders.update', $o), fn () => ['problem_description' => 'Otra'], [P::WorkOrdersUpdate]],
        'history' => ['GET', fn ($o) => route('work-orders.history', $o), $none, [P::WorkOrdersHistory]],
        'assign' => ['POST', fn ($o) => route('work-orders.assign', $o), fn () => ['technician_id' => null], [P::WorkOrdersAssign]],
        'start-diagnosis' => ['POST', fn ($o) => route('work-orders.start-diagnosis', $o), $none, [P::WorkOrdersDiagnose]],
        'diagnosis' => ['PUT', fn ($o) => route('work-orders.diagnosis', $o), fn () => ['diagnosis' => 'x', 'estimated_delivery_on' => now()->addDay()->toDateString()], [P::WorkOrdersDiagnose]],
        'estimated-delivery' => ['PUT', fn ($o) => route('work-orders.estimated-delivery', $o), fn () => ['estimated_delivery_on' => now()->addDay()->toDateString()], [P::WorkOrdersDiagnose]],
        'pause' => ['POST', fn ($o) => route('work-orders.pause', $o), fn () => ['reason' => 'x'], [P::WorkOrdersDiagnose]],
        'resume' => ['POST', fn ($o) => route('work-orders.resume', $o), $none, [P::WorkOrdersDiagnose]],
        'ready' => ['POST', fn ($o) => route('work-orders.ready', $o), fn () => ['outcome' => 'repaired'], [P::WorkOrdersDiagnose]],
        'withdraw' => ['POST', fn ($o) => route('work-orders.withdraw', $o), $none, [P::WorkOrdersDecide]],
        'cancel' => ['POST', fn ($o) => route('work-orders.cancel', $o), fn () => ['reason' => 'x'], [P::WorkOrdersCancel]],
        'password.reveal' => ['POST', fn ($o) => route('work-orders.password.reveal', $o), $none, [P::WorkOrdersViewPassword]],
        'notes.store' => ['POST', fn ($o) => route('work-orders.notes.store', $o), fn () => ['body' => 'x'], [P::WorkOrdersUpdate]],
        'notes.update' => ['PUT', fn ($o, $n) => route('work-orders.notes.update', [$o, $n]), fn () => ['body' => 'x'], [P::WorkOrdersUpdate, P::WorkOrdersNotesAll]],
        'notes.destroy' => ['DELETE', fn ($o, $n) => route('work-orders.notes.destroy', [$o, $n]), $none, [P::WorkOrdersUpdate, P::WorkOrdersNotesAll]],
        'lookup.clients' => ['GET', fn () => route('work-orders.lookup.clients', ['q' => 'ab']), $none, [P::WorkOrdersCreate]],
        'lookup.devices' => ['GET', fn () => route('work-orders.lookup.devices', ['client' => Client::factory()->create()->id]), $none, [P::WorkOrdersCreate]],
    ];
}

/**
 * @param  list<P>  $granting
 */
function callRoute(User $user, string $method, string $url, array $payload): TestResponse
{
    return test()->actingAs($user)->json($method, $url, $payload);
}
