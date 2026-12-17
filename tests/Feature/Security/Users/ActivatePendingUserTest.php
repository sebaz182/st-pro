<?php

use App\Enums\PermissionName;
use App\Models\User;
use App\Notifications\UserInvitationNotification;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    seedPermissions();
    Notification::fake();
    $this->admin = User::factory()->admin()->create();
});

test('activar a un pendiente le envía una invitación nueva que funciona', function () {
    $user = User::factory()->pending()->inactive()->create();

    $this->actingAs($this->admin)
        ->from(route('users.index'))
        ->post(route('users.activate', $user))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('users.index'))
        ->assertSessionHas('success', __('users.flash.activated_invitation_sent', ['email' => $user->email]));

    $token = null;
    Notification::assertSentTo($user, UserInvitationNotification::class, function (UserInvitationNotification $notification) use (&$token) {
        $token = $notification->token;

        return true;
    });

    expect($user->fresh()->isPending())->toBeTrue();

    $activities = Activity::query()->whereMorphedTo('subject', $user)->whereIn('event', ['activated', 'invitation_resent'])->get();
    expect($activities->pluck('event')->sort()->values()->all())->toBe(['activated', 'invitation_resent'])
        ->and($activities->every(fn (Activity $activity) => $activity->causer?->is($this->admin)))->toBeTrue();

    auth()->logout();

    $this->post(route('invitation.accept'), [
        'token' => $token,
        'email' => $user->email,
        'password' => 'secreta123',
        'password_confirmation' => 'secreta123',
    ])->assertSessionHasNoErrors();

    expect($user->fresh()->isActive())->toBeTrue();
});

test('activar a un usuario con contraseña no envía ninguna invitación', function () {
    $user = User::factory()->inactive()->create();

    $this->actingAs($this->admin)
        ->post(route('users.activate', $user))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', __('users.flash.activated'));

    Notification::assertNothingSent();
    expect(invitationTokenExists($user))->toBeFalse()
        ->and(Activity::query()->where('event', 'invitation_resent')->exists())->toBeFalse();
});

test('sin users.deactivate da 403 y no envía la invitación', function () {
    $user = User::factory()->pending()->inactive()->create();

    $this->actingAs(userWithAllPermissionsExcept(PermissionName::UsersDeactivate))
        ->post(route('users.activate', $user))
        ->assertForbidden();

    Notification::assertNothingSent();
    expect($user->fresh()->isInactive())->toBeTrue();
});

test('la edición indica si el usuario nunca aceptó la invitación', function () {
    $pending = User::factory()->pending()->inactive()->create();

    $this->actingAs($this->admin)
        ->get(route('users.edit', $pending))
        ->assertInertia(fn (Assert $page) => $page->where('user.awaiting_invitation', true)->etc());

    $this->actingAs($this->admin)
        ->get(route('users.edit', User::factory()->inactive()->create()))
        ->assertInertia(fn (Assert $page) => $page->where('user.awaiting_invitation', false)->etc());
});
