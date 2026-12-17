<?php

use App\Enums\PermissionName;
use App\Models\Client;
use App\Models\Device;
use App\Models\User;
use Database\Factories\DeviceFactory;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support.php';

beforeEach(function () {
    seedPermissions();
    clearCatalog();
    enablePagesWithoutVue();
    $this->admin = User::factory()->admin()->create();
    $this->client = Client::factory()->create(['name' => 'Cliente Uno']);
});

// IMEI

test('un IMEI válido se guarda, también escrito con espacios o guiones', function () {
    $imei = DeviceFactory::imei();
    $spaced = substr($imei, 0, 2).' '.substr($imei, 2, 6).'-'.substr($imei, 8);

    $this->actingAs($this->admin)->post(route('clients.devices.store', $this->client), phonePayload(['serial_number' => $spaced]))
        ->assertSessionHasNoErrors();

    expect(Device::query()->firstOrFail()->serial_number)->toBe($imei);
});

test('un IMEI inválido se rechaza con el mensaje del IMEI', function (string $imei) {
    $this->actingAs($this->admin)->post(route('clients.devices.store', $this->client), phonePayload(['serial_number' => $imei]))
        ->assertSessionHasErrors(['serial_number' => __('devices.validation.imei_invalid')]);

    expect(Device::query()->count())->toBe(0);
})->with([
    'dígito verificador malo' => [fn () => (function () {
        $imei = DeviceFactory::imei();

        return substr($imei, 0, 14).((((int) $imei[14]) + 1) % 10);
    })()],
    'muy corto' => ['35123456789'],
    'muy largo' => ['3512345678901234'],
    'con letras' => ['35123456789012A'],
]);

test('el IMEI es obligatorio en un tipo que lo pide', function () {
    $this->actingAs($this->admin)->post(route('clients.devices.store', $this->client), phonePayload(['serial_number' => null]))
        ->assertSessionHasErrors(['serial_number' => __('devices.validation.imei_required')]);
});

test('con imei_unavailable se guarda sin número, aunque venga uno', function (?string $serial) {
    $this->actingAs($this->admin)->post(route('clients.devices.store', $this->client), phonePayload(['serial_number' => $serial, 'imei_unavailable' => 1]))
        ->assertSessionHasNoErrors();

    $device = Device::query()->firstOrFail();
    expect($device->serial_number)->toBeNull()->and($device->serial_normalized)->toBeNull();
})->with([null, '123']);

test('el equipo sin IMEI se edita con imei_unavailable y la edición lo marca', function () {
    $this->actingAs($this->admin)->post(route('clients.devices.store', $this->client), phonePayload(['serial_number' => null, 'imei_unavailable' => 1]));
    $device = Device::query()->firstOrFail();

    $this->get(route('devices.edit', $device))->assertInertia(fn (Assert $page) => $page->where('device.imei_unavailable', true));

    $this->put(route('devices.update', $device), [
        'device_type_id' => $device->device_type_id, 'device_brand_id' => $device->device_brand_id, 'serial_number' => null,
    ])->assertSessionHasErrors('serial_number');
});

test('imei_unavailable no cambia nada en un tipo sin IMEI', function () {
    $this->actingAs($this->admin)->post(route('clients.devices.store', $this->client), devicePayload(['serial_number' => 'SER-1', 'imei_unavailable' => 1]))
        ->assertSessionHasNoErrors();

    expect(Device::query()->firstOrFail()->serial_number)->toBe('SER-1');
});

test('el nombre del campo en el mensaje es IMEI en los teléfonos y número de serie en el resto', function () {
    $this->actingAs($this->admin)->post(route('clients.devices.store', $this->client), phonePayload(['serial_number' => '']))
        ->assertSessionHasErrors(['serial_number' => 'Cargá el IMEI o marcá que no se pudo obtener.']);

    $this->post(route('clients.devices.store', $this->client), devicePayload(['serial_number' => str_repeat('A', 61)]))
        ->assertSessionHasErrors(['serial_number' => 'El campo número de serie no puede tener más de 60 caracteres.']);
});

// Known serial

