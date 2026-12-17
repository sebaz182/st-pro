<?php

namespace App\Actions\Catalog;

use App\Models\DeviceBrand;

class SaveDeviceBrand
{
    /**
     * @param  array<string, mixed>  $data  name, is_active
     */
    public function handle(?DeviceBrand $brand, array $data): DeviceBrand
    {
        $brand ??= new DeviceBrand;
        $brand->fill($data)->save();

        return $brand;
    }
}
