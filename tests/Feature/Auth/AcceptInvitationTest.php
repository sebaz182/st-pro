<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

function acceptInvitation(string $email, string $token, string $password = 'secreta123', ?string $confirmation = null): TestResponse
{
    return test()->post(route('invitation.accept'), [
        'token' => $token,
        'email' => $email,
        'password' => $password,
        'password_confirmation' => $confirmation ?? $password,
    ]);
}

function invitationToken(User $user): string
{
    return Password::broker('invitations')->createToken($user);
}

describe('página de la invitación', function () {
    test('con un token válido muestra el formulario', function () {
        $user = User::factory()->pending()->create(['email' => 'ana@example.com']);
        $token = invitationToken($user);

        $this->get(route('invitation.show', ['token' => $token, 'email' => 'ANA@example.com']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/AcceptInvitation')
                ->where('valid', true)
                ->where('token', $token)
                ->where('email', 'ana@example.com'));
    });

    test('con un token inválido, de otro usuario o sin email avisa que no es válida', function () {
        $user = User::factory()->pending()->create();
        $other = User::factory()->pending()->create();
        $otherToken = invitationToken($other);
        invitationToken($user);

        foreach ([
            ['token' => 'invalid-token', 'email' => $user->email],
            ['token' => $otherToken, 'email' => $user->email],
            ['token' => $otherToken],
        ] as $query) {
            $this->get(route('invitation.show', $query))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component('auth/AcceptInvitation')->where('valid', false));
        }
    });

    test('con un token vencido avisa que no es válida', function () {
        $user = User::factory()->pending()->create();
        $token = invitationToken($user);

        $this->travel(config('auth.passwords.invitations.expire') + 1)->minutes();

        $this->get(route('invitation.show', ['token' => $token, 'email' => $user->email]))
            ->assertInertia(fn (Assert $page) => $page->where('valid', false));
    });

    test('un usuario autenticado es redirigido al dashboard', function () {
        $this->actingAs(User::factory()->create())
            ->get(route('invitation.show', ['token' => 'x', 'email' => 'x@example.com']))
            ->assertRedirect(route('dashboard'));
    });
});

describe('aceptar la invitación', function () {
    test('fija la contraseña, verifica el email, consume el token y manda al login sin iniciar sesión', function () {
        $user = User::factory()->pending()->create();
        $rememberToken = $user->remember_token;
        $token = invitationToken($user);

        acceptInvitation(strtoupper($user->email), $token)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', __('invitations.accepted'));

        $user->refresh();
        expect($user->isActive())->toBeTrue()
            ->and(Hash::check('secreta123', $user->password))->toBeTrue()
            ->and($user->email_verified_at)->not->toBeNull()
            ->and($user->remember_token)->not->toBe($rememberToken)
            ->and(invitationTokenExists($user))->toBeFalse();
        $this->assertGuest();

        $activity = Activity::query()->where('event', 'invitation_accepted')->sole();
        expect($activity->log_name)->toBe('security')
            ->and($activity->subject->is($user))->toBeTrue()
            ->and($activity->causer->is($user))->toBeTrue();
    });

    test('después de aceptar puede iniciar sesión con la contraseña elegida', function () {
        $user = User::factory()->pending()->create();

        acceptInvitation($user->email, invitationToken($user));
        $this->post('/login', ['email' => $user->email, 'password' => 'secreta123']);

        $this->assertAuthenticatedAs($user);
    });

    test('un token reutilizado falla', function () {
        $user = User::factory()->pending()->create();
        $token = invitationToken($user);
        acceptInvitation($user->email, $token)->assertSessionHasNoErrors();

        acceptInvitation($user->email, $token, 'otra12345')->assertSessionHasErrors(['email' => __('invitations.invalid')]);

        expect(Hash::check('secreta123', $user->fresh()->password))->toBeTrue();
    });

    test('un token vencido falla y el usuario sigue pendiente', function () {
        $user = User::factory()->pending()->create();
        $token = invitationToken($user);

        $this->travel(config('auth.passwords.invitations.expire') + 1)->minutes();

        acceptInvitation($user->email, $token)->assertSessionHasErrors(['email' => __('invitations.invalid')]);
        expect($user->fresh()->isPending())->toBeTrue();
    });

    test('un token sigue sirviendo hasta justo antes de vencer', function () {
        $user = User::factory()->pending()->create();
        $token = invitationToken($user);

        $this->travel(config('auth.passwords.invitations.expire') - 1)->minutes();

        acceptInvitation($user->email, $token)->assertSessionHasNoErrors();
        expect($user->fresh()->isActive())->toBeTrue();
    });

    test('un usuario inactivo no puede aceptar una invitación', function () {
        $user = User::factory()->pending()->create();
        $token = invitationToken($user);
        $user->forceFill(['deactivated_at' => now()])->save();

        acceptInvitation($user->email, $token)->assertSessionHasErrors(['email' => __('invitations.invalid')]);

        expect($user->fresh()->password)->toBeNull()
            ->and($user->fresh()->isInactive())->toBeTrue();
    });

    test('un usuario activo no puede cambiar su contraseña con una invitación sobrante', function () {
        $user = User::factory()->create();
        $token = invitationToken($user);

        acceptInvitation($user->email, $token)->assertSessionHasErrors(['email' => __('invitations.invalid')]);

        expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
    });

    test('el token de otro usuario no sirve', function () {
        $user = User::factory()->pending()->create();
        $other = User::factory()->pending()->create();

        acceptInvitation($user->email, invitationToken($other))->assertSessionHasErrors('email');

        expect($user->fresh()->isPending())->toBeTrue()
            ->and($other->fresh()->isPending())->toBeTrue();
    });

    test('valida los campos', function (array $override, string $field) {
        $user = User::factory()->pending()->create();
        $data = [
            'token' => invitationToken($user),
            'email' => $user->email,
            'password' => 'secreta123',
            'password_confirmation' => 'secreta123',
            ...$override,
        ];

        $this->post(route('invitation.accept'), $data)->assertInvalid($field);
        expect($user->fresh()->isPending())->toBeTrue();
    })->with([
        'sin token' => [['token' => ''], 'token'],
        'sin email' => [['email' => ''], 'email'],
        'email inválido' => [['email' => 'no-es-un-email'], 'email'],
        'sin contraseña' => [['password' => '', 'password_confirmation' => ''], 'password'],
        'contraseña corta' => [['password' => 'corta', 'password_confirmation' => 'corta'], 'password'],
        'confirmación distinta' => [['password_confirmation' => 'otra-cosa-123'], 'password'],
    ]);

    test('limita los intentos a 6 por minuto', function () {
        foreach (range(1, 6) as $attempt) {
            acceptInvitation('nobody@example.com', 'invalid-token')->assertStatus(302);
        }

        acceptInvitation('nobody@example.com', 'invalid-token')->assertTooManyRequests();
    });
});
