<?php

namespace App\Actions\WorkOrders;

use App\Models\Client;
use App\Models\Device;

/**
 * Devices of a client for the selector of the intake: just what the screen
 * shows plus the type, whose checklist and accessories come with the catalog options.
 */
class ListClientDevices
{
    /**
     * @return list<array<string, mixed>>
     */
    public function handle(Client $client): array
    {
        return $client->devices()
            ->with(['type:id,name,requires_imei', 'brand:id,name', 'deviceModel:id,name'])
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(fn (Device $device) => [
                'id' => $device->id,
                'name' => $device->name,
                'type' => $device->type?->name,
                'device_type_id' => $device->device_type_id,
                'variant' => $device->variant,
                'serial_label' => __($device->type?->requires_imei ? 'devices.attributes.imei' : 'devices.attributes.serial_number'),
                'serial_number' => $device->serial_number,
            ])
            ->all();
    }
}
