<?php

namespace App\Actions\Catalog;

use App\Models\DeviceModel;

class SaveDeviceModel
{
    /**
     * @param  array<string, mixed>  $data  device_brand_id, device_type_id, name, is_active
     */
    public function handle(?DeviceModel $model, array $data): DeviceModel
    {
        $model ??= new DeviceModel;
        $model->fill($data)->save();

        return $model;
    }
}
