<?php

use App\Enums\PermissionName;
use App\Models\User;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;

test('la raíz redirige al dashboard', function () {
    $this->get('/')->assertRedirect('/dashboard');
});

test('un invitado es redirigido al login desde el dashboard', function () {
    $this->get('/dashboard')->assertRedirect('/login');
});

test('un usuario autenticado ve el dashboard', function () {
    $this->actingAs(User::factory()->create())
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Dashboard'));
});

test('comparte solo id, nombre y email del usuario y la lista de sus permisos', function () {
    seedPermissions();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.user', fn (Collection $user) => $user->keys()->sort()->values()->all() === ['email', 'id', 'name'])
            ->where('auth.user.id', $admin->id)
            ->where('auth.permissions', collect(PermissionName::values())->sort()->values()->all()));
});

test('un usuario sin roles no recibe permisos', function () {
    $this->actingAs(User::factory()->create())
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->where('auth.permissions', []));
});
