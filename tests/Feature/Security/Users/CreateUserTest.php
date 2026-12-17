<?php

use App\Enums\PermissionName;
use App\Models\User;
use App\Notifications\UserInvitationNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    seedPermissions();
    Notification::fake();
    $this->admin = User::factory()->admin()->create();
});

describe('formulario', function () {
    test('muestra los roles que se pueden asignar', function () {
        $support = roleWithPermissions([PermissionName::UsersView], 'Soporte');

        $this->actingAs($this->admin)
            ->get(route('users.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('users/Create')
                ->where('can.assign_roles', true)
                ->where('roles', [
                    ['id' => adminRole()->id, 'name' => 'Administrador', 'is_system' => true, 'grantable' => true],
                    ['id' => $support->id, 'name' => 'Soporte', 'is_system' => false, 'grantable' => true],
                ]));
    });

    test('marca como no otorgables los roles con permisos que el usuario no tiene', function () {
        $support = roleWithPermissions([PermissionName::UsersView], 'Soporte');
        $actor = userWithPermissions([PermissionName::UsersCreate, PermissionName::UsersView, PermissionName::RolesAssign]);

        $this->actingAs($actor)
            ->get(route('users.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('roles', fn ($roles) => $roles->firstWhere('id', $support->id)['grantable'] === true
                    && $roles->firstWhere('id', adminRole()->id)['grantable'] === false));
    });

    test('sin roles.assign no ofrece roles', function () {
        roleWithPermissions([], 'Soporte');
        $actor = userWithPermissions([PermissionName::UsersCreate]);

        $this->actingAs($actor)
            ->get(route('users.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('can.assign_roles', false)->where('roles', []));
    });
});

describe('alta', function () {
    test('crea un usuario pendiente con auditoría, roles e invitación', function () {
        $this->actingAs($this->admin)
            ->post(route('users.store'), ['name' => 'Ana', 'email' => '  ANA@Example.com ', 'roles' => [adminRole()->id]])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('success', __('users.flash.created', ['email' => 'ana@example.com']));

        $this->assertDatabaseHas('users', [
            'email' => 'ana@example.com',
            'name' => 'Ana',
            'password' => null,
            'email_verified_at' => null,
            'deactivated_at' => null,
            'created_by' => $this->admin->id,
            'updated_by' => $this->admin->id,
        ]);

        $user = User::query()->where('email', 'ana@example.com')->sole();
        expect($user->isPending())->toBeTrue()
            ->and($user->hasRole(adminRole()))->toBeTrue()
            ->and(invitationTokenExists($user))->toBeTrue();

        Notification::assertSentTo($user, UserInvitationNotification::class);
    });

    test('registra el alta, los roles y la invitación con el administrador como causante', function () {
        $this->actingAs($this->admin)
            ->post(route('users.store'), ['name' => 'Ana', 'email' => 'ana@example.com', 'roles' => [adminRole()->id]]);
        $user = User::query()->where('email', 'ana@example.com')->sole();

        $activities = Activity::query()->whereMorphedTo('subject', $user)->get()->keyBy('event');

        expect($activities->keys()->sort()->values()->all())->toBe(['created', 'invitation_sent', 'roles_changed'])
            ->and($activities->every(fn (Activity $activity) => $activity->causer?->is($this->admin)))->toBeTrue()
            ->and($activities->every(fn (Activity $activity) => $activity->log_name === 'security'))->toBeTrue()
            ->and($activities['roles_changed']->properties->toArray())->toBe([
                'old' => ['roles' => []],
                'attributes' => ['roles' => ['Administrador']],
            ]);
    });

    test('crea un usuario sin roles', function () {
        $this->actingAs($this->admin)
            ->post(route('users.store'), ['name' => 'Ana', 'email' => 'ana@example.com'])
            ->assertSessionHasNoErrors();

        $user = User::query()->where('email', 'ana@example.com')->sole();
        expect($user->roles)->toBeEmpty()
            ->and(Activity::query()->where('event', 'roles_changed')->exists())->toBeFalse();
    });

    test('con users.create pero sin roles.assign puede crear sin mandar roles', function () {
        $actor = userWithPermissions([PermissionName::UsersCreate]);

        $this->actingAs($actor)
            ->post(route('users.store'), ['name' => 'Ana', 'email' => 'ana@example.com'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', ['email' => 'ana@example.com', 'created_by' => $actor->id]);
    });

    test('mandar roles sin roles.assign da 403 y no crea nada', function () {
        $actor = userWithPermissions([PermissionName::UsersCreate]);

        $this->actingAs($actor)
            ->post(route('users.store'), ['name' => 'Ana', 'email' => 'ana@example.com', 'roles' => []])
            ->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'ana@example.com']);
        Notification::assertNothingSent();
    });

    test('no deja asignar un rol con permisos que el usuario no tiene', function () {
        $actor = userWithPermissions([PermissionName::UsersCreate, PermissionName::RolesAssign]);

        $this->actingAs($actor)
            ->post(route('users.store'), ['name' => 'Ana', 'email' => 'ana@example.com', 'roles' => [adminRole()->id]])
            ->assertInvalid(['roles' => __('users.validation.role_not_grantable', ['role' => 'Administrador'])]);

        $this->assertDatabaseMissing('users', ['email' => 'ana@example.com']);
        Notification::assertNothingSent();
    });
});

describe('validación', function () {
    test('un email ya usado, con otras mayúsculas, da 422', function () {
        User::factory()->inactive()->create(['email' => 'ana@example.com']);

        $this->actingAs($this->admin)
            ->postJson(route('users.store'), ['name' => 'Ana', 'email' => 'Ana@EXAMPLE.com'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => __('users.validation.email_taken')]);

        expect(User::query()->where('email', 'ana@example.com')->count())->toBe(1);
    });

    test('rechaza datos inválidos', function (Closure $payload, string $field) {
        $this->actingAs($this->admin)
            ->postJson(route('users.store'), ['name' => 'Ana', 'email' => 'ana@example.com', ...$payload()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $this->assertDatabaseMissing('users', ['name' => 'Ana']);
    })->with([
        'sin nombre' => [fn () => ['name' => ''], 'name'],
        'nombre de más de 255' => [fn () => ['name' => Str::repeat('a', 256)], 'name'],
        'sin email' => [fn () => ['email' => ''], 'email'],
        'email inválido' => [fn () => ['email' => 'no-es-un-email'], 'email'],
        'email de más de 255' => [fn () => ['email' => 'ana@'.implode('.', array_fill(0, 5, Str::repeat('a', 60))).'.com'], 'email'],
        'roles no es una lista' => [fn () => ['roles' => 'admin'], 'roles'],
        'rol inexistente' => [fn () => ['roles' => [999999]], 'roles.0'],
        'rol no numérico' => [fn () => ['roles' => ['admin']], 'roles.0'],
        'rol repetido' => [fn () => ['roles' => [adminRole()->id, adminRole()->id]], 'roles.0'],
    ]);

    test('acepta un nombre de exactamente 255 caracteres', function () {
        $this->actingAs($this->admin)
            ->post(route('users.store'), ['name' => Str::repeat('a', 255), 'email' => 'ana@example.com'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', ['email' => 'ana@example.com']);
    });
});
