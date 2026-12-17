<?php

namespace App\Http\Requests\Devices;

use App\Models\Device;

/**
 * Edit of a device: same rules as the creation, but the client does not change
 * and the notice of a known serial ignores the device itself.
 */
class UpdateDeviceRequest extends StoreDeviceRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', Device::class);
    }

    protected function currentDevice(): ?Device
    {
        $device = $this->route('device');

        return $device instanceof Device ? $device : null;
    }

    protected function clientRules(): array
    {
        return [];
    }
}
