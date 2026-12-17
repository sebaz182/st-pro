<?php

use App\Enums\PermissionName;
use App\Models\Client;
use App\Models\User;

require_once __DIR__.'/Support.php';

beforeEach(function () {
    seedPermissions();
    $this->admin = User::factory()->admin()->create();
});

test('el alta rápida crea el cliente y responde JSON', function () {
    $this->actingAs($this->admin)->postJson(route('clients.quick-store'), ['name' => 'Rápido', 'mobile_phone' => '11 2345-6789'])
        ->assertCreated()
        ->assertJsonPath('client.name', 'Rápido')
        ->assertJsonPath('client.mobile_phone', '11 2345-6789')
        ->assertJsonStructure(['client' => ['id', 'name', 'mobile_phone', 'email', 'document']]);

    $this->assertDatabaseHas('clients', ['name' => 'Rápido', 'mobile_e164' => '+5491123456789', 'created_by' => $this->admin->id]);
});

test('el alta rápida valida con las mismas reglas y responde 422 JSON aunque no pida JSON', function () {
    $this->actingAs($this->admin)->post(route('clients.quick-store'), ['name' => 'Sin contacto'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['mobile_phone', 'email']);

    expect(Client::query()->count())->toBe(0);
});

test('el alta rápida avisa de duplicados con la lista y deja cargar igual', function () {
    $existing = Client::factory()->create(['mobile_phone' => '11 2345-6789']);

    $this->actingAs($this->admin)->postJson(route('clients.quick-store'), ['name' => 'Otro', 'mobile_phone' => '1123456789'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('duplicates')
        ->assertJsonPath('duplicates.0.id', $existing->id)
        ->assertJsonPath('duplicates.0.url', route('clients.show', $existing));

    $this->actingAs($this->admin)->postJson(route('clients.quick-store'), ['name' => 'Otro', 'mobile_phone' => '1123456789', 'confirm_duplicate' => 1])
        ->assertCreated();

    expect(Client::query()->count())->toBe(2);
});

test('con solo clients.create se puede usar el alta rápida', function () {
    $this->actingAs(userWithPermissions([PermissionName::ClientsCreate]))
        ->postJson(route('clients.quick-store'), ['name' => 'Recepción', 'email' => 'r@example.com'])
        ->assertCreated();
});
