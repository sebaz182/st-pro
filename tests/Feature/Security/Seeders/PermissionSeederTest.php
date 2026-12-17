<?php

use App\Enums\PermissionName;
use App\Models\Role;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

test('crea todos los permisos y el rol Administrador del sistema con todos ellos', function () {
    $this->seed(PermissionSeeder::class);

    expect(Permission::query()->where('guard_name', 'web')->pluck('name')->sort()->values()->all())
        ->toBe(collect(PermissionName::values())->sort()->values()->all());

    $admin = adminRole();
    expect($admin->is_system)->toBeTrue()
        ->and($admin->permissions->pluck('name')->sort()->values()->all())
        ->toBe(collect(PermissionName::values())->sort()->values()->all());
});

test('es idempotente: correrlo varias veces no duplica nada', function () {
    $this->seed(PermissionSeeder::class);
    $this->seed(PermissionSeeder::class);
    $this->seed(PermissionSeeder::class);

    expect(Permission::query()->count())->toBe(count(PermissionName::cases()))
        ->and(Role::query()->count())->toBe(1)
        ->and(DB::table('role_has_permissions')->count())->toBe(count(PermissionName::cases()));
});

test('restaura los permisos y la marca de sistema del rol Administrador si se alteraron', function () {
    $this->seed(PermissionSeeder::class);
    $admin = adminRole();
    $admin->forceFill(['is_system' => false])->save();
    $admin->syncPermissions([PermissionName::UsersView->value]);

    $this->seed(PermissionSeeder::class);

    $admin->refresh();
    expect($admin->is_system)->toBeTrue()
        ->and($admin->permissions)->toHaveCount(count(PermissionName::cases()));
});

test('no toca los demás roles ni sus permisos', function () {
    $this->seed(PermissionSeeder::class);
    $support = roleWithPermissions([PermissionName::UsersView], 'Soporte');

    $this->seed(PermissionSeeder::class);

    $support->refresh();
    expect($support->is_system)->toBeFalse()
        ->and($support->permissions->pluck('name')->all())->toBe(['users.view']);
});
