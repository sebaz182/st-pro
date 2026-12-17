<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('se muestra la pantalla de confirmación de contraseña', function () {
    $this->actingAs(User::factory()->create())
        ->get('/confirm-password')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/ConfirmPassword'));
});

test('confirma la contraseña correcta', function () {
    $this->actingAs(User::factory()->create())
        ->post('/confirm-password', ['password' => 'password'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();
});

test('no confirma una contraseña incorrecta', function () {
    $this->actingAs(User::factory()->create())
        ->post('/confirm-password', ['password' => 'wrong-password'])
        ->assertSessionHasErrors();
});

test('un invitado es redirigido al login', function () {
    $this->get('/confirm-password')->assertRedirect(route('login'));
    $this->post('/confirm-password', ['password' => 'password'])->assertRedirect(route('login'));
});

test('limita los intentos con un contador propio, independiente del cambio de contraseña', function () {
    $user = User::factory()->create();
    $wrongChange = ['current_password' => 'wrong-password', 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1'];

    // Attempts on the password change form do not count here.
    foreach (range(1, 6) as $attempt) {
        $this->actingAs($user)->put(route('password.update'), $wrongChange);
    }

    foreach (range(1, 6) as $attempt) {
        $this->actingAs($user)->post('/confirm-password', ['password' => 'wrong-password'])->assertStatus(302);
    }

    $this->actingAs($user)->post('/confirm-password', ['password' => 'wrong-password'])->assertTooManyRequests();
});
