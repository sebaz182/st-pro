<?php

use App\Enums\PermissionName;
use App\Models\Client;
use App\Models\Device;
use App\Models\DeviceType;
use App\Models\User;
use App\Models\WorkOrder;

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
