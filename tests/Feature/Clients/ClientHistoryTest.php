<?php

use App\Enums\PermissionName;
use App\Models\Client;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    seedPermissions();
    $this->admin = User::factory()->admin()->create(['name' => 'Admin']);
});

test('el historial muestra los cambios del cliente, paginado', function () {
    $this->actingAs($this->admin);
    $client = Client::factory()->create(['name' => 'Antes']);
    $client->update(['name' => 'Después']);
    $other = Client::factory()->create();
    $other->update(['name' => 'Otro']);

    $this->get(route('clients.history', $client))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('clients/History')
            ->where('client', ['id' => $client->id, 'name' => 'Después'])
            ->has('activities.data', 2)
            ->where('activities.data.0.event', 'updated')
            ->where('activities.data.0.causer', 'Admin')
            ->where('activities.data.0.changes', [['field' => 'name', 'label' => 'Nombre', 'old' => 'Antes', 'new' => 'Después']])
            ->where('activities.data.1.event', 'created')
            ->where('activities.per_page', 20));
});

test('sin clients.history no se ve el historial', function () {
    $client = Client::factory()->create();

    $this->actingAs(userWithPermissions([PermissionName::ClientsView, PermissionName::ClientsUpdate]))
        ->get(route('clients.history', $client))
        ->assertForbidden();
});
