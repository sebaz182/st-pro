<?php

/*
 * Default roles (docs/proyecto.md section 2.1): Administrador, Recepción and
 * Técnico, found by their stable key (roles.key). Every permission declares
 * its default roles (PermissionName::defaultRoles()); the administrator
 * always receives every permission.
 */

use App\Enums\DefaultRole;
use App\Enums\PermissionName;
use App\Models\Role;
use Database\Seeders\DefaultRolesSeeder;
use Database\Seeders\PermissionSeeder;

test('todo permiso declara sus roles por defecto e incluye al Administrador', function (PermissionName $permission) {
    $roles = $permission->defaultRoles();

    expect($roles)->not->toBeEmpty()
        ->and($roles)->each->toBeInstanceOf(DefaultRole::class)
        ->and($roles)->toContain(DefaultRole::Admin)
        ->and(array_values(array_unique($roles, SORT_REGULAR)))->toBe($roles);
})->with(PermissionName::cases());

test('Recepción recibe clientes y el núcleo de órdenes de trabajo; el Técnico ver, editar y trabajar las órdenes', function () {
    expect(PermissionName::forDefaultRole(DefaultRole::Admin))->toBe(PermissionName::cases())
        ->and(PermissionName::forDefaultRole(DefaultRole::Reception))->toBe([PermissionName::ClientsView, PermissionName::ClientsCreate, PermissionName::ClientsUpdate, PermissionName::WorkOrdersView, PermissionName::WorkOrdersCreate, PermissionName::WorkOrdersUpdate, PermissionName::WorkOrdersAssign, PermissionName::WorkOrdersDecide, PermissionName::WorkOrdersCancel])
        ->and(PermissionName::forDefaultRole(DefaultRole::Technician))->toBe([PermissionName::WorkOrdersView, PermissionName::WorkOrdersUpdate, PermissionName::WorkOrdersDiagnose, PermissionName::WorkOrdersDecide, PermissionName::WorkOrdersViewPassword, PermissionName::WorkOrdersHistory, PermissionName::WorkOrdersQuote]);
});

test('cada rol por defecto tiene su nombre en español', function (DefaultRole $role) {
    expect($role->defaultName())->not->toBe('roles.defaults.'.$role->value)
        ->and($role->defaultName())->not->toBeEmpty();
})->with(DefaultRole::cases());

test('crea Administrador, Recepción y Técnico con su clave', function () {
    $this->seed(PermissionSeeder::class);
    $this->seed(DefaultRolesSeeder::class);

    $roles = Role::query()->orderBy('id')->get(['name', 'key', 'is_system']);

    expect($roles->map(fn (Role $role) => [$role->key, $role->name, $role->is_system])->all())->toBe([
        ['admin', 'Administrador', true],
        ['reception', 'Recepción', false],
        ['technician', 'Técnico', false],
    ]);

    expect(Role::findByKey(DefaultRole::Admin)->permissions)->toHaveCount(count(PermissionName::cases()))
        ->and(Role::findByKey(DefaultRole::Reception)->permissions)->toHaveCount(count(PermissionName::forDefaultRole(DefaultRole::Reception)))
        ->and(Role::findByKey(DefaultRole::Technician)->permissions)->toHaveCount(count(PermissionName::forDefaultRole(DefaultRole::Technician)));
});

test('es idempotente y no pisa un rol renombrado ni sus permisos', function () {
    $this->seed(PermissionSeeder::class);
    $this->seed(DefaultRolesSeeder::class);

    $reception = Role::findByKey(DefaultRole::Reception);
    $reception->update(['name' => 'Mostrador']);
    $reception->syncPermissions([PermissionName::UsersView->value]);

    $this->seed(DefaultRolesSeeder::class);
    $this->seed(PermissionSeeder::class);

    expect(Role::query()->count())->toBe(3)
        ->and(Role::findByKey(DefaultRole::Reception)->name)->toBe('Mostrador')
        ->and(Role::findByKey(DefaultRole::Reception)->permissions->pluck('name')->all())->toBe(['users.view']);
});

test('PermissionSeeder encuentra al Administrador por su clave aunque lo hayan renombrado', function () {
    $this->seed(PermissionSeeder::class);
    adminRole()->forceFill(['name' => 'Dueño'])->save();

    $this->seed(PermissionSeeder::class);

    expect(Role::query()->count())->toBe(1)
        ->and(adminRole()->name)->toBe('Dueño')
        ->and(adminRole()->permissions)->toHaveCount(count(PermissionName::cases()));
});

test('si un rol creado a mano ya usa el nombre, el rol por defecto se crea con otro', function () {
    $this->seed(PermissionSeeder::class);
    Role::create(['name' => 'Técnico', 'guard_name' => 'web']);

    $this->seed(DefaultRolesSeeder::class);

    expect(Role::findByKey(DefaultRole::Technician)->name)->toBe('Técnico (2)');
});

test('la clave de un rol no se asigna en masa', function () {
    $role = Role::create(['name' => 'Ventas', 'guard_name' => 'web', 'key' => 'admin']);

    expect($role->fresh()->key)->toBeNull();
});

test('no existe un rol Gerencia ni regla que lo cree', function () {
    $this->seed(PermissionSeeder::class);
    $this->seed(DefaultRolesSeeder::class);

    expect(Role::query()->where('name', 'Gerencia')->exists())->toBeFalse()
        ->and(method_exists(PermissionName::class, 'managementPermissions'))->toBeFalse();
});
