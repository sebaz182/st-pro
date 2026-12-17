<?php

use App\Enums\PermissionName;
use App\Models\User;
use App\Notifications\UserInvitationNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    seedPermissions();
    Notification::fake();
    $this->admin = User::factory()->admin()->create();
});

test('reenvía la invitación a un pendiente reemplazando el token anterior', function () {
    $pending = User::factory()->pending()->create();
    $oldToken = Password::broker('invitations')->createToken($pending);

    $this->actingAs($this->admin)
        ->from(route('users.index'))
        ->post(route('users.invitation.resend', $pending))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('users.index'))
        ->assertSessionHas('success', __('users.flash.invitation_resent', ['email' => $pending->email]));

    $newToken = null;
    Notification::assertSentTo($pending, UserInvitationNotification::class, function (UserInvitationNotification $notification) use (&$newToken) {
        $newToken = $notification->token;

        return true;
    });

    $broker = Password::broker('invitations');
    expect($broker->tokenExists($pending, $oldToken))->toBeFalse()
        ->and($broker->tokenExists($pending, $newToken))->toBeTrue();

    $activity = Activity::query()->where('event', 'invitation_resent')->sole();
    expect($activity->subject->is($pending))->toBeTrue()
        ->and($activity->causer->is($this->admin))->toBeTrue();
});

test('reenvía también a un pendiente cuya invitación ya venció', function () {
    $pending = User::factory()->pending()->create();
    Password::broker('invitations')->createToken($pending);
    $this->travel(config('auth.passwords.invitations.expire') + 1)->minutes();

    $this->actingAs($this->admin)->post(route('users.invitation.resend', $pending))->assertSessionHasNoErrors();

    expect($pending->hasValidInvitation())->toBeTrue();
});

test('solo se reenvía a pendientes', function (User $user) {
    $this->actingAs($this->admin)->post(route('users.invitation.resend', $user))->assertForbidden();

    Notification::assertNothingSent();
    expect(invitationTokenExists($user))->toBeFalse();
})->with([
    'activo' => fn () => User::factory()->create(),
    'inactivo' => fn () => User::factory()->inactive()->create(),
]);

test('no deja reenviar la invitación de un usuario con permisos que el actor no tiene', function () {
    $actor = userWithPermissions([PermissionName::UsersView, PermissionName::UsersCreate]);
    $pending = userWithPermissions([PermissionName::RolesDelete], User::factory()->pending()->create());

    $this->actingAs($actor)->post(route('users.invitation.resend', $pending))->assertForbidden();

    Notification::assertNothingSent();
});

test('deja reenviar la invitación de un usuario cuyos permisos son un subconjunto de los del actor', function () {
    $actor = userWithPermissions([PermissionName::UsersView, PermissionName::UsersCreate]);
    $pending = userWithPermissions([PermissionName::UsersView], User::factory()->pending()->create());

    $this->actingAs($actor)->post(route('users.invitation.resend', $pending))->assertSessionHasNoErrors()->assertRedirect();

    Notification::assertSentTo($pending, UserInvitationNotification::class);
});

test('sin users.create da 403 y no envía nada', function () {
    $pending = User::factory()->pending()->create();

    $this->actingAs(userWithAllPermissionsExcept(PermissionName::UsersCreate))
        ->post(route('users.invitation.resend', $pending))
        ->assertForbidden();

    Notification::assertNothingSent();
});
