<?php

use App\Enums\ActivityLog;
use App\Models\Device;
use App\Models\DeviceType;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Devices/Support.php';

beforeEach(function () {
    seedPermissions();
    clearCatalog();
    enablePagesWithoutVue();
    $this->admin = User::factory()->admin()->create();
});

test('el listado de tipos pagina, busca y filtra por activo', function () {
    DeviceType::factory()->create(['name' => 'Parlante bluetooth']);
    DeviceType::factory()->inactive()->create(['name' => 'Parlante viejo']);
    DeviceType::factory()->create(['name' => 'Router']);

    $this->actingAs($this->admin)->get(route('catalog.types.index', ['q' => 'parlante', 'status' => 'active']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/catalog/Types')
            ->where('filters', ['q' => 'parlante', 'status' => 'active'])
            ->has('types.data', 1)
            ->where('types.data.0.name', 'Parlante bluetooth')
            ->where('types.data.0.in_use', false)
            ->has('types.data.0.intake_checklist.0', fn (Assert $item) => $item->has('key')->has('label')));
});

test('crea un tipo con accesorios y checklist con key por slug único', function () {
    $this->actingAs($this->admin)->post(route('catalog.types.store'), [
        'name' => 'Consola portátil',
        'requires_imei' => false,
        'sort_order' => 5,
        'is_active' => true,
        'accessory_options' => ['Cargador', ' cable ', 'Cable', ''],
        'intake_checklist' => [
            ['label' => 'Enciende'],
            ['label' => 'Pantalla táctil'],
            ['label' => 'Pantalla Táctil'],
        ],
    ])->assertRedirect(route('catalog.types.index'))->assertSessionHas('success');

    $type = DeviceType::query()->where('name', 'Consola portátil')->firstOrFail();

    expect($type->accessory_options)->toBe(['Cargador', 'cable'])
        ->and($type->intake_checklist)->toBe([
            ['key' => 'enciende', 'label' => 'Enciende'],
            ['key' => 'pantalla_tactil', 'label' => 'Pantalla táctil'],
            ['key' => 'pantalla_tactil_2', 'label' => 'Pantalla Táctil'],
        ])
        ->and($type->created_by)->toBe($this->admin->id);
});

test('renombrar un ítem del checklist no cambia su key y uno nuevo recibe una key libre', function () {
    $type = DeviceType::factory()->create(['intake_checklist' => [
        ['key' => 'enciende', 'label' => 'Enciende'],
        ['key' => 'pantalla', 'label' => 'Pantalla'],
    ]]);

    $this->actingAs($this->admin)->put(route('catalog.types.update', $type), [
        'name' => $type->name,
        'intake_checklist' => [
            ['key' => 'enciende', 'label' => 'Prende'],
            ['key' => 'pantalla', 'label' => 'Display'],
            ['label' => 'Pantalla'],
            ['key' => 'inventada', 'label' => 'Audio'],
        ],
    ])->assertSessionHasNoErrors();

    expect($type->fresh()->intake_checklist)->toBe([
        ['key' => 'enciende', 'label' => 'Prende'],
        ['key' => 'pantalla', 'label' => 'Display'],
        ['key' => 'pantalla_2', 'label' => 'Pantalla'],
        ['key' => 'audio', 'label' => 'Audio'],
    ]);
});

test('un ítem quitado del checklist desaparece pero los demás conservan la key', function () {
    $type = DeviceType::factory()->create(['intake_checklist' => [
        ['key' => 'a', 'label' => 'A'],
        ['key' => 'b', 'label' => 'B'],
    ]]);

    $this->actingAs($this->admin)->put(route('catalog.types.update', $type), [
        'name' => $type->name,
        'intake_checklist' => [['key' => 'b', 'label' => 'B']],
    ]);

    expect($type->fresh()->intake_checklist)->toBe([['key' => 'b', 'label' => 'B']]);
});

test('valida el tipo: nombre repetido, vacío o con caracteres de control', function (array $override, string $field) {
    DeviceType::factory()->create(['name' => 'Router']);

    $this->actingAs($this->admin)->post(route('catalog.types.store'), ['name' => 'Otro', ...$override])
        ->assertSessionHasErrors($field);
})->with([
    'repetido' => [['name' => 'Router'], 'name'],
    'vacío' => [['name' => ''], 'name'],
    'control' => [['name' => "Ra\x07dio"], 'name'],
    'ítem sin texto' => [['intake_checklist' => [['label' => '']]], 'intake_checklist.0.label'],
    'orden negativo' => [['sort_order' => -1], 'sort_order'],
]);

test('edita el tipo y deja el cambio en el log de configuración', function () {
    $type = DeviceType::factory()->create(['name' => 'Router', 'requires_imei' => false]);

    $this->actingAs($this->admin)->put(route('catalog.types.update', $type), ['name' => 'Router wifi', 'requires_imei' => true])
        ->assertSessionHasNoErrors();

    expect($type->fresh())->name->toBe('Router wifi')->requires_imei->toBeTrue()->updated_by->toBe($this->admin->id);

    $log = Activity::query()->where('subject_type', 'device_type')->where('subject_id', $type->id)->latest('id')->first();
    expect($log->log_name)->toBe(ActivityLog::Settings->value)->and($log->event)->toBe('updated');
});

test('desactivar y activar un tipo', function () {
    $type = DeviceType::factory()->create();

    $this->actingAs($this->admin)->patch(route('catalog.types.toggle', $type), ['is_active' => false])->assertSessionHas('success');
    expect($type->fresh()->is_active)->toBeFalse();

    $this->patch(route('catalog.types.toggle', $type), ['is_active' => true]);
    expect($type->fresh()->is_active)->toBeTrue();
});

test('un tipo sin uso se borra', function () {
    $type = DeviceType::factory()->create();

    $this->actingAs($this->admin)->delete(route('catalog.types.destroy', $type))->assertSessionHas('success');

    $this->assertDatabaseMissing('device_types', ['id' => $type->id]);
});

test('un tipo usado por un equipo, aunque esté dado de baja, no se borra: se desactiva', function () {
    $type = DeviceType::factory()->create();
    $device = Device::factory()->create(['device_type_id' => $type->id]);
    $device->delete();

    $this->actingAs($this->admin)->delete(route('catalog.types.destroy', $type))
        ->assertSessionHas('success', __('catalog.flash.type_in_use'));

    expect($type->fresh()->is_active)->toBeFalse();
});

test('un tipo con modelos no se borra', function () {
    $device = Device::factory()->withModel()->create();
    $type = DeviceType::query()->find($device->device_type_id);
    $device->forceDelete();

    $this->actingAs($this->admin)->delete(route('catalog.types.destroy', $type));

    $this->assertDatabaseHas('device_types', ['id' => $type->id, 'is_active' => false]);
});
