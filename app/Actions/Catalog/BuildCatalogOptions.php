<?php

namespace App\Actions\Catalog;

use App\Models\CommonFault;
use App\Models\DeviceBrand;
use App\Models\DeviceModel;
use App\Models\DeviceType;

/**
 * Data for the selectors of the device form and the intake: active types
 * (with accessories, checklist and requires_imei) and brands; the active
 * models of a brand and type and the quick faults of a type only when asked
 * (the model list can be long).
 */
class BuildCatalogOptions
{
    /**
     * @return array{types: list<array<string, mixed>>, brands: list<array<string, mixed>>, models: list<array<string, mixed>>, faults: list<array<string, mixed>>}
     */
    public function handle(?int $brandId = null, ?int $typeId = null): array
    {
        return [
            'types' => DeviceType::query()->active()->ordered()->get()->map(fn (DeviceType $type) => [
                'id' => $type->id,
                'name' => $type->name,
                'requires_imei' => $type->requires_imei,
                'accessory_options' => $type->accessory_options ?? [],
                'intake_checklist' => $type->intake_checklist ?? [],
            ])->all(),
            'brands' => DeviceBrand::query()->active()->ordered()->get(['id', 'name'])
                ->map(fn (DeviceBrand $brand) => ['id' => $brand->id, 'name' => $brand->name])->all(),
            'models' => $brandId && $typeId
                ? DeviceModel::query()->active()->ordered()
                    ->where('device_brand_id', $brandId)->where('device_type_id', $typeId)
                    ->get(['id', 'name', 'device_brand_id', 'device_type_id'])
                    ->map(fn (DeviceModel $model) => [
                        'id' => $model->id,
                        'name' => $model->name,
                        'device_brand_id' => $model->device_brand_id,
                        'device_type_id' => $model->device_type_id,
                    ])->all()
                : [],
            'faults' => $typeId
                ? CommonFault::query()->active()->forType($typeId)->ordered()->get(['id', 'name'])
                    ->map(fn (CommonFault $fault) => ['id' => $fault->id, 'name' => $fault->name])->all()
                : [],
        ];
    }
}
