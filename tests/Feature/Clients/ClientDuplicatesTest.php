<?php

use App\Enums\PermissionName;
use App\Models\Client;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support.php';

beforeEach(function () {
    seedPermissions();
    $this->admin = User::factory()->admin()->create();
    $this->existing = Client::factory()->create([
        'name' => 'Ya Existe', 'mobile_phone' => '11 2345-6789', 'document_type' => 'dni', 'document_number' => '30123456', 'email' => 'ya@example.com',
    ]);
});

test('avisa de posibles duplicados por celular, documento o mail y no guarda', function (array $override) {
    $this->actingAs($this->admin)->from(route('clients.create'))
        ->post(route('clients.store'), clientPayload(['mobile_phone' => '11 5000-0001', 'document_number' => '99888777', 'email' => 'otro@example.com', ...$override]))
        ->assertRedirect(route('clients.create'))
        ->assertSessionHasErrors('duplicates')
        ->assertSessionHas('duplicates', fn (array $list) => count($list) === 1
            && $list[0]['id'] === $this->existing->id
            && $list[0]['name'] === 'Ya Existe'
            && $list[0]['url'] === route('clients.show', $this->existing)
            && array_keys($list[0]) === ['id', 'name', 'mobile_phone', 'document', 'email', 'url']);

    expect(Client::query()->count())->toBe(1);
})->with([
    'celular en otro formato' => [['mobile_phone' => '+54 9 11 2345 6789']],
    'documento con puntos' => [['document_number' => '30.123.456']],
    'mail con mayúsculas' => [['email' => 'YA@example.com']],
]);

test('con confirm_duplicate se carga igual', function () {
    $this->actingAs($this->admin)->post(route('clients.store'), clientPayload(['confirm_duplicate' => 1]))
        ->assertSessionHasNoErrors();

    expect(Client::query()->count())->toBe(2);
});

test('la pantalla de alta recibe la lista de duplicados', function () {
    $this->actingAs($this->admin)->post(route('clients.store'), clientPayload());

    $this->actingAs($this->admin)->get(route('clients.create'))
        ->assertInertia(fn (Assert $page) => $page->has('duplicates', 1)->where('duplicates.0.name', 'Ya Existe'));
});

test('la edición no se marca a sí misma pero sí a otro cliente', function () {
    $this->actingAs($this->admin)->put(route('clients.update', $this->existing), clientPayload(['name' => 'Ya Existe Editado']))
        ->assertSessionHasNoErrors();

    $other = Client::factory()->create(['mobile_phone' => '11 5000-0002', 'email' => 'otro@example.com', 'document_number' => '11222333']);

    $this->actingAs($this->admin)->put(route('clients.update', $other), clientPayload(['mobile_phone' => '11 5000-0002', 'email' => 'otro@example.com', 'document_number' => '30123456']))
        ->assertSessionHasErrors('duplicates');
    $this->actingAs($this->admin)->put(route('clients.update', $other), clientPayload(['mobile_phone' => '11 5000-0002', 'email' => 'otro@example.com', 'document_number' => '30123456', 'confirm_duplicate' => 1]))
        ->assertSessionHasNoErrors();
});

test('los clientes dados de baja no cuentan como duplicado', function () {
    $this->existing->delete();

    $this->actingAs($this->admin)->post(route('clients.store'), clientPayload())->assertSessionHasNoErrors();
});

test('quien no puede ver clientes recibe el aviso sin los datos del otro cliente', function () {
    $creator = userWithPermissions([PermissionName::ClientsCreate]);

    $this->actingAs($creator)->post(route('clients.store'), clientPayload())
        ->assertSessionHasErrors('duplicates')
        ->assertSessionHas('duplicates', []);
});
