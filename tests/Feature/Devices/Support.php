<?php

use App\Models\DeviceBrand;
use App\Models\DeviceModel;
use App\Models\DeviceType;
use Database\Factories\DeviceFactory;
use Illuminate\Support\Facades\DB;

/**
 * Valid payload of a device of a type that does NOT require IMEI (a notebook).
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function devicePayload(array $overrides = []): array
{
    $type = DeviceType::factory()->create();
    $brand = DeviceBrand::factory()->create();
    $model = DeviceModel::factory()->create(['device_brand_id' => $brand->id, 'device_type_id' => $type->id]);

    return [
        'device_type_id' => $type->id,
        'device_brand_id' => $brand->id,
        'device_model_id' => $model->id,
        'variant' => '8 GB RAM, 512 GB SSD',
        'serial_number' => 'ABC-123 456',
        'notes' => 'Con rayón en la tapa',
        ...$overrides,
    ];
}

/**
 * Valid payload of a phone (the type requires IMEI).
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function phonePayload(array $overrides = []): array
{
    $type = DeviceType::factory()->phone()->create();
    $brand = DeviceBrand::factory()->create();

    return [
        'device_type_id' => $type->id,
        'device_brand_id' => $brand->id,
        'device_model_id' => null,
        'variant' => '128 GB, negro',
        'serial_number' => DeviceFactory::imei(),
        ...$overrides,
    ];
}

function enablePagesWithoutVue(): void
{
    // The Vue screens are made by frontend-ux: the tests only check props and status.
    config(['inertia.testing.ensure_pages_exist' => false]);
}

/**
 * The migration seeds the device catalog into every database (also the test
 * one). Tests that count or list catalog rows start from an empty catalog (the
 * transaction of RefreshDatabase brings the seeded rows back afterwards).
 */
function clearCatalog(): void
{
    foreach (['common_faults', 'devices', 'device_models', 'device_brands', 'device_types'] as $table) {
        DB::table($table)->delete();
    }
}
