<?php

use App\Enums\PermissionName;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    seedPermissions();
    Notification::fake();
    $this->admin = User::factory()->admin()->create();
});

test('envía el link de restablecimiento a un usuario activo y lo registra', function () {
    $user = User::factory()->create();

    $this->actingAs($this->admin)
        ->from(route('users.index'))
        ->post(route('users.password-reset.send', $user))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('users.index'))
        ->assertSessionHas('success', __('users.flash.password_reset_sent', ['email' => $user->email]));

    Notification::assertSentTo($user, ResetPasswordNotification::class);
    expect(DB::table('password_reset_tokens')->where('email', $user->email)->exists())->toBeTrue();

    $activity = Activity::query()->where('event', 'password_reset_sent')->sole();
    expect($activity->subject->is($user))->toBeTrue()
        ->and($activity->causer->is($this->admin))->toBeTrue();
});

test('un segundo envío dentro del minuto no manda otro mail y avisa', function () {
    $user = User::factory()->create();
    $this->actingAs($this->admin)->post(route('users.password-reset.send', $user));

    $this->actingAs($this->admin)
        ->post(route('users.password-reset.send', $user))
        ->assertSessionHas('error', __('users.flash.password_reset_throttled'));

    Notification::assertSentToTimes($user, ResetPasswordNotification::class, 1);
    expect(Activity::query()->where('event', 'password_reset_sent')->count())->toBe(1);
});

test('solo se envía a usuarios activos', function (User $user) {
    $this->actingAs($this->admin)->post(route('users.password-reset.send', $user))->assertForbidden();

    Notification::assertNothingSent();
})->with([
    'pendiente' => fn () => User::factory()->pending()->create(),
    'inactivo' => fn () => User::factory()->inactive()->create(),
]);

test('no deja enviarlo a un usuario con permisos que el actor no tiene', function () {
    $actor = userWithPermissions([PermissionName::UsersUpdate]);
    $target = userWithPermissions([PermissionName::RolesDelete]);

    $this->actingAs($actor)->post(route('users.password-reset.send', $target))->assertForbidden();

    Notification::assertNothingSent();
});

test('deja enviarlo a un usuario cuyos permisos son un subconjunto de los del actor', function () {
    $actor = userWithPermissions([PermissionName::UsersUpdate, PermissionName::UsersView]);
    $target = userWithPermissions([PermissionName::UsersView]);

    $this->actingAs($actor)->post(route('users.password-reset.send', $target))->assertSessionHasNoErrors();

    Notification::assertSentTo($target, ResetPasswordNotification::class);
});

test('sin users.update da 403 y no envía nada', function () {
    $user = User::factory()->create();

    $this->actingAs(userWithAllPermissionsExcept(PermissionName::UsersUpdate))
        ->post(route('users.password-reset.send', $user))
        ->assertForbidden();

    Notification::assertNothingSent();
});
