<?php

use App\Enums\PermissionName;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    seedPermissions();
    $this->admin = User::factory()->admin()->create();
});

/**
 * @param  array<string, mixed>  $query
 * @return list<string>
 */
function listedRoleNames(array $query = []): array
{
    $names = [];

    test()->actingAs(test()->admin)
        ->get(route('roles.index', $query))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$names) {
            $names = collect($page->toArray()['props']['roles']['data'])->pluck('name')->all();
        });

    return $names;
}

test('muestra los roles con sus permisos, usuarios y acciones posibles', function () {
    $support = roleWithPermissions([PermissionName::UsersView, PermissionName::ActivityView], 'Soporte');
    User::factory()->create()->assignRole($support);
    roleWithPermissions([], 'Ventas');

    $this->actingAs($this->admin)
        ->get(route('roles.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('roles/Index')
            ->has('roles.data', 3)
            // The system role goes first, then alphabetical.
            ->where('roles.data.0.name', 'Administrador')
            ->where('roles.data.0.is_system', true)
            ->where('roles.data.0.users_count', 1)
            ->where('roles.data.0.can', ['update' => false, 'delete' => false])
            ->where('roles.data.1.name', 'Soporte')
            ->where('roles.data.1.users_count', 1)
            ->where('roles.data.1.permissions', ['activity.view', 'users.view'])
            ->where('roles.data.1.can', ['update' => true, 'delete' => false])
            ->where('roles.data.2.name', 'Ventas')
            ->where('roles.data.2.can', ['update' => true, 'delete' => true])
            ->where('filters.search', '')
            ->where('can.create', true)
            ->has('permissions', 5)
            ->where('permissions.0.group', 'users')
            ->where('permissions.0.label', 'Usuarios')
            ->where('permissions.0.permissions.0', ['name' => 'users.view', 'label' => 'Ver usuarios', 'grantable' => true]));
});

test('sin permisos de edición, creación ni borrado no los ofrece', function () {
    roleWithPermissions([], 'Ventas');
    $actor = userWithPermissions([PermissionName::RolesView]);

    $this->actingAs($actor)
        ->get(route('roles.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.create', false)
            ->where('roles.data', fn ($roles) => $roles->every(fn ($role) => $role['can'] === ['update' => false, 'delete' => false])));
});

test('pagina de a 15', function () {
    foreach (range(1, 20) as $i) {
        roleWithPermissions([], sprintf('Rol %02d', $i));
    }

    $this->actingAs($this->admin)
        ->get(route('roles.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('roles.data', 15)
            ->where('roles.total', 21)
            ->where('roles.per_page', 15));

    $this->actingAs($this->admin)
        ->get(route('roles.index', ['page' => 2]))
        ->assertInertia(fn (Assert $page) => $page->has('roles.data', 6)->where('roles.data.5.name', 'Rol 20'));
});

test('busca por nombre y conserva la búsqueda en los links', function () {
    roleWithPermissions([], 'Soporte técnico');
    roleWithPermissions([], 'Ventas');
    foreach (range(1, 16) as $i) {
        roleWithPermissions([], "Soporte {$i}");
    }

    expect(listedRoleNames(['search' => 'técnico']))->toBe(['Soporte técnico'])
        ->and(listedRoleNames(['search' => 'VENTAS']))->toBe(['Ventas'])
        ->and(listedRoleNames(['search' => '%']))->toBe([]);

    $this->actingAs($this->admin)
        ->get(route('roles.index', ['search' => 'soporte']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.search', 'soporte')
            ->where('roles.total', 17)
            ->where('roles.next_page_url', fn (string $url) => str_contains($url, 'search=soporte')));
});
