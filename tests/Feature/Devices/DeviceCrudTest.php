<?php

use App\Enums\ActivityLog;
use App\Enums\PermissionName;
use App\Models\Client;
use App\Models\Device;
use App\Models\DeviceBrand;
use App\Models\DeviceModel;
use App\Models\DeviceType;
use App\Models\User;
use App\Rules\Imei;
use Database\Factories\DeviceFactory;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/Support.php';

beforeEach(function () {
    seedPermissions();
    clearCatalog();
    $this->admin = User::factory()->admin()->create();
    $this->client = Client::factory()->create();
});

test('el formulario de alta trae el cliente, las opciones y los avisos', function () {
    DeviceType::factory()->phone()->create();

    $this->actingAs($this->admin)->get(route('clients.devices.create', $this->client))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('devices/Create')
            ->where('client', ['id' => $this->client->id, 'name' => $this->client->name])
            ->has('options.types', 1)
            ->has('options.brands')
            ->where('duplicates', []));
});

test('crea un equipo del cliente y deja auditoría y log del taller', function () {
    $payload = devicePayload();

    $this->actingAs($this->admin)->post(route('clients.devices.store', $this->client), $payload)
        ->assertRedirect(route('clients.show', $this->client))
        ->assertSessionHas('success');

    $device = Device::query()->firstOrFail();
    expect($device->client_id)->toBe($this->client->id)
        ->and($device->device_model_id)->toBe($payload['device_model_id'])
        ->and($device->serial_number)->toBe('ABC-123 456')
        ->and($device->serial_normalized)->toBe('ABC123456')
        ->and($device->created_by)->toBe($this->admin->id);

    $log = Activity::query()->where('subject_type', 'device')->where('subject_id', $device->id)->first();
    expect($log->log_name)->toBe(ActivityLog::Workshop->value)->and($log->event)->toBe('created');
});

test('no se puede forzar otro cliente por el cuerpo: manda el de la ruta', function () {
    $other = Client::factory()->create();

    $this->actingAs($this->admin)->post(route('clients.devices.store', $this->client), [...devicePayload(), 'client_id' => $other->id]);

    expect(Device::query()->firstOrFail()->client_id)->toBe($this->client->id);
});

test('no se carga un equipo a un cliente dado de baja', function () {
    $this->client->delete();

    $this->actingAs($this->admin)->post(route('clients.devices.store', $this->client), devicePayload())->assertNotFound();
    $this->get(route('clients.devices.create', $this->client))->assertNotFound();

    expect(Device::query()->count())->toBe(0);
});

test('valida tipo y marca activos, y que el modelo sea de esa marca y de ese tipo', function (string $field, Closure $override) {
    $payload = devicePayload();

    $this->actingAs($this->admin)->post(route('clients.devices.store', $this->client), [...$payload, ...$override($payload)])
        ->assertSessionHasErrors($field);

    expect(Device::query()->count())->toBe(0);
})->with([
    'tipo desactivado' => ['device_type_id', fn () => ['device_type_id' => DeviceType::factory()->inactive()->create()->id]],
    'marca desactivada' => ['device_brand_id', fn () => ['device_brand_id' => DeviceBrand::factory()->inactive()->create()->id]],
    'tipo inexistente' => ['device_type_id', fn () => ['device_type_id' => 999999]],
    'modelo de otra marca' => ['device_model_id', fn ($p) => ['device_model_id' => DeviceModel::factory()->create(['device_type_id' => $p['device_type_id']])->id]],
    'modelo de otro tipo' => ['device_model_id', fn ($p) => ['device_model_id' => DeviceModel::factory()->create(['device_brand_id' => $p['device_brand_id']])->id]],
    'modelo desactivado' => ['device_model_id', fn ($p) => ['device_model_id' => DeviceModel::factory()->inactive()->create(['device_brand_id' => $p['device_brand_id'], 'device_type_id' => $p['device_type_id']])->id]],
]);

