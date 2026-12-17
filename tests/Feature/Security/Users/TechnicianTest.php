<?php

/*
 * users.is_technician (docs/proyecto.md section 2.1): who can be assigned as
 * technician is an attribute of the person, not a permission.
 */

use App\Enums\PermissionName;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    seedPermissions();
    $this->admin = User::factory()->admin()->create(['name' => 'Admin']);
});

test('por defecto un usuario no es técnico', function () {
    expect(User::factory()->create()->fresh()->is_technician)->toBeFalse();
});

test('assignableTechnicians devuelve solo técnicos activos', function () {
    $technician = User::factory()->technician()->create();
    User::factory()->technician()->inactive()->create();
    User::factory()->technician()->pending()->create();
    User::factory()->create();

    expect(User::query()->assignableTechnicians()->pluck('id')->all())->toBe([$technician->id]);
});

test('el Administrador no es técnico solo por tener todos los permisos', function () {
    expect($this->admin->can(PermissionName::UsersView->value))->toBeTrue()
        ->and(User::query()->assignableTechnicians()->whereKey($this->admin->id)->exists())->toBeFalse();
});

test('is_technician no se asigna en masa', function () {
    $user = User::create(['name' => 'Ana', 'email' => 'ana@example.com', 'is_technician' => true]);

    expect($user->fresh()->is_technician)->toBeFalse();
});

test('se marca al crear el usuario', function () {
    $this->actingAs($this->admin)
        ->post(route('users.store'), ['name' => 'Ana', 'email' => 'ana@example.com', 'is_technician' => true])
        ->assertSessionHasNoErrors();

    expect(User::query()->where('email', 'ana@example.com')->value('is_technician'))->toBeTrue();
});

test('se marca y desmarca al editar, y queda en el registro de actividad', function () {
    $user = User::factory()->create(['name' => 'Ana', 'email' => 'ana@example.com']);

    $this->actingAs($this->admin)
        ->put(route('users.update', $user), ['name' => 'Ana', 'email' => 'ana@example.com', 'is_technician' => true])
        ->assertSessionHasNoErrors();

    expect($user->fresh()->is_technician)->toBeTrue();

    $entry = Activity::query()->where('subject_id', $user->id)->where('event', 'updated')->latest('id')->firstOrFail();
    expect($entry->log_name)->toBe('security')
        ->and($entry->causer_id)->toBe($this->admin->id)
        ->and($entry->properties['attributes'])->toBe(['is_technician' => true])
        ->and($entry->properties['old'])->toBe(['is_technician' => false]);

    $this->actingAs($this->admin)
        ->put(route('users.update', $user), ['name' => 'Ana', 'email' => 'ana@example.com', 'is_technician' => false])
        ->assertSessionHasNoErrors();

    expect($user->fresh()->is_technician)->toBeFalse();
});

test('sin enviarlo no cambia', function () {
    $user = User::factory()->technician()->create(['email' => 'ana@example.com']);

    $this->actingAs($this->admin)
        ->put(route('users.update', $user), ['name' => 'Ana Pérez', 'email' => 'ana@example.com'])
        ->assertSessionHasNoErrors();

    expect($user->fresh()->is_technician)->toBeTrue();
});

test('rechaza un valor que no es booleano', function () {
    $this->actingAs($this->admin)
        ->post(route('users.store'), ['name' => 'Ana', 'email' => 'ana@example.com', 'is_technician' => 'tal vez'])
        ->assertInvalid(['is_technician']);
});

test('sin users.update no se puede marcar (403)', function () {
    $user = User::factory()->create(['email' => 'ana@example.com']);
    $actor = userWithPermissions([PermissionName::UsersView]);

    $this->actingAs($actor)
        ->put(route('users.update', $user), ['name' => 'Ana', 'email' => 'ana@example.com', 'is_technician' => true])
        ->assertForbidden();

    expect($user->fresh()->is_technician)->toBeFalse();
});

test('el formulario y el listado lo muestran', function () {
    $user = User::factory()->technician()->create();

    $this->actingAs($this->admin)
        ->get(route('users.edit', $user))
        ->assertInertia(fn (Assert $page) => $page->where('user.is_technician', true));

    $this->actingAs($this->admin)
        ->get(route('users.index', ['search' => $user->email]))
        ->assertInertia(fn (Assert $page) => $page->where('users.data.0.is_technician', true));
});
