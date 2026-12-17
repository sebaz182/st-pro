<?php

use App\Enums\PermissionName;
use App\Models\Client;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/Support.php';

beforeEach(function () {
    seedPermissions();
    $this->admin = User::factory()->admin()->create();
});

test('crea un cliente con los datos normalizados y la auditoría', function () {
    $response = $this->actingAs($this->admin)->post(route('clients.store'), clientPayload(['name' => '  Juan Pérez ']));

    $client = Client::query()->firstOrFail();
    $response->assertRedirect(route('clients.show', $client))->assertSessionHas('success');

    $this->assertDatabaseHas('clients', [
        'id' => $client->id,
        'name' => 'Juan Pérez',
        'name_normalized' => 'juan perez',
        'mobile_e164' => '+5491123456789',
        'document_number' => '30123456',
        'tax_condition' => 'final_consumer',
        'created_by' => $this->admin->id,
        'updated_by' => $this->admin->id,
    ]);
    expect(Activity::query()->where('log_name', 'clients')->where('event', 'created')->count())->toBe(1);
});

test('acepta solo el mail o solo el celular y normaliza el CUIT con guiones', function () {
    $this->actingAs($this->admin)->post(route('clients.store'), ['name' => 'Solo Mail', 'email' => 'SOLO@Example.com'])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('clients.store'), clientPayload([
        'name' => 'Estudio SRL', 'type' => 'business', 'document_type' => 'cuit', 'document_number' => '30-71234567-1',
        'email' => null, 'mobile_phone' => '+54 9 11 5555-1234',
    ]))->assertSessionHasNoErrors();

    $this->assertDatabaseHas('clients', ['name' => 'Solo Mail', 'email' => 'solo@example.com', 'mobile_e164' => null]);
    $this->assertDatabaseHas('clients', ['name' => 'Estudio SRL', 'mobile_e164' => '+5491155551234', 'document_number' => '30712345671']);
});

test('muestra la pantalla de alta con las opciones', function () {
    $this->actingAs($this->admin)->get(route('clients.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('clients/Create')
            ->has('options.types', 2)
            ->has('options.document_types', 5)
            ->has('options.tax_conditions', 5)
            ->where('defaults.tax_condition', 'final_consumer')
            ->where('duplicates', []));
});

test('la ficha manda los datos, los links de contacto y las pestañas pendientes', function () {
    $client = Client::factory()->create(['mobile_phone' => '11 2345-6789', 'name' => 'Ana']);

    $this->actingAs($this->admin)->get(route('clients.show', $client))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('clients/Show')
            ->where('client.id', $client->id)
            ->where('client.name', 'Ana')
            ->where('whatsapp_url', 'https://wa.me/5491123456789')
            ->where('tel_url', 'tel:+5491123456789')
            ->where('tabs.equipment.status', 'ready')
            ->where('tabs.work_orders.items', [])
            ->where('history_url', route('clients.history', $client))
            ->where('can', ['update' => true, 'delete' => true, 'history' => true, 'create_device' => true])
            ->missing('client.name_normalized')
            ->missing('client.mobile_e164')
            ->etc());
});

test('la pestaña Turnos solo aparece con la Agenda prendida', function () {
    $client = Client::factory()->create();

    $this->actingAs($this->admin)->put(route('modules.update', 'agenda'), ['enabled' => false])->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->get(route('clients.show', $client))
        ->assertInertia(fn (Assert $page) => $page->where('tabs.appointments', null)->etc());

    $this->actingAs($this->admin)->put(route('modules.update', 'agenda'), ['enabled' => true])->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->get(route('clients.show', $client))
        ->assertInertia(fn (Assert $page) => $page->where('tabs.appointments.status', 'pending')->etc());
});

test('sin celular no hay link de WhatsApp y el teléfono fijo sirve para llamar', function () {
    $client = Client::factory()->withoutMobile()->create(['phone' => '011 4444-5555']);

    $this->actingAs($this->admin)->get(route('clients.show', $client))
        ->assertInertia(fn (Assert $page) => $page->where('whatsapp_url', null)->where('tel_url', 'tel:01144445555')->etc());
});

test('sin permisos de historial ni de edición la ficha no ofrece esos links', function () {
    $client = Client::factory()->create();
    $user = userWithPermissions([PermissionName::ClientsView]);

    $this->actingAs($user)->get(route('clients.show', $client))
        ->assertInertia(fn (Assert $page) => $page
            ->where('history_url', null)
            ->where('can', ['update' => false, 'delete' => false, 'history' => false, 'create_device' => false])
            ->etc());
});

test('edita un cliente y registra el cambio', function () {
    $client = Client::factory()->create(['name' => 'Viejo Nombre']);
    $editor = userWithPermissions([PermissionName::ClientsUpdate]);

    $this->actingAs($this->admin)->get(route('clients.edit', $client))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('clients/Edit')->where('client.name', 'Viejo Nombre')->etc());

    $this->actingAs($editor)->put(route('clients.update', $client), clientPayload(['name' => 'Nuevo Nombre', 'email' => 'nuevo@example.com']))
        ->assertRedirect(route('clients.show', $client))
        ->assertSessionHas('success');

    $this->assertDatabaseHas('clients', ['id' => $client->id, 'name' => 'Nuevo Nombre', 'name_normalized' => 'nuevo nombre', 'updated_by' => $editor->id]);
    $log = Activity::query()->where('log_name', 'clients')->where('event', 'updated')->latest('id')->firstOrFail();
    expect($log->properties['old']['name'])->toBe('Viejo Nombre')->and($log->properties['attributes']['name'])->toBe('Nuevo Nombre');
});

test('da de baja un cliente con soft delete', function () {
    $client = Client::factory()->create();

    $this->actingAs($this->admin)->delete(route('clients.destroy', $client))
        ->assertRedirect(route('clients.index'))
        ->assertSessionHas('success', __('clients.flash.deleted'));

    $this->assertSoftDeleted('clients', ['id' => $client->id]);
    $this->actingAs($this->admin)->get(route('clients.show', $client))->assertNotFound();
});

test('openWorkOrdersCount es 0 hasta que existan las OT (Paso 4)', function () {
    expect(Client::factory()->create()->openWorkOrdersCount())->toBe(0);
});
