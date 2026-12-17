<?php

use App\Enums\PermissionName;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    seedPermissions();
    $this->admin = User::factory()->admin()->create();
});

describe('desactivar', function () {
    test('desactiva al usuario, cierra sus sesiones, invalida "recordarme" y borra sus tokens', function () {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $rememberToken = $user->remember_token;
        insertSession('s1', $user);
        insertSession('s2', $other);
        Password::broker('users')->createToken($user);

        $this->actingAs($this->admin)
            ->from(route('users.index'))
            ->post(route('users.deactivate', $user))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('success', __('users.flash.deactivated'));

        $user->refresh();
        expect($user->isInactive())->toBeTrue()
            ->and($user->deactivated_at)->not->toBeNull()
            ->and($user->remember_token)->not->toBe($rememberToken)
            ->and(DB::table('sessions')->where('user_id', $user->id)->exists())->toBeFalse()
            ->and(DB::table('sessions')->where('id', 's2')->exists())->toBeTrue()
            ->and(DB::table('password_reset_tokens')->where('email', $user->email)->exists())->toBeFalse();
    });

    test('la cookie de "recordarme" previa deja de servir aunque después se lo reactive', function () {
        $user = User::factory()->create();
        /** @var SessionGuard $guard */
        $guard = Auth::guard('web');
        $oldRecaller = $user->id.'|'.$user->remember_token.'|'.$guard->hashPasswordForCookie($user->password);

        $this->actingAs($this->admin)->post(route('users.deactivate', $user));
        $this->actingAs($this->admin)->post(route('users.activate', $user));
        Auth::forgetGuards();
        $this->flushSession();

        $this->withCookie($guard->getRecallerName(), $oldRecaller)
            ->get('/dashboard')
            ->assertRedirect(route('login'));
        $this->assertGuest();
    });

    test('registra la desactivación sin duplicar el cambio del modelo', function () {
        $user = User::factory()->create();

        $this->actingAs($this->admin)->post(route('users.deactivate', $user));

        $activities = Activity::query()->whereMorphedTo('subject', $user)->where('event', '!=', 'created')->get();
        expect($activities)->toHaveCount(1)
            ->and($activities->first()->event)->toBe('deactivated')
            ->and($activities->first()->causer->is($this->admin))->toBeTrue()
            ->and($activities->first()->properties['old'])->toBe(['deactivated_at' => null]);
    });

    test('desactivar a un pendiente borra su invitación', function () {
        Notification::fake();
        $pending = User::factory()->pending()->create();
        $pending->sendInvitation();

        $this->actingAs($this->admin)->post(route('users.deactivate', $pending))->assertSessionHasNoErrors();

        expect($pending->fresh()->isInactive())->toBeTrue()
            ->and(invitationTokenExists($pending))->toBeFalse();
    });

    test('nadie puede desactivarse a sí mismo', function () {
        $this->actingAs($this->admin)->post(route('users.deactivate', $this->admin))->assertForbidden();

        expect($this->admin->fresh()->isActive())->toBeTrue();
    });

    test('desactivar a alguien ya inactivo da 403', function () {
        $this->actingAs($this->admin)
            ->post(route('users.deactivate', User::factory()->inactive()->create()))
            ->assertForbidden();
    });

    test('no se puede desactivar al último administrador activo', function () {
        // The other admin is inactive: it does not count.
        User::factory()->admin()->inactive()->create();
        $actor = userWithAllPermissionsExcept();

        $this->actingAs($actor)
            ->post(route('users.deactivate', $this->admin))
            ->assertInvalid(['user' => __('users.validation.last_admin_deactivate')]);

        expect($this->admin->fresh()->isActive())->toBeTrue();
    });

    test('se puede desactivar a un administrador si queda otro activo', function () {
        $other = User::factory()->admin()->create();

        $this->actingAs($this->admin)->post(route('users.deactivate', $other))->assertSessionHasNoErrors();

        expect($other->fresh()->isInactive())->toBeTrue();
    });

    test('no deja desactivar a un usuario con permisos que el actor no tiene', function () {
        $actor = userWithPermissions([PermissionName::UsersDeactivate]);
        $target = userWithPermissions([PermissionName::RolesDelete]);

        $this->actingAs($actor)->post(route('users.deactivate', $target))->assertForbidden();

        expect($target->fresh()->isActive())->toBeTrue();
    });

    test('sin users.deactivate da 403 y el usuario sigue activo', function () {
        $user = User::factory()->create();

        $this->actingAs(userWithAllPermissionsExcept(PermissionName::UsersDeactivate))
            ->post(route('users.deactivate', $user))
            ->assertForbidden();

        expect($user->fresh()->isActive())->toBeTrue();
    });
});

describe('activar', function () {
    test('reactiva a un usuario inactivo y lo registra', function () {
        $user = User::factory()->inactive()->create();

        $this->actingAs($this->admin)
            ->from(route('users.index'))
            ->post(route('users.activate', $user))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('success', __('users.flash.activated'));

        $user->refresh();
        expect($user->isActive())->toBeTrue()
            ->and($user->deactivated_at)->toBeNull()
            ->and($user->updated_by)->toBe($this->admin->id);

        $activity = Activity::query()->whereMorphedTo('subject', $user)->where('event', 'activated')->sole();
        expect($activity->causer->is($this->admin))->toBeTrue()
            ->and($activity->properties['attributes'])->toBe(['deactivated_at' => null]);
    });

    test('el usuario reactivado puede volver a iniciar sesión', function () {
        $user = User::factory()->inactive()->create();
        $this->actingAs($this->admin)->post(route('users.activate', $user));
        auth()->logout();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertAuthenticatedAs($user);
    });

    test('un pendiente que se desactivó vuelve a quedar pendiente', function () {
        $user = User::factory()->pending()->inactive()->create();

        $this->actingAs($this->admin)->post(route('users.activate', $user))->assertSessionHasNoErrors();

        expect($user->fresh()->isPending())->toBeTrue();
    });

    test('activar a alguien que no está inactivo da 403', function (User $user) {
        $this->actingAs($this->admin)->post(route('users.activate', $user))->assertForbidden();
    })->with([
        'activo' => fn () => User::factory()->create(),
        'pendiente' => fn () => User::factory()->pending()->create(),
    ]);

    test('no deja activar a un usuario con permisos que el actor no tiene', function () {
        $actor = userWithPermissions([PermissionName::UsersDeactivate]);
        $target = userWithPermissions([PermissionName::RolesDelete], User::factory()->inactive()->create());

        $this->actingAs($actor)->post(route('users.activate', $target))->assertForbidden();

        expect($target->fresh()->isInactive())->toBeTrue();
    });

    test('sin users.deactivate da 403 y el usuario sigue inactivo', function () {
        $user = User::factory()->inactive()->create();

        $this->actingAs(userWithAllPermissionsExcept(PermissionName::UsersDeactivate))
            ->post(route('users.activate', $user))
            ->assertForbidden();

        expect($user->fresh()->isInactive())->toBeTrue();
    });
});