test('el modelo es opcional', function () {
    $this->actingAs($this->admin)->post(route('clients.devices.store', $this->client), devicePayload(['device_model_id' => null]))
        ->assertSessionHasNoErrors();

    expect(Device::query()->firstOrFail()->device_model_id)->toBeNull();
});

test('limita variante y notas y rechaza caracteres de control', function (string $field, string $value) {
    $this->actingAs($this->admin)->post(route('clients.devices.store', $this->client), devicePayload([$field => $value]))
        ->assertSessionHasErrors($field);
})->with([
    'variante larga' => ['variant', str_repeat('a', 151)],
    'notas largas' => ['notes', str_repeat('a', 2001)],
    'variante con control' => ['variant', "128\x00GB"],
    'serie con control' => ['serial_number', "AB\x07CD"],
    'serie larga' => ['serial_number', str_repeat('A', 61)],
]);

test('un tipo sin IMEI acepta la serie libre y también sin serie', function () {
    $this->actingAs($this->admin)->post(route('clients.devices.store', $this->client), devicePayload(['serial_number' => null]))
        ->assertSessionHasNoErrors();

    expect(Device::query()->firstOrFail())->serial_number->toBeNull()->serial_normalized->toBeNull();
});

test('edita el equipo y deja el cambio en el log', function () {
    $device = Device::factory()->withModel()->forClient($this->client)->create();
    $payload = devicePayload(['variant' => 'Nueva variante', 'serial_number' => 'ZZ-99']);

    $this->actingAs($this->admin)->get(route('devices.edit', $device))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('devices/Edit')
            ->where('device.id', $device->id)
            ->where('device.client.id', $this->client->id)
            ->where('device.imei_unavailable', false)
            ->has('options.types')
            ->has('options.models', 1));

    $this->put(route('devices.update', $device), $payload)
        ->assertRedirect(route('devices.show', $device))
        ->assertSessionHas('success');

    $device->refresh();
    expect($device->variant)->toBe('Nueva variante')
        ->and($device->serial_normalized)->toBe('ZZ99')
        ->and($device->client_id)->toBe($this->client->id)
        ->and($device->updated_by)->toBe($this->admin->id);

    $log = Activity::query()->where('subject_type', 'device')->where('subject_id', $device->id)->where('event', 'updated')->firstOrFail();
    expect($log->log_name)->toBe('workshop')->and($log->properties['attributes'])->not->toHaveKey('serial_normalized');
});

test('al editar no se cambia el cliente aunque venga en el cuerpo', function () {
    $device = Device::factory()->withModel()->forClient($this->client)->create();
    $other = Client::factory()->create();

    $this->actingAs($this->admin)->put(route('devices.update', $device), [...devicePayload(), 'client_id' => $other->id]);

    expect($device->fresh()->client_id)->toBe($this->client->id);
});

test('editar un equipo cuya marca fue desactivada no obliga a cambiarla', function () {
    $device = Device::factory()->withModel()->forClient($this->client)->create();
    DeviceBrand::query()->whereKey($device->device_brand_id)->update(['is_active' => false]);
    DeviceModel::query()->whereKey($device->device_model_id)->update(['is_active' => false]);

    $this->actingAs($this->admin)->put(route('devices.update', $device), [
        'device_type_id' => $device->device_type_id,
        'device_brand_id' => $device->device_brand_id,
        'device_model_id' => $device->device_model_id,
        'variant' => 'Solo cambia la variante',
        'serial_number' => $device->serial_number,
    ])->assertSessionHasNoErrors();

    expect($device->fresh()->variant)->toBe('Solo cambia la variante');
});

