<?php

use App\Enums\PermissionName;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    seedPermissions();
    $this->admin = User::factory()->admin()->create();
});

test('muestra el formulario con los datos del rol', function () {
    $role = roleWithPermissions([PermissionName::UsersView, PermissionName::ActivityView], 'Soporte');
    User::factory()->create()->assignRole($role);

    $this->actingAs($this->admin)
        ->get(route('roles.edit', $role))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('roles/Edit')
            ->where('role', [
                'id' => $role->id,
                'name' => 'Soporte',
                'is_system' => false,
                'users_count' => 1,
                'permissions' => ['activity.view', 'users.view'],
            ])
            ->has('permissions', 5)
            ->where('can.delete', false));
});

test('renombra el rol, sincroniza sus permisos y registra el cambio', function () {
    $role = roleWithPermissions([PermissionName::UsersView, PermissionName::ActivityView], 'Soporte');

    $this->actingAs($this->admin)
        ->put(route('roles.update', $role), ['name' => 'Mesa de ayuda', 'permissions' => ['users.view', 'roles.view']])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('roles.index'))
        ->assertSessionHas('success', __('roles.flash.updated'));

    $this->assertDatabaseHas('roles', ['id' => $role->id, 'name' => 'Mesa de ayuda']);
    expect($role->fresh()->permissions->pluck('name')->sort()->values()->all())->toBe(['roles.view', 'users.view']);

    $activity = Activity::query()->where('event', 'permissions_changed')->sole();
    expect($activity->causer->is($this->admin))->toBeTrue()
        ->and($activity->subject->is($role))->toBeTrue()
        ->and($activity->properties->toArray())->toBe([
            'old' => ['permissions' => ['activity.view', 'users.view']],
            'attributes' => ['permissions' => ['roles.view', 'users.view']],
        ]);
    expect(Activity::query()->whereMorphedTo('subject', $role)->where('event', 'updated')->sole()->properties->toArray())
        ->toEqual(['old' => ['name' => 'Soporte'], 'attributes' => ['name' => 'Mesa de ayuda']]);
});

test('si los permisos no cambian no registra un cambio de permisos', function () {
    $role = roleWithPermissions([PermissionName::UsersView], 'Soporte');

    $this->actingAs($this->admin)
        ->put(route('roles.update', $role), ['name' => 'Soporte', 'permissions' => ['users.view']])
        ->assertSessionHasNoErrors();

    expect(Activity::query()->where('event', 'permissions_changed')->exists())->toBeFalse();
});

test('el cambio de permisos alcanza a los usuarios que tienen el rol', function () {
    $role = roleWithPermissions([PermissionName::UsersView], 'Soporte');
    $user = User::factory()->create()->assignRole($role);

    $this->actingAs($this->admin)->put(route('roles.update', $role), ['name' => 'Soporte', 'permissions' => ['roles.view']]);

    $user = $user->fresh();
    expect($user->can('users.view'))->toBeFalse()
        ->and($user->can('roles.view'))->toBeTrue();
});

test('puede conservar permisos que el actor no tiene, pero no agregarlos', function () {
    $role = roleWithPermissions([PermissionName::UsersView, PermissionName::ActivityView], 'Soporte');
    $actor = userWithPermissions([PermissionName::RolesUpdate, PermissionName::UsersView, PermissionName::RolesView]);

    // Keeps activity.view (already there) and adds roles.view (held by the actor).
    $this->actingAs($actor)
        ->put(route('roles.update', $role), ['name' => 'Soporte', 'permissions' => ['users.view', 'activity.view', 'roles.view']])
        ->assertSessionHasNoErrors();

    // Adds roles.delete, which the actor does not hold.
    $this->actingAs($actor)
        ->put(route('roles.update', $role), ['name' => 'Soporte', 'permissions' => ['users.view', 'roles.delete']])
        ->assertInvalid('permissions');

    expect($role->fresh()->permissions->pluck('name')->sort()->values()->all())->toBe(['activity.view', 'roles.view', 'users.view']);
});

test('un permiso inexistente da 422', function () {
    $role = roleWithPermissions([PermissionName::UsersView], 'Soporte');

    $this->actingAs($this->admin)
        ->putJson(route('roles.update', $role), ['name' => 'Soporte', 'permissions' => ['users.fly']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('permissions.0');

    expect($role->fresh()->permissions->pluck('name')->all())->toBe(['users.view']);
});

test('no se puede usar el nombre de otro rol, pero sí conservar el propio', function () {
    $role = roleWithPermissions([], 'Soporte');
    roleWithPermissions([], 'Ventas');

    $this->actingAs($this->admin)
        ->put(route('roles.update', $role), ['name' => 'ventas', 'permissions' => []])
        ->assertInvalid(['name' => __('roles.validation.name_taken')]);

    $this->actingAs($this->admin)
        ->put(route('roles.update', $role), ['name' => 'Soporte', 'permissions' => []])
        ->assertSessionHasNoErrors();
});

test('el rol del sistema no se edita: ni el formulario ni la modificación', function () {
    $admin = adminRole();

    $this->actingAs($this->admin)->get(route('roles.edit', $admin))->assertForbidden();
    $this->actingAs($this->admin)
        ->put(route('roles.update', $admin), ['name' => 'superadmin', 'permissions' => ['users.view']])
        ->assertForbidden();

    $admin->refresh();
    expect($admin->name)->toBe('Administrador')
        ->and($admin->permissions)->toHaveCount(count(PermissionName::cases()));
});

test('no se puede convertir un rol en rol del sistema', function () {
    $role = roleWithPermissions([], 'Soporte');

    $this->actingAs($this->admin)
        ->put(route('roles.update', $role), ['name' => 'Soporte', 'permissions' => [], 'is_system' => true])
        ->assertSessionHasNoErrors();

    expect($role->fresh()->is_system)->toBeFalse();
});

test('sin roles.update da 403 y el rol queda igual', function () {
    $role = roleWithPermissions([PermissionName::UsersView], 'Soporte');

    $this->actingAs(userWithAllPermissionsExcept(PermissionName::RolesUpdate))
        ->put(route('roles.update', $role), ['name' => 'Otro', 'permissions' => []])
        ->assertForbidden();

    $role->refresh();
    expect($role->name)->toBe('Soporte')
        ->and($role->permissions->pluck('name')->all())->toBe(['users.view']);
});
