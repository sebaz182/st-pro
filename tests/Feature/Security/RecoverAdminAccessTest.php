<?php

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Models\User;
use App\Notifications\UserInvitationNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/*
 * php artisan admin:recover {email} (docs/modulos/seguridad.md section 10).
 */

beforeEach(function () {
    seedPermissions();
    Notification::fake();
});

test('un usuario inactivo queda activo, pendiente, con rol Administrador, sin sesiones ni tokens y con invitación nueva', function () {
    $user = User::factory()->inactive()->create(['email' => 'ana@example.com']);
    $rememberToken = $user->remember_token;
    insertSession('ana-laptop', $user);
    insertSession('someone-else', User::factory()->create());
    Password::broker('users')->createToken($user);

    $this->artisan('admin:recover', ['email' => '  ANA@example.com ', '--force' => true])
        ->expectsOutputToContain('El usuario estaba desactivado y se reactivó.')
        ->expectsOutputToContain('Se le asignó el rol Administrador.')
        ->assertSuccessful();

    $user->refresh();
    expect($user->deactivated_at)->toBeNull()
        ->and($user->isPending())->toBeTrue()
        ->and($user->password)->toBeNull()
        ->and($user->remember_token)->not->toBe($rememberToken)
        ->and($user->hasRole(adminRole()))->toBeTrue()
        ->and($user->can(PermissionName::RolesUpdate->value))->toBeTrue()
        ->and(DB::table('sessions')->where('user_id', $user->id)->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('id', 'someone-else')->exists())->toBeTrue()
        ->and(DB::table('password_reset_tokens')->where('email', 'ana@example.com')->exists())->toBeFalse()
        ->and($user->hasValidInvitation())->toBeTrue();

    Notification::assertSentToTimes($user, UserInvitationNotification::class, 1);
});

test('queda en el log de seguridad sin causante y con el origen consola', function () {
    $user = User::factory()->create(['email' => 'ana@example.com']);

    $this->artisan('admin:recover', ['email' => 'ana@example.com', '--force' => true])->assertSuccessful();

    $activity = Activity::query()->where('event', ActivityEvent::AccessRecovered->value)->sole();

    expect($activity->log_name)->toBe('security')
        ->and($activity->causer_type)->toBeNull()
        ->and($activity->causer_id)->toBeNull()
        ->and($activity->subject->is($user))->toBeTrue()
        ->and($activity->properties->toArray())->toBe([
            'via' => 'console',
            'reactivated' => false,
            'admin_role_assigned' => true,
        ]);
});

test('un administrador activo pierde su contraseña y recibe la invitación sin duplicar el rol', function () {
    $admin = User::factory()->admin()->create(['email' => 'admin@example.com']);

    $this->artisan('admin:recover', ['email' => 'admin@example.com', '--force' => true])
        ->doesntExpectOutputToContain('Se le asignó el rol Administrador.')
        ->assertSuccessful();

    $admin->refresh();
    expect($admin->isPending())->toBeTrue()
        ->and($admin->roles()->count())->toBe(1);
    Notification::assertSentTo($admin, UserInvitationNotification::class);
});

test('crea los permisos y el rol Administrador si faltan', function () {
    $user = User::factory()->create(['email' => 'ana@example.com']);
    adminRole()->delete();
    Permission::query()->where('name', PermissionName::ActivityView->value)->delete();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->artisan('admin:recover', ['email' => 'ana@example.com', '--force' => true])->assertSuccessful();

    expect(adminRole()->is_system)->toBeTrue()
        ->and($user->fresh()->hasRole(adminRole()))->toBeTrue()
        ->and($user->fresh()->can(PermissionName::ActivityView->value))->toBeTrue();
});

test('con un email inexistente termina con error y no cambia nada', function () {
    $this->artisan('admin:recover', ['email' => 'nadie@example.com', '--force' => true])
        ->expectsOutputToContain('No existe un usuario con el correo "nadie@example.com"')
        ->assertFailed();

    expect(Activity::query()->where('event', ActivityEvent::AccessRecovered->value)->exists())->toBeFalse();
    Notification::assertNothingSent();
});

test('sin --force pide confirmación y si la respuesta es "no" no cambia nada', function () {
    $user = User::factory()->inactive()->create(['email' => 'ana@example.com']);
    $password = $user->password;
    insertSession('ana-laptop', $user);

    $this->artisan('admin:recover', ['email' => 'ana@example.com'])
        ->expectsConfirmation('¿Continuar?', 'no')
        ->expectsOutputToContain('Operación cancelada. No se modificó nada.')
        ->assertFailed();

    $user->refresh();
    expect($user->isInactive())->toBeTrue()
        ->and($user->password)->toBe($password)
        ->and($user->hasRole(adminRole()))->toBeFalse()
        ->and(DB::table('sessions')->where('id', 'ana-laptop')->exists())->toBeTrue()
        ->and(Activity::query()->where('event', ActivityEvent::AccessRecovered->value)->exists())->toBeFalse();
    Notification::assertNothingSent();
});

test('sin --force y respondiendo "sí" recupera el acceso', function () {
    $user = User::factory()->create(['email' => 'ana@example.com']);

    $this->artisan('admin:recover', ['email' => 'ana@example.com'])
        ->expectsConfirmation('¿Continuar?', 'yes')
        ->assertSuccessful();

    expect($user->fresh()->hasRole(adminRole()))->toBeTrue();
});
