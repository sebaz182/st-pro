<?php

namespace App\Actions\Devices;

use App\Models\Device;

class UpdateDevice
{
    /**
     * @param  array<string, mixed>  $data  validated fields (fillable, without client_id)
     */
    public function handle(Device $device, array $data): Device
    {
        $device->update($data);

        return $device;
    }
}
