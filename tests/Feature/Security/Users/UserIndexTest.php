<?php

use App\Enums\PermissionName;
use App\Models\User;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    seedPermissions();
    $this->admin = User::factory()->admin()->create(['name' => 'Admin', 'email' => 'admin@example.com']);
});

/**
 * Names of the listed users, in order.
 *
 * @param  array<string, mixed>  $query
 * @return list<string>
 */
function listedUserNames(array $query = []): array
{
    $names = [];

    test()->actingAs(test()->admin)
        ->get(route('users.index', $query))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$names) {
            $names = collect($page->toArray()['props']['users']['data'])->pluck('name')->all();
        });

    return $names;
}

test('muestra la página con los usuarios, los filtros y las opciones', function () {
    $pending = User::factory()->pending()->create(['name' => 'Pendiente Uno']);

    $this->actingAs($this->admin)
        ->get(route('users.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('users/Index')
            ->has('users.data', 2)
            ->where('users.data.1.id', $pending->id)
            ->where('users.data.1.status', 'pending')
            ->where('users.data.1.status_label', 'Pendiente')
            ->where('users.data.1.can.resend_invitation', true)
            ->where('users.data.1.can.delete', true)
            ->where('users.data.1.can.send_password_reset', false)
            ->where('users.data.0.is_self', true)
            ->where('users.data.0.roles.0.name', 'Administrador')
            ->where('filters', ['search' => '', 'status' => null, 'role' => null, 'sort' => 'name', 'direction' => 'asc'])
            ->has('statuses', 3)
            ->where('sorts', ['name', 'email', 'last_login_at', 'created_at'])
            ->where('can.create', true)
            ->has('roles', 1));
});

test('has_more_permissions indica si el usuario tiene permisos que el actor no tiene, sin exponerlos', function () {
    $actor = userWithPermissions([PermissionName::UsersView, PermissionName::UsersUpdate]);
    $subset = userWithPermissions([PermissionName::UsersView]);
    $more = userWithPermissions([PermissionName::RolesDelete]);

    $this->actingAs($actor)
        ->get(route('users.index'))
        ->assertOk()
        ->assertInertia(function (Assert $page) use ($actor, $subset, $more) {
            $rows = collect($page->toArray()['props']['users']['data'])->keyBy('id');

            expect($rows[$actor->id]['has_more_permissions'])->toBeFalse()
                ->and($rows[$subset->id]['has_more_permissions'])->toBeFalse()
                ->and($rows[$subset->id]['can']['update'])->toBeTrue()
                ->and($rows[$more->id]['has_more_permissions'])->toBeTrue()
                ->and($rows[$more->id]['can']['update'])->toBeFalse()
                ->and($rows[$this->admin->id]['has_more_permissions'])->toBeTrue()
                ->and($rows[$more->id])->not->toHaveKey('permissions');
        });
});

test('no expone contraseñas ni tokens de los usuarios', function () {
    User::factory()->create();

    $this->actingAs($this->admin)
        ->get(route('users.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('users.data', fn (Collection $users) => $users->every(
                fn ($user) => ! array_key_exists('password', $user) && ! array_key_exists('remember_token', $user),
            )));
});

