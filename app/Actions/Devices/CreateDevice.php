<?php

namespace App\Actions\Devices;

use App\Models\Device;

/**
 * Creates a device of a client. The same action serves the client's card and
 * (Step 4) the intake. The known serial notice is validated in the Form
 * Request; serial_normalized, the audit columns and the log come from the model.
 */
class CreateDevice
{
    /**
     * @param  array<string, mixed>  $data  validated fields (fillable)
     */
    public function handle(array $data): Device
    {
        return Device::create($data);
    }
}
