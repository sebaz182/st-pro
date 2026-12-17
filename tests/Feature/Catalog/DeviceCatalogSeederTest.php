<?php

use App\Models\CommonFault;
use App\Models\DeviceBrand;
use App\Models\DeviceModel;
use App\Models\DeviceType;
use Database\Seeders\DeviceCatalogSeeder;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Devices/Support.php';

beforeEach(function () {
    clearCatalog();
});

test('el catálogo inicial carga tipos, marcas, modelos y fallas', function () {
    (new DeviceCatalogSeeder)->run();

    expect(DeviceType::count())->toBeGreaterThan(0)
        ->and(DeviceBrand::count())->toBeGreaterThan(0)
        ->and(DeviceModel::count())->toBeGreaterThan(0)
        ->and(CommonFault::count())->toBeGreaterThan(0)
        ->and(CommonFault::whereNull('device_type_id')->count())->toBeGreaterThan(0);
});

test('correrlo dos veces no duplica nada', function () {
    (new DeviceCatalogSeeder)->run();
    $counts = [DeviceType::count(), DeviceBrand::count(), DeviceModel::count(), CommonFault::count()];

    (new DeviceCatalogSeeder)->run();

    expect([DeviceType::count(), DeviceBrand::count(), DeviceModel::count(), CommonFault::count()])->toBe($counts);
});

test('no pisa lo que el negocio editó o desactivó', function () {
    (new DeviceCatalogSeeder)->run();

    $type = DeviceType::where('requires_imei', true)->first();
    $type->update(['accessory_options' => ['Solo funda'], 'is_active' => false, 'sort_order' => 999]);
    $brand = DeviceBrand::first();
    $brand->update(['is_active' => false]);
    $fault = CommonFault::first();
    $fault->update(['is_active' => false]);
    $checklist = $type->fresh()->intake_checklist;

    (new DeviceCatalogSeeder)->run();

    expect($type->fresh()->accessory_options)->toBe(['Solo funda'])
        ->and($type->fresh()->is_active)->toBeFalse()
        ->and($type->fresh()->sort_order)->toBe(999)
        ->and($type->fresh()->intake_checklist)->toBe($checklist)
        ->and($brand->fresh()->is_active)->toBeFalse()
        ->and($fault->fresh()->is_active)->toBeFalse();
});

test('conserva lo que el negocio creó y repone un modelo borrado al volver a correr el seeder', function () {
    (new DeviceCatalogSeeder)->run();
    $own = DeviceBrand::factory()->create(['name' => 'Marca propia del taller']);
    $total = DeviceModel::count();
    DeviceModel::query()->first()->delete();

    (new DeviceCatalogSeeder)->run();

    expect(DeviceModel::count())->toBe($total)
        ->and(DeviceBrand::where('id', $own->id)->exists())->toBeTrue();
});

test('la migración de datos del catálogo no borra nada al revertirse', function () {
    (new DeviceCatalogSeeder)->run();
    $own = DeviceType::factory()->create(['name' => 'Tipo propio']);
    $before = DeviceType::count();

    $migration = require base_path('database/migrations/2026_12_20_100005_seed_device_catalog.php');
    $migration->down();

    expect(DeviceType::count())->toBe($before)->and(DeviceType::find($own->id))->not->toBeNull();
    expect(DB::table('device_brands')->count())->toBeGreaterThan(0);
});
