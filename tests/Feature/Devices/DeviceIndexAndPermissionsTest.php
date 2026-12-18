<?php

use App\Enums\DefaultRole;
use App\Enums\PermissionName;
use App\Models\Client;
use App\Models\Device;
use App\Models\DeviceBrand;
use App\Models\DeviceModel;
use App\Models\DeviceType;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DefaultRolesSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;

require_once __DIR__.'/Support.php';

beforeEach(function () {
    seedPermissions();
    clearCatalog();
    $this->admin = User::factory()->admin()->create();
});

// Index

test('busca por serie o IMEI con o sin espacios y guiones', function (string $term) {
    $hit = Device::factory()->withImei('356938035643809')->create();
    Device::factory()->create(['serial_number' => 'OTRA-999']);

    $this->actingAs($this->admin)->get(route('devices.index', ['q' => $term]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('devices/Index')
            ->has('devices.data', 1)
            ->where('devices.data.0.id', $hit->id)
            ->where('devices.data.0.serial_number', '356938035643809'));
})->with(['356938035643809', '35 693803 564380 9', '35-693803-564380-9', '5643809']);

test('busca por serie con guiones guardada con guiones', function () {
    $hit = Device::factory()->create(['serial_number' => 'SN-ABC 123']);
    Device::factory()->create(['serial_number' => 'ZZZ']);

    foreach (['sn-abc 123', 'SNABC123', 'abc123'] as $term) {
        $this->actingAs($this->admin)->get(route('devices.index', ['q' => $term]))
            ->assertInertia(fn (Assert $page) => $page->has('devices.data', 1)->where('devices.data.0.id', $hit->id));
    }
});

test('busca por marca o modelo, filtra por tipo y pagina', function () {
    $type = DeviceType::factory()->create();
    $brand = DeviceBrand::factory()->create(['name' => 'Zebra Tech']);
    $model = DeviceModel::factory()->create(['device_brand_id' => $brand->id, 'device_type_id' => $type->id, 'name' => 'Cebra 9000']);
    $byBrand = Device::factory()->create(['device_type_id' => $type->id, 'device_brand_id' => $brand->id]);
    $byModel = Device::factory()->create(['device_type_id' => $type->id, 'device_brand_id' => $brand->id, 'device_model_id' => $model->id]);
    Device::factory()->count(16)->create();

    $this->actingAs($this->admin)->get(route('devices.index', ['q' => 'zebra']))
        ->assertInertia(fn (Assert $page) => $page->has('devices.data', 2));
    $this->get(route('devices.index', ['q' => 'cebra 9000']))
        ->assertInertia(fn (Assert $page) => $page->has('devices.data', 1)->where('devices.data.0.id', $byModel->id));
    $this->get(route('devices.index', ['type' => $type->id]))
        ->assertInertia(fn (Assert $page) => $page->has('devices.data', 2)->where('filters.type', $type->id)->has('types'));
    $this->get(route('devices.index'))
        ->assertInertia(fn (Assert $page) => $page->has('devices.data', 15)->where('devices.last_page', 2)->where('devices.total', 18));

    expect([$byBrand->id, $byModel->id])->toHaveCount(2);
});

test('busca por nombre del cliente sin importar acentos ni mayúsculas', function (string $term) {
    $client = Client::factory()->create(['name' => 'José Pérez']);
    $hit = Device::factory()->create(['client_id' => $client->id]);
    Device::factory()->create(['client_id' => Client::factory()->create(['name' => 'Ana Gómez'])->id]);

    $this->actingAs($this->admin)->get(route('devices.index', ['q' => $term]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('devices.data', 1)
            ->where('devices.data.0.id', $hit->id)
            ->where('devices.data.0.client', 'José Pérez'));
})->with(['perez', 'JOSÉ', 'jose perez']);

test('el técnico también busca por nombre del cliente', function () {
    $technician = User::factory()->create();
    app(DefaultRolesSeeder::class)->run();
    $technician->assignRole(Role::findByKey(DefaultRole::Technician));
    $hit = Device::factory()->create(['client_id' => Client::factory()->create(['name' => 'Marta Ibáñez'])->id]);
    Device::factory()->create();

    $this->actingAs($technician)->get(route('devices.index', ['q' => 'ibanez']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('devices.data', 1)->where('devices.data.0.id', $hit->id));
});

test('el listado trae solo los campos necesarios y no devuelve los dados de baja', function () {
    $device = Device::factory()->withModel()->create(['notes' => 'nota privada']);
    Device::factory()->create()->delete();

    $this->actingAs($this->admin)->get(route('devices.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('devices.data', 1)
            ->where('devices.data.0.client', $device->client->name)
            ->missing('devices.data.0.notes')
            ->missing('devices.data.0.client_id'));
});

test('el listado ignora filtros inválidos', function () {
    Device::factory()->count(2)->create();

    $this->actingAs($this->admin)->get(route('devices.index', ['type' => 'abc', 'q' => ['x']]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('filters', ['q' => '', 'type' => null])->has('devices.data', 2));
});

// Permissions

test('Recepción y Técnico ven equipos; solo Recepción los carga; los dos editan', function () {
    app(DefaultRolesSeeder::class)->run();
    $reception = Role::findByKey(DefaultRole::Reception);
    $technician = Role::findByKey(DefaultRole::Technician);

    expect($reception->hasPermissionTo('work_orders.view'))->toBeTrue()
        ->and($reception->hasPermissionTo('work_orders.create'))->toBeTrue()
        ->and($reception->hasPermissionTo('work_orders.update'))->toBeTrue()
        ->and($technician->hasPermissionTo('work_orders.view'))->toBeTrue()
        ->and($technician->hasPermissionTo('work_orders.update'))->toBeTrue()
        ->and($technician->hasPermissionTo('work_orders.create'))->toBeFalse()
        ->and(adminRole()->hasAllPermissions(['work_orders.view', 'work_orders.create', 'work_orders.update']))->toBeTrue();
});

test('cada permiso de órdenes de trabajo declara sus roles', function () {
    expect(PermissionName::WorkOrdersView->defaultRoles())->toBe([DefaultRole::Admin, DefaultRole::Reception, DefaultRole::Technician])
        ->and(PermissionName::WorkOrdersCreate->defaultRoles())->toBe([DefaultRole::Admin, DefaultRole::Reception])
        ->and(PermissionName::WorkOrdersUpdate->defaultRoles())->toBe([DefaultRole::Admin, DefaultRole::Reception, DefaultRole::Technician])
        ->and(PermissionName::WorkOrdersView->label())->not->toBe('permissions.work_orders.view');
});

test('el grupo Órdenes de trabajo aparece en la matriz de roles', function () {
    $this->actingAs($this->admin)->get(route('roles.create'))
        ->assertInertia(fn (Assert $page) => $page->where('permissions', fn ($groups) => collect($groups)->contains(
            fn ($group) => $group['group'] === 'work_orders' && $group['label'] === 'Órdenes de trabajo' && count($group['permissions']) === 11,
        )));
});

test('la migración agrega los permisos de órdenes de trabajo a los roles por defecto existentes y respeta lo que se quitó', function () {
    app(DefaultRolesSeeder::class)->run();
    $technician = Role::findByKey(DefaultRole::Technician);
    $reception = Role::findByKey(DefaultRole::Reception);
    $ids = DB::table('permissions')->where('name', 'like', 'work_orders.%')->pluck('id');
    DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
    DB::table('permissions')->whereIn('id', $ids)->delete();

    (require database_path('migrations/2026_12_20_100006_grant_work_orders_core_permissions_to_default_roles.php'))->up();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    expect($technician->fresh()->permissions()->where('name', 'like', 'work_orders.%')->pluck('name')->sort()->values()->all())->toBe(['work_orders.update', 'work_orders.view'])
        ->and($reception->fresh()->permissions()->where('name', 'like', 'work_orders.%')->pluck('name')->sort()->values()->all())->toBe(['work_orders.create', 'work_orders.update', 'work_orders.view']);

    // Running it again (or a deploy) does not give back what the administrator removed.
    $technician->revokePermissionTo('work_orders.update');
    app(DefaultRolesSeeder::class)->run();
    expect($technician->fresh()->hasPermissionTo('work_orders.update'))->toBeFalse();
});

test('un 403 de equipos no crea ni modifica nada', function () {
    $client = Client::factory()->create();
    $device = Device::factory()->withModel()->forClient($client)->create(['variant' => 'Intacto']);
    $this->actingAs(userWithAllPermissionsExcept(PermissionName::WorkOrdersCreate, PermissionName::WorkOrdersUpdate));

    $this->post(route('clients.devices.store', $client), devicePayload())->assertForbidden();
    $this->put(route('devices.update', $device), devicePayload(['variant' => 'Cambiado']))->assertForbidden();

    expect(Device::query()->count())->toBe(1)->and($device->fresh()->variant)->toBe('Intacto');
});

test('no hay ruta para borrar equipos', function () {
    $device = Device::factory()->create();

    $this->actingAs($this->admin)->delete('/devices/'.$device->id)->assertStatus(405);

    $this->assertModelExists($device);
});