test('avisa sin bloquear si la serie ya está en otro equipo, con la lista mínima', function () {
    $other = Client::factory()->create(['name' => 'Otro Cliente']);
    $known = Device::factory()->withModel()->forClient($other)->create(['serial_number' => 'AB-12 34']);

    $this->actingAs($this->admin)->from(route('clients.devices.create', $this->client))
        ->post(route('clients.devices.store', $this->client), devicePayload(['serial_number' => 'ab1234']))
        ->assertRedirect(route('clients.devices.create', $this->client))
        ->assertSessionHasErrors('duplicates')
        ->assertSessionHas('duplicates', fn (array $list) => count($list) === 1
            && $list[0]['id'] === $known->id
            && $list[0]['name'] === $known->name
            && $list[0]['client'] === 'Otro Cliente'
            && $list[0]['same_client'] === false
            && $list[0]['url'] === route('devices.show', $known)
            && array_keys($list[0]) === ['id', 'name', 'type', 'serial_number', 'same_client', 'client', 'url']);

    expect(Device::query()->count())->toBe(1);

    // The create screen sends the list from the flash as a prop.
    $this->get(route('clients.devices.create', $this->client))->assertInertia(fn (Assert $page) => $page->has('duplicates', 1));
});

test('con confirm_duplicate se carga igual', function () {
    Device::factory()->withModel()->create(['serial_number' => 'AB-12 34']);

    $this->actingAs($this->admin)->post(route('clients.devices.store', $this->client), devicePayload(['serial_number' => 'AB1234', 'confirm_duplicate' => 1]))
        ->assertSessionHasNoErrors();

    expect(Device::query()->count())->toBe(2);
});

test('avisa también si la serie es de un equipo del mismo cliente', function () {
    Device::factory()->withModel()->forClient($this->client)->create(['serial_number' => 'SAME-1']);

    $this->actingAs($this->admin)->post(route('clients.devices.store', $this->client), devicePayload(['serial_number' => 'same1']))
        ->assertSessionHas('duplicates', fn (array $list) => $list[0]['same_client'] === true && $list[0]['client'] === 'Cliente Uno');
});

test('sin clients.view el aviso dice "otro cliente" y no revela el nombre', function () {
    $other = Client::factory()->create(['name' => 'Secreto SA']);
    Device::factory()->withModel()->forClient($other)->create(['serial_number' => 'XYZ-1']);
    Device::factory()->withModel()->forClient($this->client)->create(['serial_number' => 'XYZ-1']);
    $user = userWithPermissions([PermissionName::WorkOrdersCreate]);

    $this->actingAs($user)->postJson(route('clients.devices.store', $this->client), devicePayload(['serial_number' => 'XYZ1']))
        ->assertUnprocessable()
        ->assertJsonPath('duplicates.0.client', 'otro cliente')
        ->assertJsonPath('duplicates.0.url', null)
        ->assertJsonPath('duplicates.1.client', 'este cliente');

    expect(json_encode(request()->session()->all()))->not->toContain('Secreto SA');
});

test('el aviso responde JSON 422 con la lista para el ingreso', function () {
    $known = Device::factory()->withModel()->create(['serial_number' => 'J-1']);

    $this->actingAs($this->admin)->postJson(route('clients.devices.store', $this->client), devicePayload(['serial_number' => 'j1']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('duplicates')
        ->assertJsonPath('duplicates.0.id', $known->id);
});

test('al editar no avisa del propio equipo y sí de otro con la misma serie', function () {
    $device = Device::factory()->withModel()->forClient($this->client)->create(['serial_number' => 'ED-1']);
    $payload = fn (string $serial) => devicePayload(['serial_number' => $serial]);

    $this->actingAs($this->admin)->put(route('devices.update', $device), $payload('ED-1'))->assertSessionHasNoErrors();

    $other = Device::factory()->withModel()->create(['serial_number' => 'ED-2']);
    $this->put(route('devices.update', $device), $payload('ed 2'))
        ->assertSessionHasErrors('duplicates')
        ->assertSessionHas('duplicates', fn (array $list) => $list[0]['id'] === $other->id);

    $this->put(route('devices.update', $device), [...$payload('ed 2'), 'confirm_duplicate' => 1])->assertSessionHasNoErrors();
    expect($device->fresh()->serial_number)->toBe('ed 2');
});

test('un equipo dado de baja no cuenta para el aviso', function () {
    Device::factory()->withModel()->create(['serial_number' => 'GONE-1'])->delete();

    $this->actingAs($this->admin)->post(route('clients.devices.store', $this->client), devicePayload(['serial_number' => 'GONE-1']))
        ->assertSessionHasNoErrors();
});

test('un error de validación común no calcula el aviso', function () {
    Device::factory()->withModel()->create(['serial_number' => 'ERR-1']);

    $this->actingAs($this->admin)->post(route('clients.devices.store', $this->client), devicePayload(['serial_number' => 'ERR-1', 'variant' => str_repeat('a', 200)]))
        ->assertSessionHasErrors('variant')
        ->assertSessionDoesntHaveErrors('duplicates');
});
