<?php

/*
 * Named rate limiters (AppServiceProvider): one counter per form for guests,
 * and one per action, per administrator and per target user for the
 * administrator actions (6 per minute).
 */

use App\Models\User;
use Illuminate\Support\Facades\Notification;

describe('formularios de invitados', function () {
    test('cada formulario tiene su propio contador', function () {
        foreach (range(1, 6) as $attempt) {
            $this->post(route('password.email'), ['email' => 'nobody@example.com'])->assertStatus(302);
        }
        $this->post(route('password.email'), ['email' => 'nobody@example.com'])->assertTooManyRequests();

        // Same IP, other forms: not blocked.
        $this->post(route('password.store'), [
            'email' => 'nobody@example.com',
            'token' => 'invalid-token',
            'password' => 'new-password-1',
            'password_confirmation' => 'new-password-1',
        ])->assertStatus(302);

        $this->post(route('invitation.accept'), [
            'email' => 'nobody@example.com',
            'token' => 'invalid-token',
            'password' => 'new-password-1',
            'password_confirmation' => 'new-password-1',
        ])->assertStatus(302);
    });

    test('el contador se reinicia pasado el minuto', function () {
        foreach (range(1, 6) as $attempt) {
            $this->post(route('password.email'), ['email' => 'nobody@example.com']);
        }
        $this->post(route('password.email'), ['email' => 'nobody@example.com'])->assertTooManyRequests();

        $this->travel(61)->seconds();

        $this->post(route('password.email'), ['email' => 'nobody@example.com'])->assertStatus(302);
    });
});

describe('acciones de administradores sobre un usuario', function () {
    beforeEach(function () {
        seedPermissions();
        Notification::fake();
        $this->admin = User::factory()->admin()->create();
    });

    test('hay un contador por acción y por usuario destino', function () {
        $pending = User::factory()->pending()->create();
        $otherPending = User::factory()->pending()->create();
        $active = User::factory()->create();

        foreach (range(1, 6) as $attempt) {
            $this->actingAs($this->admin)->post(route('users.invitation.resend', $pending))->assertStatus(302);
        }
        $this->actingAs($this->admin)->post(route('users.invitation.resend', $pending))->assertTooManyRequests();

        // Same action on another user, and another action: not blocked.
        $this->actingAs($this->admin)->post(route('users.invitation.resend', $otherPending))->assertStatus(302);
        $this->actingAs($this->admin)->post(route('users.password-reset.send', $active))->assertStatus(302);
    });

    test('dos administradores sobre el mismo usuario destino tienen contadores separados', function () {
        $otherAdmin = User::factory()->admin()->create();
        $pending = User::factory()->pending()->create();
        $active = User::factory()->create();

        foreach (range(1, 6) as $attempt) {
            $this->actingAs($this->admin)->post(route('users.invitation.resend', $pending))->assertStatus(302);
            $this->actingAs($this->admin)->post(route('users.password-reset.send', $active))->assertStatus(302);
        }
        $this->actingAs($this->admin)->post(route('users.invitation.resend', $pending))->assertTooManyRequests();
        $this->actingAs($this->admin)->post(route('users.password-reset.send', $active))->assertTooManyRequests();

        $this->actingAs($otherAdmin)->post(route('users.invitation.resend', $pending))->assertStatus(302);
        $this->actingAs($otherAdmin)->post(route('users.password-reset.send', $active))->assertStatus(302);
    });

    test('el contador se reinicia pasado el minuto', function () {
        $pending = User::factory()->pending()->create();

        foreach (range(1, 6) as $attempt) {
            $this->actingAs($this->admin)->post(route('users.invitation.resend', $pending));
        }
        $this->actingAs($this->admin)->post(route('users.invitation.resend', $pending))->assertTooManyRequests();

        $this->travel(61)->seconds();

        $this->actingAs($this->admin)->post(route('users.invitation.resend', $pending))->assertStatus(302);
    });

    test('no bloquean los formularios de invitados', function () {
        $active = User::factory()->create();

        foreach (range(1, 6) as $attempt) {
            $this->actingAs($this->admin)->post(route('users.password-reset.send', $active))->assertStatus(302);
        }
        $this->actingAs($this->admin)->post(route('users.password-reset.send', $active))->assertTooManyRequests();

        auth()->logout();
        $this->post(route('password.email'), ['email' => 'nobody@example.com'])->assertStatus(302);
    });
});
