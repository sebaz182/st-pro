<?php

use App\Actions\Catalog\FindOrCreateDeviceBrand;
use App\Actions\Catalog\FindOrCreateDeviceModel;
use App\Enums\PermissionName;
use App\Models\CommonFault;
use App\Models\DeviceBrand;
use App\Models\DeviceModel;
use App\Models\DeviceType;
use App\Models\User;

require_once __DIR__.'/../Devices/Support.php';

beforeEach(function () {
    seedPermissions();
    clearCatalog();
    $this->admin = User::factory()->admin()->create();
});

test('las opciones traen tipos y marcas activos con accesorios, checklist e IMEI', function () {
    $phone = DeviceType::factory()->phone()->create();
    DeviceType::factory()->inactive()->create();
    $brand = DeviceBrand::factory()->create();
    DeviceBrand::factory()->inactive()->create();

    $response = $this->actingAs($this->admin)->getJson(route('catalog.options'))->assertOk();

    $types = collect($response->json('types'));
    expect($types->pluck('id')->all())->toBe([$phone->id])
        ->and($types->first())->toHaveKeys(['id', 'name', 'requires_imei', 'accessory_options', 'intake_checklist'])
        ->and($types->first()['requires_imei'])->toBeTrue()
        ->and(collect($response->json('brands'))->pluck('id')->all())->toBe([$brand->id])
        ->and($response->json('models'))->toBe([])
        ->and($response->json('faults'))->toBe([]);
});

test('con marca y tipo trae solo los modelos activos de ese par, y con tipo las fallas del tipo y las generales', function () {
    $type = DeviceType::factory()->create();
    $brand = DeviceBrand::factory()->create();
    $model = DeviceModel::factory()->create(['device_brand_id' => $brand->id, 'device_type_id' => $type->id]);
    DeviceModel::factory()->inactive()->create(['device_brand_id' => $brand->id, 'device_type_id' => $type->id]);
    DeviceModel::factory()->create(['device_brand_id' => $brand->id]);
    $general = CommonFault::factory()->create();
    $own = CommonFault::factory()->forType($type)->create();
    CommonFault::factory()->forType()->create();
    CommonFault::factory()->inactive()->create();

    $response = $this->actingAs($this->admin)->getJson(route('catalog.options', ['brand' => $brand->id, 'type' => $type->id]))->assertOk();

    expect(collect($response->json('models'))->pluck('id')->all())->toBe([$model->id])
        ->and(collect($response->json('faults'))->pluck('id')->sort()->values()->all())->toBe([$general->id, $own->id]);
});

test('las opciones piden permiso de ingreso, edición de equipos o configuración del taller', function () {
    $this->actingAs(User::factory()->create())->getJson(route('catalog.options'))->assertForbidden();
    $this->actingAs(userWithPermissions([PermissionName::WorkOrdersView]))->getJson(route('catalog.options'))->assertForbidden();
    $this->actingAs(userWithPermissions([PermissionName::WorkOrdersCreate]))->getJson(route('catalog.options'))->assertOk();
});

// On the fly creation

test('FindOrCreateDeviceBrand crea, devuelve la existente y reactiva la desactivada', function () {
    $find = app(FindOrCreateDeviceBrand::class);

    $new = $find->handle('  Nueva Marca ');
    expect($new->wasRecentlyCreated)->toBeTrue()->and($new->name)->toBe('Nueva Marca');

    $same = $find->handle('nueva MARCA');
    expect($same->id)->toBe($new->id)->and($same->wasRecentlyCreated)->toBeFalse();

    $new->update(['is_active' => false]);
    $reactivated = $find->handle('Nueva marca.');
    expect($reactivated->id)->toBe($new->id)->and($reactivated->is_active)->toBeTrue()
        ->and(DeviceBrand::query()->count())->toBe(1);
});