test('sobre sí mismo no ofrece desactivar ni eliminar', function () {
    $this->actingAs($this->admin)
        ->get(route('users.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('users.data.0.is_self', true)
            ->where('users.data.0.can.deactivate', false)
            ->where('users.data.0.can.delete', false));
});

test('sin users.create no ofrece crear', function () {
    $actor = userWithPermissions([PermissionName::UsersView]);

    $this->actingAs($actor)
        ->get(route('users.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('can.create', false));
});

test('pagina de a 15 y conserva los filtros en los links', function () {
    User::factory()->count(20)->create();

    $this->actingAs($this->admin)
        ->get(route('users.index', ['status' => 'active']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('users.data', 15)
            ->where('users.total', 21)
            ->where('users.per_page', 15)
            ->where('users.last_page', 2)
            ->where('users.next_page_url', fn (string $url) => str_contains($url, 'status=active') && str_contains($url, 'page=2')));

    $this->actingAs($this->admin)
        ->get(route('users.index', ['page' => 2]))
        ->assertInertia(fn (Assert $page) => $page->has('users.data', 6)->where('users.current_page', 2));
});

test('busca por nombre o email, sin distinguir mayúsculas', function () {
    User::factory()->create(['name' => 'Ana Pérez', 'email' => 'ana@example.com']);
    User::factory()->create(['name' => 'Beto Gómez', 'email' => 'beto@empresa.com']);
    User::factory()->create(['name' => 'Carla Ruiz', 'email' => 'carla@example.com']);

    expect(listedUserNames(['search' => 'ana']))->toBe(['Ana Pérez'])
        ->and(listedUserNames(['search' => 'EMPRESA']))->toBe(['Beto Gómez'])
        ->and(listedUserNames(['search' => 'example.com']))->toBe(['Admin', 'Ana Pérez', 'Carla Ruiz'])
        ->and(listedUserNames(['search' => 'nadie']))->toBe([]);
});

test('la búsqueda trata los comodines de LIKE como texto', function () {
    User::factory()->create(['name' => 'Ana']);

    expect(listedUserNames(['search' => '%']))->toBe([])
        ->and(listedUserNames(['search' => '_']))->toBe([]);
});

test('filtra por estado', function () {
    User::factory()->pending()->create(['name' => 'Pendiente']);
    User::factory()->inactive()->create(['name' => 'Inactivo']);

    expect(listedUserNames(['status' => 'pending']))->toBe(['Pendiente'])
        ->and(listedUserNames(['status' => 'inactive']))->toBe(['Inactivo'])
        ->and(listedUserNames(['status' => 'active']))->toBe(['Admin']);
});

test('filtra por rol', function () {
    $role = roleWithPermissions([PermissionName::UsersView]);
    User::factory()->create(['name' => 'Con rol'])->assignRole($role);
    User::factory()->create(['name' => 'Sin rol']);

    expect(listedUserNames(['role' => $role->id]))->toBe(['Con rol'])
        ->and(listedUserNames(['role' => adminRole()->id]))->toBe(['Admin']);
});

test('combina búsqueda, estado y rol', function () {
    $role = roleWithPermissions([PermissionName::UsersView]);
    User::factory()->create(['name' => 'Ana Activa'])->assignRole($role);
    User::factory()->inactive()->create(['name' => 'Ana Inactiva'])->assignRole($role);
    User::factory()->create(['name' => 'Ana Sin Rol']);

    expect(listedUserNames(['search' => 'ana', 'status' => 'active', 'role' => $role->id]))->toBe(['Ana Activa']);
});

test('ordena por nombre por defecto y por las columnas permitidas', function () {
    $this->admin->forceFill(['last_login_at' => now()->subDays(3)])->save();
    User::factory()->create(['name' => 'Carla', 'email' => 'a@example.com', 'last_login_at' => now()->subDay(), 'created_at' => now()->subDays(10)]);
    User::factory()->create(['name' => 'Beto', 'email' => 'z@example.com', 'last_login_at' => now(), 'created_at' => now()->subDays(20)]);

    expect(listedUserNames())->toBe(['Admin', 'Beto', 'Carla'])
        ->and(listedUserNames(['direction' => 'desc']))->toBe(['Carla', 'Beto', 'Admin'])
        ->and(listedUserNames(['sort' => 'email']))->toBe(['Carla', 'Admin', 'Beto'])
        ->and(listedUserNames(['sort' => 'email', 'direction' => 'desc']))->toBe(['Beto', 'Admin', 'Carla'])
        // last_login_at and created_at default to descending (most recent first).
        ->and(listedUserNames(['sort' => 'last_login_at']))->toBe(['Beto', 'Carla', 'Admin'])
        ->and(listedUserNames(['sort' => 'created_at']))->toBe(['Admin', 'Carla', 'Beto'])
        ->and(listedUserNames(['sort' => 'created_at', 'direction' => 'asc']))->toBe(['Beto', 'Carla', 'Admin']);
});

test('ignora filtros y órdenes que no están en la lista blanca', function () {
    User::factory()->create(['name' => 'Beto']);

    $this->actingAs($this->admin)
        ->get(route('users.index', ['status' => 'bogus', 'role' => 'abc', 'sort' => 'password', 'direction' => 'sideways']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters', ['search' => '', 'status' => null, 'role' => null, 'sort' => 'name', 'direction' => 'asc'])
            ->has('users.data', 2));
});
