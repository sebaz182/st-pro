<?php

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

function resetPasswordWithToken(string $email, string $token, string $password = 'new-password-1'): TestResponse
{
    return test()->post(route('password.store'), [
        'email' => $email,
        'token' => $token,
        'password' => $password,
        'password_confirmation' => $password,
    ]);
}

describe('pedido del link (olvidé mi contraseña)', function () {
    beforeEach(function () {
        Notification::fake();
    });

    test('se muestra la pantalla', function () {
        $this->get('/forgot-password')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('auth/ForgotPassword'));
    });

    test('envía el link a un usuario activo', function () {
        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => strtoupper($user->email)])
            ->assertSessionHas('status', __('passwords.link_requested'));

        Notification::assertSentTo($user, ResetPasswordNotification::class);
    });

    test('no envía nada a pendientes, inactivos ni emails desconocidos y responde igual', function () {
        $pending = User::factory()->pending()->create();
        $inactive = User::factory()->inactive()->create();

        foreach ([$pending->email, $inactive->email, 'nobody@example.com'] as $email) {
            $this->from('/forgot-password')
                ->post('/forgot-password', ['email' => $email])
                ->assertRedirect('/forgot-password')
                ->assertSessionHasNoErrors()
                ->assertSessionHas('status', __('passwords.link_requested'));
        }

        Notification::assertNothingSent();
        expect(DB::table('password_reset_tokens')->count())->toBe(0);
    });

    test('valida el formato del email', function () {
        $this->post('/forgot-password', ['email' => 'no-es-un-email'])->assertInvalid('email');
        $this->post('/forgot-password', [])->assertInvalid('email');
    });
});

describe('restablecer con el link', function () {
    test('se muestra la pantalla con el token del link', function () {
        Notification::fake();
        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use ($user) {
            $this->get('/reset-password/'.$notification->token.'?email='.urlencode($user->email))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('auth/ResetPassword')
                    ->where('token', $notification->token)
                    ->where('email', $user->email));

            return true;
        });
    });

    test('restablece la contraseña con un token válido', function () {
        Notification::fake();
        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use ($user) {
            resetPasswordWithToken($user->email, $notification->token, 'password-nueva')
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('login'));

            return true;
        });

        expect(Hash::check('password-nueva', $user->fresh()->password))->toBeTrue()
            ->and(DB::table('password_reset_tokens')->where('email', $user->email)->exists())->toBeFalse();
        $this->assertGuest();
    });

    test('cierra todas las sesiones e invalida "recordarme"', function () {
        $user = User::factory()->create();
        $rememberToken = $user->remember_token;
        insertSession('stolen', $user);
        $token = Password::broker('users')->createToken($user);

        resetPasswordWithToken($user->email, $token)->assertSessionHasNoErrors()->assertRedirect(route('login'));

        $user->refresh();
        expect(Hash::check('new-password-1', $user->password))->toBeTrue()
            ->and($user->remember_token)->not->toBe($rememberToken)
            ->and(DB::table('sessions')->where('user_id', $user->id)->exists())->toBeFalse();
    });

    test('un token vencido no sirve', function () {
        $user = User::factory()->create();
        $token = Password::broker('users')->createToken($user);

        $this->travel(config('auth.passwords.users.expire') + 1)->minutes();

        resetPasswordWithToken($user->email, $token)->assertSessionHasErrors(['email' => __('passwords.token')]);
        expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
    });

    test('responde igual a un email desconocido que a un token inválido', function () {
        $user = User::factory()->create();

        resetPasswordWithToken('nobody@example.com', 'invalid-token')->assertSessionHasErrors(['email' => __('passwords.token')]);
        $unknownErrors = session('errors')->get('email');

        resetPasswordWithToken($user->email, 'invalid-token')->assertSessionHasErrors(['email' => __('passwords.token')]);

        expect(session('errors')->get('email'))->toBe($unknownErrors);
    });

    test('un pendiente no puede saltear la invitación con un token de restablecimiento', function () {
        $pending = User::factory()->pending()->create();
        $token = Password::broker('users')->createToken($pending);

        resetPasswordWithToken($pending->email, $token)->assertSessionHasErrors('email');

        expect($pending->fresh()->password)->toBeNull();
    });

    test('un inactivo no puede cambiar la contraseña con un token sobrante', function () {
        $inactive = User::factory()->inactive()->create();
        $token = Password::broker('users')->createToken($inactive);

        resetPasswordWithToken($inactive->email, $token)->assertSessionHasErrors('email');

        expect(Hash::check('new-password-1', $inactive->fresh()->password))->toBeFalse();
    });

    test('valida la contraseña nueva', function () {
        $user = User::factory()->create();
        $token = Password::broker('users')->createToken($user);

        $this->post(route('password.store'), ['email' => $user->email, 'token' => $token, 'password' => 'corta', 'password_confirmation' => 'corta'])
            ->assertInvalid('password');
        $this->post(route('password.store'), ['email' => $user->email, 'token' => $token, 'password' => 'new-password-1', 'password_confirmation' => 'otra-cosa-1'])
            ->assertInvalid('password');
    });

    test('limita los intentos del formulario', function () {
        foreach (range(1, 6) as $attempt) {
            resetPasswordWithToken('nobody@example.com', 'invalid-token')->assertStatus(302);
        }

        resetPasswordWithToken('nobody@example.com', 'invalid-token')->assertTooManyRequests();
    });
});