test('FindOrCreateDeviceModel deduplica por marca y tipo y reactiva', function () {
    $find = app(FindOrCreateDeviceModel::class);
    $brand = DeviceBrand::factory()->create();
    $type = DeviceType::factory()->create();
    $other = DeviceType::factory()->create();

    $model = $find->handle($brand, $type, 'Galaxy A15');
    expect($model->wasRecentlyCreated)->toBeTrue();

    expect($find->handle($brand, $type, 'galaxy  a15')->id)->toBe($model->id);
    expect($find->handle($brand, $other, 'Galaxy A15')->id)->not->toBe($model->id);

    $model->update(['is_active' => false]);
    expect($find->handle($brand, $type, 'Galaxy A15')->is_active)->toBeTrue()
        ->and(DeviceModel::query()->count())->toBe(2);
});

test('el alta al vuelo de marca responde 201 si es nueva, 200 si ya existía y reactiva', function () {
    $this->actingAs(userWithPermissions([PermissionName::WorkOrdersCreate]));

    $this->postJson(route('catalog.brands.quick'), ['name' => 'Marca Nueva'])
        ->assertCreated()->assertJsonPath('brand.name', 'Marca Nueva')->assertJsonPath('created', true);

    DeviceBrand::query()->update(['is_active' => false]);

    $this->postJson(route('catalog.brands.quick'), ['name' => 'marca nueva'])
        ->assertOk()->assertJsonPath('created', false)->assertJsonPath('brand.name', 'Marca Nueva');

    expect(DeviceBrand::query()->count())->toBe(1)->and(DeviceBrand::query()->first()->is_active)->toBeTrue();
});

test('el alta al vuelo de modelo exige marca y tipo activos, deduplica y reactiva', function () {
    $brand = DeviceBrand::factory()->create();
    $type = DeviceType::factory()->create();
    $this->actingAs(userWithPermissions([PermissionName::WorkOrdersCreate]));

    $payload = ['device_brand_id' => $brand->id, 'device_type_id' => $type->id, 'name' => 'Moto G54'];

    $this->postJson(route('catalog.models.quick'), $payload)
        ->assertCreated()->assertJsonPath('model.name', 'Moto G54')->assertJsonPath('model.device_brand_id', $brand->id);

    DeviceModel::query()->update(['is_active' => false]);
    $this->postJson(route('catalog.models.quick'), [...$payload, 'name' => 'MOTO g54'])->assertOk()->assertJsonPath('created', false);
    expect(DeviceModel::query()->count())->toBe(1)->and(DeviceModel::query()->first()->is_active)->toBeTrue();

    $brand->update(['is_active' => false]);
    $this->postJson(route('catalog.models.quick'), [...$payload, 'name' => 'Otro'])->assertUnprocessable()->assertJsonValidationErrors('device_brand_id');
});

test('el alta al vuelo valida el nombre', function () {
    $this->actingAs($this->admin)->postJson(route('catalog.brands.quick'), ['name' => '...'])->assertUnprocessable()->assertJsonValidationErrors('name');
    $this->postJson(route('catalog.brands.quick'), ['name' => str_repeat('a', 101)])->assertUnprocessable();
    $this->postJson(route('catalog.brands.quick'), [])->assertUnprocessable();
});

test('el alta al vuelo la puede hacer quien configura el taller aunque no ingrese equipos', function () {
    $this->actingAs(userWithPermissions([PermissionName::SettingsWorkshop]))
        ->postJson(route('catalog.brands.quick'), ['name' => 'Marca'])->assertCreated();
});

test('sin permiso o sin sesión el alta al vuelo se rechaza', function () {
    $this->postJson(route('catalog.brands.quick'), ['name' => 'Marca'])->assertUnauthorized();
    $this->actingAs(userWithPermissions([PermissionName::WorkOrdersView, PermissionName::ClientsCreate]))
        ->postJson(route('catalog.brands.quick'), ['name' => 'Marca'])->assertForbidden();

    expect(DeviceBrand::query()->count())->toBe(0);
});
