<?php

use App\Enums\PermissionName;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    seedPermissions();
    $this->admin = User::factory()->admin()->create();
});

test('muestra el formulario con los permisos agrupados', function () {
    $this->actingAs($this->admin)
        ->get(route('roles.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('roles/Create')
            ->has('permissions', 6)
            ->where('permissions.0.group', 'users')
            ->has('permissions.0.permissions', 6)
            ->where('permissions.1.group', 'roles')
            ->has('permissions.1.permissions', 5)
            ->where('permissions.2.group', 'activity')
            ->has('permissions.2.permissions', 1)
            ->where('permissions.2.label', 'Registro de actividad'));
});

test('marca como no otorgables los permisos que el usuario no tiene', function () {
    $actor = userWithPermissions([PermissionName::RolesCreate, PermissionName::UsersView]);

    $this->actingAs($actor)
        ->get(route('roles.create'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('permissions', function ($groups) {
                $grantable = $groups->flatMap(fn ($group) => $group['permissions'])->where('grantable', true)->pluck('name')->sort()->values()->all();

                return $grantable === ['roles.create', 'users.view'];
            }));
});

test('crea un rol con sus permisos y lo registra', function () {
    $this->actingAs($this->admin)
        ->post(route('roles.store'), ['name' => '  Soporte  ', 'permissions' => ['users.view', 'activity.view']])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('roles.index'))
        ->assertSessionHas('success', __('roles.flash.created'));

    $this->assertDatabaseHas('roles', ['name' => 'Soporte', 'guard_name' => 'web', 'is_system' => false]);

    $role = Role::findByName('Soporte');
    expect($role->permissions->pluck('name')->sort()->values()->all())->toBe(['activity.view', 'users.view']);

    $activities = Activity::query()->whereMorphedTo('subject', $role)->get()->keyBy('event');
    expect($activities->keys()->sort()->values()->all())->toBe(['created', 'permissions_changed'])
        ->and($activities['permissions_changed']->causer->is($this->admin))->toBeTrue()
        ->and($activities['permissions_changed']->properties->toArray())->toBe([
            'old' => ['permissions' => []],
            'attributes' => ['permissions' => ['activity.view', 'users.view']],
        ]);
});

test('crea un rol sin permisos', function () {
    $this->actingAs($this->admin)
        ->post(route('roles.store'), ['name' => 'Lectura', 'permissions' => []])
        ->assertSessionHasNoErrors();

    expect(Role::findByName('Lectura')->permissions)->toBeEmpty()
        ->and(Activity::query()->where('event', 'permissions_changed')->exists())->toBeFalse();
});

test('no se puede crear un rol del sistema desde la interfaz', function () {
    $this->actingAs($this->admin)
        ->post(route('roles.store'), ['name' => 'Soporte', 'permissions' => [], 'is_system' => true])
        ->assertSessionHasNoErrors();

    expect(Role::findByName('Soporte')->is_system)->toBeFalse();
});

test('no deja dar un permiso que el usuario no tiene', function () {
    $actor = userWithPermissions([PermissionName::RolesCreate, PermissionName::UsersView]);

    $this->actingAs($actor)
        ->post(route('roles.store'), ['name' => 'Nuevo', 'permissions' => ['users.view', 'activity.view']])
        ->assertInvalid(['permissions' => __('roles.validation.permission_not_grantable', ['permission' => 'Ver el registro de actividad completo (auditoría de todo el sistema)'])]);

    $this->assertDatabaseMissing('roles', ['name' => 'Nuevo']);
});

test('un permiso inexistente da 422', function () {
    $this->actingAs($this->admin)
        ->postJson(route('roles.store'), ['name' => 'Nuevo', 'permissions' => ['users.view', 'inventado.volar']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('permissions.1');

    $this->assertDatabaseMissing('roles', ['name' => 'Nuevo']);
    $this->assertDatabaseMissing('permissions', ['name' => 'inventado.volar']);
});

test('rechaza datos inválidos', function (array $payload, string $field) {
    $this->actingAs($this->admin)
        ->postJson(route('roles.store'), ['name' => 'Nuevo', 'permissions' => [], ...$payload])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'sin nombre' => [['name' => ''], 'name'],
    'solo espacios' => [['name' => '   '], 'name'],
    'nombre de más de 100' => [['name' => Str::repeat('a', 101)], 'name'],
    'nombre de un rol existente' => [['name' => 'Administrador'], 'name'],
    'nombre existente con otras mayúsculas' => [['name' => 'ADMINISTRADOR'], 'name'],
    'sin la lista de permisos' => [['permissions' => null], 'permissions'],
    'permisos no es una lista' => [['permissions' => 'users.view'], 'permissions'],
    'permiso repetido' => [['permissions' => ['users.view', 'users.view']], 'permissions.0'],
]);

test('el nombre duplicado tiene un mensaje propio', function () {
    $this->actingAs($this->admin)
        ->post(route('roles.store'), ['name' => 'Administrador', 'permissions' => []])
        ->assertInvalid(['name' => __('roles.validation.name_taken')]);
});

test('acepta un nombre de exactamente 100 caracteres', function () {
    $this->actingAs($this->admin)
        ->post(route('roles.store'), ['name' => Str::repeat('a', 100), 'permissions' => []])
        ->assertSessionHasNoErrors();
});
