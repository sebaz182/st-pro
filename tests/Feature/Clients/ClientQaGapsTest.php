<?php

use App\Enums\DefaultRole;
use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DefaultRolesSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\PermissionRegistrar;

require_once __DIR__.'/Support.php';

const QA_MIGRATION = 'migrations/2026_12_19_100001_grant_clients_permissions_to_default_roles.php';

function receptionUser(): User
{
    app(DefaultRolesSeeder::class)->run();
    $user = User::factory()->create();
    $user->assignRole(Role::findByKey(DefaultRole::Reception));

    return $user;
}

beforeEach(function () {
    seedPermissions();
});

test('la baja de un cliente queda en el log de clientes', function () {
    $admin = User::factory()->admin()->create();
    $client = Client::factory()->create();

    $this->actingAs($admin)->delete(route('clients.destroy', $client));

    expect(Activity::query()->where('log_name', 'clients')->where('subject_id', $client->id)->where('event', 'deleted')->exists())->toBeTrue();
});

test('el log y el historial no guardan campos derivados al cambiar nombre y celular', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);
    $client = Client::factory()->create(['name' => 'Antes', 'mobile_phone' => '11 2345-6789']);
    $client->update(['name' => 'Después', 'mobile_phone' => '11 5555-0000']);

    $log = Activity::query()->where('subject_id', $client->id)->where('event', 'updated')->firstOrFail();
    expect(array_keys($log->properties['attributes']))->not->toContain('name_normalized', 'mobile_e164');

    $this->get(route('clients.history', $client))->assertInertia(fn (Assert $page) => $page
        ->where('activities.data.0.changes', fn ($changes) => collect($changes)->pluck('field')->sort()->values()->all() === ['mobile_phone', 'name']));
});

test('Recepción por defecto ve, crea y edita clientes pero recibe 403 al borrar y en el historial', function () {
    $user = receptionUser();
    $client = Client::factory()->create();

    $this->actingAs($user)->get(route('clients.index'))->assertOk();
    $this->get(route('clients.show', $client))->assertOk();
    $this->get(route('clients.create'))->assertOk();
    $this->get(route('clients.edit', $client))->assertOk();
    $this->delete(route('clients.destroy', $client))->assertForbidden();
    $this->get(route('clients.history', $client))->assertForbidden();
    expect($client->fresh()->trashed())->toBeFalse();
});

test('el Técnico por defecto no tiene acceso a clientes', function () {
    app(DefaultRolesSeeder::class)->run();
    $tech = User::factory()->create();
    $tech->assignRole(Role::findByKey(DefaultRole::Technician));
    $client = Client::factory()->create();

    $this->actingAs($tech)->get(route('clients.index'))->assertForbidden();
    $this->get(route('clients.show', $client))->assertForbidden();
    $this->post(route('clients.quick-store'), ['name' => 'X', 'email' => 'x@example.com'])->assertForbidden();
});

test('los invitados van al login en cada ruta de clientes', function () {
    $client = Client::factory()->create();

    $this->get(route('clients.index'))->assertRedirect(route('login'));
    $this->get(route('clients.show', $client))->assertRedirect(route('login'));
    $this->get(route('clients.history', $client))->assertRedirect(route('login'));
    $this->delete(route('clients.destroy', $client))->assertRedirect(route('login'));
    $this->postJson(route('clients.quick-store'), ['name' => 'X', 'email' => 'x@example.com'])->assertUnauthorized();
});

test('la migración de permisos es idempotente y busca los roles por key', function () {
    app(DefaultRolesSeeder::class)->run();
    $migration = require database_path(QA_MIGRATION);

    $migration->up();
    $migration->up();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    expect(DB::table('permissions')->where('name', 'like', 'clients.%')->count())->toBe(5);
    $reception = Role::findByKey(DefaultRole::Reception);
    $rows = DB::table('role_has_permissions')->join('permissions', 'permissions.id', '=', 'permission_id')->where('role_id', $reception->id)->where('permissions.name', 'like', 'clients.%')->count();
    expect($rows)->toBe(3);

    // A renamed default role is still found by its key.
    $reception->update(['name' => 'Mostrador']);
    DB::table('role_has_permissions')->where('role_id', $reception->id)->delete();
    $migration->up();
    expect(DB::table('role_has_permissions')->where('role_id', $reception->id)->count())->toBe(3);
});

test('si Recepción no tenía el permiso al correr la migración, se le agrega una sola vez', function () {
    app(DefaultRolesSeeder::class)->run();
    $reception = Role::findByKey(DefaultRole::Reception);
    $migration = require database_path(QA_MIGRATION);
    $migration->up();

    // Later the administrator removes it: running the migration again is not part of normal flow,
    // but the seeders never give it back.
    $reception->revokePermissionTo('clients.update');
    app(DefaultRolesSeeder::class)->run();

    expect($reception->fresh()->hasPermissionTo('clients.update'))->toBeFalse();
});

test('la ficha y el listado no mandan el modelo entero ni campos derivados', function () {
    $admin = User::factory()->admin()->create();
    $client = Client::factory()->create();

    $this->actingAs($admin)->get(route('clients.index'))->assertInertia(fn (Assert $page) => $page
        ->where('clients.data.0', fn ($row) => array_keys(collect($row)->all()) === ['id', 'name', 'type', 'type_label', 'mobile_phone', 'email', 'document', 'city', 'created_at']));

    $this->get(route('clients.show', $client))->assertInertia(fn (Assert $page) => $page
        ->missing('client.name_normalized')->missing('client.mobile_e164')
        ->missing('client.deleted_at'));
});
