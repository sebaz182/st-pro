<?php

/*
 * What goes into the activity log (docs/modulos/seguridad.md, section 8).
 * Each action's own test file checks its event, causer and subject; this
 * file checks the cross-cutting rules: log names, authentication events and
 * that no secret ever reaches the log.
 */

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\UserInvitationNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    seedPermissions();
});

test('los eventos de autenticación van al registro "auth" y el resto a "security"', function () {
    $admin = User::factory()->admin()->create();

    $this->post(route('login'), ['email' => $admin->email, 'password' => 'wrong-password']);
    $this->post(route('login'), ['email' => $admin->email, 'password' => 'password'])->assertSessionHasNoErrors();
    $this->post(route('logout'));
    $this->actingAs($admin)->post(route('users.deactivate', User::factory()->create()));

    $logs = Activity::query()->whereNotNull('event')->pluck('log_name', 'event');

    expect($logs['login_failed'])->toBe('auth')
        ->and($logs['login'])->toBe('auth')
        ->and($logs['logout'])->toBe('auth')
        ->and($logs['deactivated'])->toBe('security')
        ->and($logs['created'])->toBe('security');
});

test('el login y el logout registran al usuario como causante y entidad, con IP y navegador', function () {
    $user = User::factory()->create();

    $this->withHeader('User-Agent', 'Navegador de prueba')
        ->post(route('login'), ['email' => $user->email, 'password' => 'password', 'remember' => true]);
    $this->post(route('logout'));

    foreach (['login', 'logout'] as $event) {
        $activity = Activity::query()->where('event', $event)->sole();
        expect($activity->causer->is($user))->toBeTrue()
            ->and($activity->subject->is($user))->toBeTrue()
            ->and($activity->properties['ip'])->toBe('127.0.0.1')
            ->and($activity->properties['user_agent'])->toBe('Navegador de prueba');
    }

    expect(Activity::query()->where('event', 'login')->sole()->properties['remember'])->toBeTrue();
});

test('el login fallido guarda el email intentado sin revelar si la cuenta existe', function () {
    $user = User::factory()->create();

    $this->post(route('login'), ['email' => $user->email, 'password' => 'wrong-password']);
    $this->post(route('login'), ['email' => 'nadie@example.com', 'password' => 'wrong-password']);

    $failed = Activity::query()->where('event', 'login_failed')->orderBy('id')->get();
    expect($failed)->toHaveCount(2);

    foreach ($failed as $activity) {
        expect($activity->subject_id)->toBeNull()
            ->and($activity->causer_id)->toBeNull()
            ->and($activity->properties->keys()->sort()->values()->all())->toBe(['email', 'ip', 'user_agent']);
    }
    expect($failed->pluck('properties.email')->all())->toBe([$user->email, 'nadie@example.com']);
});

test('los cambios del modelo usuario solo registran nombre, email y desactivación', function () {
    $user = User::factory()->create(['name' => 'Ana']);

    $user->forceFill([
        'name' => 'Ana María',
        'password' => 'otra-password-1',
        'remember_token' => 'otro-token',
        'last_login_at' => now(),
    ])->save();

    $activity = Activity::query()->whereMorphedTo('subject', $user)->where('event', 'updated')->sole();
    expect($activity->properties->toArray())->toEqual([
        'old' => ['name' => 'Ana'],
        'attributes' => ['name' => 'Ana María'],
    ]);
});

test('el registro nunca contiene contraseñas, hashes ni tokens en ningún evento', function () {
    Notification::fake();
    $secrets = ['Clave-Inicial-123', 'Clave-Mala-456', 'Clave-Reset-789', 'Clave-Propia-012'];
    $admin = User::factory()->admin()->create();

    // Invitation: created, roles, sent, resent and accepted.
    $this->actingAs($admin)->post(route('users.store'), ['name' => 'Ana', 'email' => 'ana@example.com', 'roles' => [roleWithPermissions([])->id]]);
    $user = User::query()->where('email', 'ana@example.com')->sole();
    $this->actingAs($admin)->post(route('users.invitation.resend', $user));
    Notification::assertSentTo($user, UserInvitationNotification::class, function (UserInvitationNotification $notification) use (&$secrets) {
        $secrets[] = $notification->token;

        return true;
    });
    auth()->logout();
    $this->post(route('invitation.accept'), [
        'email' => 'ana@example.com', 'token' => end($secrets), 'password' => $secrets[0], 'password_confirmation' => $secrets[0],
    ])->assertSessionHasNoErrors();

    // Authentication: failed login, login (remember me) and logout.
    $this->post(route('login'), ['email' => 'ana@example.com', 'password' => $secrets[1]]);
    $this->post(route('login'), ['email' => 'ana@example.com', 'password' => $secrets[0], 'remember' => true])->assertSessionHasNoErrors();
    $this->post(route('logout'));

    // Reset link sent by an administrator, then used.
    $this->actingAs($admin)->post(route('users.password-reset.send', $user))->assertSessionHasNoErrors();
    Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use (&$secrets) {
        $secrets[] = $notification->token;

        return true;
    });
    auth()->logout();
    $this->post(route('password.store'), [
        'email' => 'ana@example.com', 'token' => end($secrets), 'password' => $secrets[2], 'password_confirmation' => $secrets[2],
    ])->assertSessionHasNoErrors();

    // Own password change.
    $this->actingAs($user->fresh())->put(route('password.update'), [
        'current_password' => $secrets[2], 'password' => $secrets[3], 'password_confirmation' => $secrets[3],
    ])->assertSessionHasNoErrors();

    // Email change, deactivation and activation by an administrator.
    $this->actingAs($admin)->put(route('users.update', $user), ['name' => 'Ana', 'email' => 'ana.nueva@example.com'])->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('users.deactivate', $user))->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('users.activate', $user))->assertSessionHasNoErrors();

    $user->refresh();
    $secrets[] = $user->getRawOriginal('password');
    $secrets[] = $user->remember_token;
    $secrets[] = $admin->fresh()->getRawOriginal('password');

    $events = Activity::query()->pluck('event')->unique()->sort()->values()->all();
    expect($events)->toBe([
        'activated', 'created', 'deactivated', 'email_changed', 'invitation_accepted', 'invitation_resent',
        'invitation_sent', 'login', 'login_failed', 'logout', 'password_changed', 'password_reset_sent', 'roles_changed', 'updated',
    ]);

    $log = DB::table('activity_log')->get()->toJson();
    foreach ($secrets as $secret) {
        expect($log)->not->toContain($secret)
            ->and($log)->not->toContain(json_encode($secret));
    }
    expect($log)->not->toContain('"password"')
        ->and($log)->not->toContain('remember_token')
        ->and($log)->not->toContain('token');
});
