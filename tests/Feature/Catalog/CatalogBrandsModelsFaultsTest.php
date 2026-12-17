<?php

use App\Models\CommonFault;
use App\Models\Device;
use App\Models\DeviceBrand;
use App\Models\DeviceModel;
use App\Models\DeviceType;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Devices/Support.php';

beforeEach(function () {
    seedPermissions();
    clearCatalog();
    enablePagesWithoutVue();
    $this->admin = User::factory()->admin()->create();
});

// Brands

test('el listado de marcas busca y filtra por activo', function () {
    DeviceBrand::factory()->create(['name' => 'Zeta Uno']);
    DeviceBrand::factory()->inactive()->create(['name' => 'Zeta Dos']);
    DeviceBrand::factory()->create(['name' => 'Otra']);

    $this->actingAs($this->admin)->get(route('catalog.brands.index', ['q' => 'zeta', 'status' => 'inactive']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/catalog/Brands')
            ->has('brands.data', 1)
            ->where('brands.data.0.name', 'Zeta Dos')
            ->where('brands.data.0.is_active', false));
});

test('crea y edita una marca', function () {
    $this->actingAs($this->admin)->post(route('catalog.brands.store'), ['name' => 'Nokia', 'is_active' => true])
        ->assertRedirect(route('catalog.brands.index'));

    $brand = DeviceBrand::query()->where('name', 'Nokia')->firstOrFail();
    expect($brand->name_normalized)->toBe('nokia')->and($brand->created_by)->toBe($this->admin->id);

    $this->put(route('catalog.brands.update', $brand), ['name' => 'Nokia Mobile'])->assertSessionHasNoErrors();
    expect($brand->fresh()->name)->toBe('Nokia Mobile');
});

test('no deja crear una marca repetida aunque cambie mayúsculas, tildes o espacios, ni desactivada', function (string $name) {
    DeviceBrand::factory()->inactive()->create(['name' => 'Motorola']);

    $this->actingAs($this->admin)->post(route('catalog.brands.store'), ['name' => $name])->assertSessionHasErrors('name');

    expect(DeviceBrand::query()->count())->toBe(1);
})->with(['motorola', ' MOTORÓLA ', 'Motorola.']);

test('al editar una marca puede conservar su nombre pero no tomar el de otra', function () {
    $a = DeviceBrand::factory()->create(['name' => 'Alfa']);
    DeviceBrand::factory()->create(['name' => 'Beta']);

    $this->actingAs($this->admin)->put(route('catalog.brands.update', $a), ['name' => 'ALFA'])->assertSessionHasNoErrors();
    $this->put(route('catalog.brands.update', $a), ['name' => 'beta'])->assertSessionHasErrors('name');
});

test('una marca sin uso se borra y una con modelos o equipos se desactiva', function () {
    $free = DeviceBrand::factory()->create();
    $withModel = DeviceBrand::factory()->create();
    DeviceModel::factory()->create(['device_brand_id' => $withModel->id]);
    $withDevice = DeviceBrand::factory()->create();
    Device::factory()->create(['device_brand_id' => $withDevice->id]);

    $this->actingAs($this->admin);
    $this->delete(route('catalog.brands.destroy', $free));
    $this->delete(route('catalog.brands.destroy', $withModel));
    $this->delete(route('catalog.brands.destroy', $withDevice))->assertSessionHas('success', __('catalog.flash.brand_in_use'));

    $this->assertDatabaseMissing('device_brands', ['id' => $free->id]);
    $this->assertDatabaseHas('device_brands', ['id' => $withModel->id, 'is_active' => false]);
    $this->assertDatabaseHas('device_brands', ['id' => $withDevice->id, 'is_active' => false]);
});

test('activa y desactiva una marca', function () {
    $brand = DeviceBrand::factory()->create();

    $this->actingAs($this->admin)->patch(route('catalog.brands.toggle', $brand), ['is_active' => false]);
    expect($brand->fresh()->is_active)->toBeFalse();
    $this->patch(route('catalog.brands.toggle', $brand), ['is_active' => true]);
    expect($brand->fresh()->is_active)->toBeTrue();
});

// Models

test('el listado de modelos filtra por marca, tipo y búsqueda', function () {
    $brand = DeviceBrand::factory()->create();
    $type = DeviceType::factory()->create();
    DeviceModel::factory()->create(['device_brand_id' => $brand->id, 'device_type_id' => $type->id, 'name' => 'Alfa 1']);
    DeviceModel::factory()->create(['device_brand_id' => $brand->id, 'name' => 'Alfa 2']);
    DeviceModel::factory()->create(['name' => 'Alfa 3']);

    $this->actingAs($this->admin)->get(route('catalog.models.index', ['brand' => $brand->id, 'type' => $type->id, 'q' => 'alfa']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/catalog/Models')
            ->has('models.data', 1)
            ->where('models.data.0.name', 'Alfa 1')
            ->where('models.data.0.brand', $brand->name)
            ->has('brands')->has('types'));

    $this->get(route('catalog.models.index', ['brand' => 'x; drop']))
        ->assertInertia(fn (Assert $page) => $page->where('filters.brand', null)->has('models.data', 3));
});

test('crea un modelo y no deja repetirlo para la misma marca y tipo, pero sí en otro tipo', function () {
    $brand = DeviceBrand::factory()->create();
    $type = DeviceType::factory()->create();
    $other = DeviceType::factory()->create();

    $this->actingAs($this->admin)->post(route('catalog.models.store'), ['device_brand_id' => $brand->id, 'device_type_id' => $type->id, 'name' => 'Galaxy A15'])
        ->assertRedirect(route('catalog.models.index'));
    $this->post(route('catalog.models.store'), ['device_brand_id' => $brand->id, 'device_type_id' => $type->id, 'name' => 'galaxy  a15'])
        ->assertSessionHasErrors('name');
    $this->post(route('catalog.models.store'), ['device_brand_id' => $brand->id, 'device_type_id' => $other->id, 'name' => 'Galaxy A15'])
        ->assertSessionHasNoErrors();

    expect(DeviceModel::query()->count())->toBe(2);
});

test('edita y activa o desactiva un modelo; sin uso se borra y con equipos se desactiva', function () {
    $model = DeviceModel::factory()->create();

    $this->actingAs($this->admin)->put(route('catalog.models.update', $model), [
        'device_brand_id' => $model->device_brand_id, 'device_type_id' => $model->device_type_id, 'name' => 'Nuevo nombre',
    ])->assertSessionHasNoErrors();
    expect($model->fresh()->name)->toBe('Nuevo nombre');

    $this->patch(route('catalog.models.toggle', $model), ['is_active' => false]);
    expect($model->fresh()->is_active)->toBeFalse();

    $used = DeviceModel::factory()->create();
    Device::factory()->create(['device_type_id' => $used->device_type_id, 'device_brand_id' => $used->device_brand_id, 'device_model_id' => $used->id]);

    $this->delete(route('catalog.models.destroy', $used))->assertSessionHas('success', __('catalog.flash.model_in_use'));
    $this->delete(route('catalog.models.destroy', $model));

    $this->assertDatabaseHas('device_models', ['id' => $used->id, 'is_active' => false]);
    $this->assertDatabaseMissing('device_models', ['id' => $model->id]);
});

// Common faults

test('crea, edita, ordena y filtra fallas frecuentes por tipo o generales', function () {
    $type = DeviceType::factory()->create();

    $this->actingAs($this->admin)->post(route('catalog.faults.store'), ['name' => 'No enciende', 'device_type_id' => null, 'sort_order' => 2])
        ->assertRedirect(route('catalog.faults.index'));
    $this->post(route('catalog.faults.store'), ['name' => 'Pantalla rota', 'device_type_id' => $type->id, 'sort_order' => 1]);

    $fault = CommonFault::query()->where('name', 'Pantalla rota')->firstOrFail();
    $this->put(route('catalog.faults.update', $fault), ['name' => 'Pantalla quebrada', 'device_type_id' => $type->id, 'sort_order' => 1]);
    expect($fault->fresh()->name)->toBe('Pantalla quebrada');

    $this->get(route('catalog.faults.index', ['type' => 'general']))
        ->assertInertia(fn (Assert $page) => $page->component('settings/catalog/Faults')->has('faults.data', 1)->where('faults.data.0.name', 'No enciende')->where('faults.data.0.type', null));
    $this->get(route('catalog.faults.index', ['type' => $type->id]))
        ->assertInertia(fn (Assert $page) => $page->has('faults.data', 1)->where('faults.data.0.type', $type->name));
    $this->get(route('catalog.faults.index'))
        ->assertInertia(fn (Assert $page) => $page->where('faults.data.0.name', 'Pantalla quebrada'));
});

test('una falla se desactiva y se borra (no está referenciada desde ningún lado)', function () {
    $fault = CommonFault::factory()->create();

    $this->actingAs($this->admin)->patch(route('catalog.faults.toggle', $fault), ['is_active' => false]);
    expect($fault->fresh()->is_active)->toBeFalse();

    $this->delete(route('catalog.faults.destroy', $fault))->assertSessionHas('success', __('catalog.flash.fault_deleted'));
    $this->assertDatabaseMissing('common_faults', ['id' => $fault->id]);
});

test('valida la falla: nombre y tipo existente', function () {
    $this->actingAs($this->admin)->post(route('catalog.faults.store'), ['name' => '', 'device_type_id' => 9999])
        ->assertSessionHasErrors(['name', 'device_type_id']);
});
