<?php

use App\Enums\DefaultRole;
use App\Enums\PermissionName;
use App\Enums\TaxCondition;
use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DefaultRolesSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;

require_once __DIR__.'/Support.php';

const CLIENT_PERMISSIONS = ['clients.view', 'clients.create', 'clients.update', 'clients.delete', 'clients.history'];

beforeEach(function () {
    seedPermissions();
});

test('en una instalación nueva Recepción recibe ver, crear y editar clientes, y no borrar ni el historial', function () {
    app(DefaultRolesSeeder::class)->run();

    $reception = Role::findByKey(DefaultRole::Reception);

    expect($reception->hasPermissionTo('clients.view'))->toBeTrue()
        ->and($reception->hasPermissionTo('clients.create'))->toBeTrue()
        ->and($reception->hasPermissionTo('clients.update'))->toBeTrue()
        ->and($reception->hasPermissionTo('clients.delete'))->toBeFalse()
        ->and($reception->hasPermissionTo('clients.history'))->toBeFalse()
        ->and(Role::findByKey(DefaultRole::Technician)->hasPermissionTo('clients.view'))->toBeFalse()
        ->and(adminRole()->hasAllPermissions(CLIENT_PERMISSIONS))->toBeTrue();
});

test('la migración agrega los permisos nuevos a un rol por defecto que ya existe', function () {
    app(DefaultRolesSeeder::class)->run();
    $reception = Role::findByKey(DefaultRole::Reception);
    $ids = DB::table('permissions')->whereIn('name', CLIENT_PERMISSIONS)->pluck('id');
    DB::table('role_has_permissions')->where('role_id', $reception->id)->whereIn('permission_id', $ids)->delete();
    // The administrator customized the role: it also lost an unrelated permission.
    expect($reception->fresh()->permissions()->count())->toBe(0);

    (require database_path('migrations/2026_12_19_100001_grant_clients_permissions_to_default_roles.php'))->up();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $names = $reception->fresh()->permissions()->pluck('name')->sort()->values()->all();
    expect($names)->toBe(['clients.create', 'clients.update', 'clients.view']);
});

test('el seeder de roles no devuelve lo que el administrador quitó de un rol existente', function () {
    app(DefaultRolesSeeder::class)->run();
    $reception = Role::findByKey(DefaultRole::Reception);
    $reception->revokePermissionTo('clients.update');

    app(DefaultRolesSeeder::class)->run();

    expect($reception->fresh()->hasPermissionTo('clients.update'))->toBeFalse();
});

test('cada permiso de clientes declara sus roles', function () {
    expect(PermissionName::ClientsView->defaultRoles())->toBe([DefaultRole::Admin, DefaultRole::Reception])
        ->and(PermissionName::ClientsDelete->defaultRoles())->toBe([DefaultRole::Admin])
        ->and(PermissionName::ClientsHistory->defaultRoles())->toBe([DefaultRole::Admin])
        ->and(PermissionName::ClientsView->module())->toBeNull();
});

test('la condición de IVA del cliente es consumidor final por defecto', function () {
    $client = Client::factory()->create();

    expect($client->fresh()->tax_condition)->toBe(TaxCondition::FinalConsumer)
        ->and(TaxCondition::FinalConsumer->label())->toBe('Consumidor final');
});

test('consumidor final no se ofrece ni se acepta en la pantalla del negocio', function () {
    expect(TaxCondition::forBusiness())->not->toContain(TaxCondition::FinalConsumer)
        ->and(TaxCondition::forBusiness())->toHaveCount(4)
        ->and(collect(TaxCondition::businessOptions())->pluck('value'))->not->toContain('final_consumer')
        ->and(collect(TaxCondition::options())->pluck('value'))->toContain('final_consumer');

    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get(route('business.edit'))
        ->assertInertia(fn (Assert $page) => $page->has('options.tax_conditions', 4));

    $this->actingAs($admin)->put(route('business.update'), [
        'name' => 'Taller', 'timezone' => 'America/Argentina/Buenos_Aires', 'currency_code' => 'ARS', 'currency_symbol' => '$',
        'tax_condition' => 'final_consumer',
    ])->assertSessionHasErrors('tax_condition');
});