test('la ficha del equipo con clients.view trae el link al cliente', function () {
    $device = Device::factory()->withModel()->forClient($this->client)->create();

    $this->actingAs($this->admin)->get(route('devices.show', $device))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('devices/Show')
            ->where('device.id', $device->id)
            ->where('device.serial_number', $device->serial_number)
            ->where('client.url', route('clients.show', $this->client))
            ->where('client.name', $this->client->name)
            ->where('work_orders.status', 'ready')
            ->where('work_orders.items', [])
            ->where('work_orders.total', 0)
            ->where('work_orders.create_url', route('work-orders.create', ['client' => $this->client->id, 'device' => $device->id]))
            ->where('can.update', true));
});

test('el Técnico ve el equipo con el nombre y el celular del cliente, sin link ni más datos', function () {
    $client = Client::factory()->create(['name' => 'Ana Gómez', 'mobile_phone' => '11 2345-6789', 'email' => 'ana@example.com', 'address' => 'Calle 1']);
    $device = Device::factory()->withModel()->forClient($client)->create();
    $technician = userWithPermissions([PermissionName::WorkOrdersView, PermissionName::WorkOrdersUpdate]);

    $this->actingAs($technician)->get(route('devices.show', $device))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('client', ['id' => null, 'name' => 'Ana Gómez', 'mobile_phone' => '11 2345-6789', 'deleted' => false, 'url' => null])
            ->where('can.update', true));

    $this->get(route('clients.show', $client))->assertForbidden();
});

test('la ficha de un equipo de un cliente dado de baja sigue mostrando su nombre', function () {
    $device = Device::factory()->withModel()->forClient($this->client)->create();
    $this->client->delete();

    $this->actingAs($this->admin)->get(route('devices.show', $device))
        ->assertInertia(fn (Assert $page) => $page->where('client.name', $this->client->name)->where('client.deleted', true)->where('client.url', null));
});

test('la pestaña Equipos de la ficha del cliente trae sus equipos reales', function () {
    $mine = Device::factory()->withModel()->forClient($this->client)->create(['variant' => '128 GB']);
    Device::factory()->withModel()->create();

    $this->actingAs($this->admin)->get(route('clients.show', $this->client))
        ->assertInertia(fn (Assert $page) => $page
            ->where('tabs.equipment.status', 'ready')
            ->has('tabs.equipment.items', 1)
            ->where('tabs.equipment.items.0.id', $mine->id)
            ->where('tabs.equipment.items.0.name', $mine->name)
            ->where('tabs.equipment.items.0.variant', '128 GB')
            ->where('tabs.equipment.items.0.url', route('devices.show', $mine))
            ->where('tabs.equipment.create_url', route('clients.devices.create', $this->client))
            ->where('can.create_device', true));
});

test('la pestaña Equipos sin work_orders.view no trae link a la ficha, y sin work_orders.create no trae el de alta', function () {
    Device::factory()->withModel()->forClient($this->client)->create();

    $this->actingAs(userWithPermissions([PermissionName::ClientsView]))->get(route('clients.show', $this->client))
        ->assertInertia(fn (Assert $page) => $page
            ->where('tabs.equipment.items.0.url', null)
            ->where('tabs.equipment.create_url', null)
            ->where('can.create_device', false));
});

test('los equipos dados de baja no aparecen en la pestaña', function () {
    Device::factory()->withModel()->forClient($this->client)->create()->delete();

    $this->actingAs($this->admin)->get(route('clients.show', $this->client))
        ->assertInertia(fn (Assert $page) => $page->has('tabs.equipment.items', 0));
});

test('un teléfono guarda el IMEI y la ficha lo rotula como IMEI', function () {
    $this->actingAs($this->admin)->post(route('clients.devices.store', $this->client), phonePayload())->assertSessionHasNoErrors();

    $this->get(route('devices.show', Device::query()->firstOrFail()))
        ->assertInertia(fn (Assert $page) => $page->where('device.serial_label', 'IMEI')->where('device.requires_imei', true));
});

test('imei factory válido pasa la regla', function () {
    expect(Imei::isValid(DeviceFactory::imei()))->toBeTrue();
});
