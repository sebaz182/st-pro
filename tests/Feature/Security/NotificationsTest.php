<?php

/*
 * Mails of the security module (docs/modulos/seguridad.md, section 7):
 * queued, encrypted in the queue, in Spanish and with the right link,
 * always built from APP_URL.
 */

use App\Models\BusinessProfile;
use App\Models\User;
use App\Notifications\EmailChangedNotification;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\UserInvitationNotification;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    seedPermissions();
    config(['app.url' => 'https://taller.example.com', 'app.name' => 'ST Pro']);
    // The mails show the name of the business, not the product's (APP_NAME).
    BusinessProfile::factory()->create(['name' => 'Taller Ejemplo']);
});

test('se encolan y se cifran en la cola', function (string $class) {
    expect(is_subclass_of($class, ShouldQueue::class))->toBeTrue()
        ->and(is_subclass_of($class, ShouldBeEncrypted::class))->toBeTrue();
})->with([
    UserInvitationNotification::class,
    ResetPasswordNotification::class,
    EmailChangedNotification::class,
]);

test('el alta de un usuario encola la invitación en vez de mandarla en el request', function () {
    Queue::fake();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->post(route('users.store'), ['name' => 'Ana', 'email' => 'ana@example.com']);

    Queue::assertPushed(SendQueuedNotifications::class, fn (SendQueuedNotifications $job) => $job->notification instanceof UserInvitationNotification
        && $job->notifiables->first()->email === 'ana@example.com');
});

test('nunca guardan el token en claro en la tabla jobs', function () {
    config(['queue.default' => 'database']);
    $user = User::factory()->create();

    $user->notify(new ResetPasswordNotification('plain-reset-token-123'));
    $user->notify(new UserInvitationNotification('plain-invitation-token-456'));

    $payloads = DB::table('jobs')->pluck('payload');
    expect($payloads)->toHaveCount(2);

    foreach ($payloads as $payload) {
        $command = json_decode($payload, true)['data']['command'];

        expect($payload)->not->toContain('plain-reset-token-123')
            ->and($payload)->not->toContain('plain-invitation-token-456')
            // The command is only readable with the application key.
            ->and(unserialize(decrypt($command)))->toBeInstanceOf(SendQueuedNotifications::class);
    }
});

describe('invitación', function () {
    test('lleva en español el link a la página de invitación, que funciona', function () {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('users.store'), ['name' => 'Ana', 'email' => 'ana@example.com']);
        $user = User::query()->where('email', 'ana@example.com')->sole();

        $sent = null;
        Notification::assertSentTo($user, UserInvitationNotification::class, function (UserInvitationNotification $notification) use (&$sent) {
            $sent = $notification;

            return true;
        });

        $mail = $sent->toMail($user);
        $expectedUrl = 'https://taller.example.com/invitation/'.$sent->token.'?email=ana%40example.com';

        expect($mail->actionUrl)->toBe($expectedUrl)
            ->and($mail->subject)->toBe('Te invitaron a Taller Ejemplo')
            ->and($mail->greeting)->toBe('Hola, Ana')
            ->and($mail->actionText)->toBe('Activar mi cuenta')
            ->and(implode("\n", $mail->outroLines))->toContain('72 horas')
            ->and(implode("\n", $mail->outroLines))->toContain('Si no esperabas este mail, ignoralo.');

        auth()->logout();
        $this->get(str_replace('https://taller.example.com', '', $expectedUrl))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('auth/AcceptInvitation')->where('valid', true));
    });

    test('arma el link con APP_URL y no con el Host del request', function () {
        Notification::fake();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('http://evil.example/users', ['name' => 'Ana', 'email' => 'ana@example.com']);
        $user = User::query()->where('email', 'ana@example.com')->firstOrFail();

        Notification::assertSentTo($user, UserInvitationNotification::class, function (UserInvitationNotification $notification) use ($user) {
            expect($notification->invitationUrl($user))->toStartWith('https://taller.example.com/invitation/')
                ->and($notification->toMail($user)->actionUrl)->toStartWith('https://taller.example.com/');

            return true;
        });
    });
});

describe('restablecimiento de contraseña', function () {
    test('lleva en español el link a la página de restablecimiento, que funciona', function () {
        Notification::fake();
        $user = User::factory()->create(['email' => 'ana@example.com']);

        $this->post(route('password.email'), ['email' => 'ana@example.com']);

        $sent = null;
        Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use (&$sent) {
            $sent = $notification;

            return true;
        });

        $mail = $sent->toMail($user);
        $expectedUrl = 'https://taller.example.com/reset-password/'.$sent->token.'?email=ana%40example.com';

        expect($mail->actionUrl)->toBe($expectedUrl)
            ->and($mail->subject)->toContain('Taller Ejemplo')
            ->and($mail->actionText)->toBe(__('passwords.mail.action'))
            ->and(implode("\n", $mail->outroLines))->toContain('60');

        $this->get(str_replace('https://taller.example.com', '', $expectedUrl))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/ResetPassword')
                ->where('token', $sent->token)
                ->where('email', 'ana@example.com'));
    });

    test('el link que manda un administrador también apunta a APP_URL', function () {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        $this->actingAs($admin)->post('http://evil.example/users/'.$user->id.'/password-reset');

        Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use ($user) {
            return str_starts_with($notification->toMail($user)->actionUrl, 'https://taller.example.com/reset-password/');
        });
    });

    test('arma el link con APP_URL y no con el Host del request', function () {
        Notification::fake();
        $user = User::factory()->create();

        $this->post('http://evil.example/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use ($user) {
            expect($notification->url($user))->toStartWith('https://taller.example.com/reset-password/')
                ->and($notification->toMail($user)->actionUrl)->toStartWith('https://taller.example.com/');

            return true;
        });
    });
});

test('el aviso de cambio de email enmascara el email nuevo', function (string $email, string $masked) {
    expect(EmailChangedNotification::mask($email))->toBe($masked);
})->with([
    ['ana.perez@example.com', 'a***@example.com'],
    ['x@empresa.com.ar', 'x***@empresa.com.ar'],
]);
