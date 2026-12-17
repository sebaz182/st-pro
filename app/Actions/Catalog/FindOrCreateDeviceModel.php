<?php

namespace App\Actions\Catalog;

use App\Models\DeviceBrand;
use App\Models\DeviceModel;
use App\Models\DeviceType;
use App\Support\ClientNameNormalizer;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * On the fly creation of a model of a brand and type: deduplicated by the
 * normalized name, also against deactivated models, which are reactivated.
 * Check $model->wasRecentlyCreated to know if it is new.
 */
class FindOrCreateDeviceModel
{
    public function handle(DeviceBrand $brand, DeviceType $type, string $name): DeviceModel
    {
        $name = trim($name);
        $normalized = ClientNameNormalizer::normalize($name);

        $find = fn () => DeviceModel::query()
            ->where('device_brand_id', $brand->id)
            ->where('device_type_id', $type->id)
            ->where('name_normalized', $normalized);

        $model = $find()->first();

        if ($model === null) {
            try {
                return DeviceModel::create([
                    'device_brand_id' => $brand->id,
                    'device_type_id' => $type->id,
                    'name' => $name,
                    'is_active' => true,
                ]);
            } catch (UniqueConstraintViolationException) {
                $model = $find()->firstOrFail();
            }
        }

        if (! $model->is_active) {
            $model->update(['is_active' => true]);
        }

        return $model;
    }
}
