<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

test('se muestra la pantalla de login', function () {
    $this->get('/login')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/Login'));
});

test('un usuario activo inicia sesión y va al dashboard', function () {
    $user = User::factory()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
});

test('el email del login no distingue mayúsculas ni espacios', function () {
    $user = User::factory()->create(['email' => 'ana@example.com']);

    $this->post('/login', ['email' => '  ANA@Example.com ', 'password' => 'password']);

    $this->assertAuthenticatedAs($user);
});

test('no inicia sesión con una contraseña incorrecta', function () {
    $user = User::factory()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])
        ->assertSessionHasErrors(['email' => __('auth.failed')]);

    $this->assertGuest();
});

test('pendientes e inactivos no inician sesión y reciben el mismo mensaje genérico', function (string $state) {
    $user = User::factory()->{$state}()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => __('auth.failed')]);

    $this->assertGuest();
})->with(['pending', 'inactive']);

test('el login exitoso actualiza last_login_at sin tocar updated_by ni registrar un cambio del modelo', function () {
    $user = User::factory()->create();
    $updatedAt = $user->updated_at;

    $this->travel(5)->minutes();
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);

    $user->refresh();
    expect($user->last_login_at)->not->toBeNull()
        ->and($user->last_login_at->isSameMinute(now()))->toBeTrue()
        ->and($user->updated_by)->toBeNull()
        ->and($user->updated_at->equalTo($updatedAt))->toBeTrue()
        ->and(Activity::query()->where('event', 'updated')->exists())->toBeFalse();
});

test('bloquea el login después de 5 intentos fallidos', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $attempt) {
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
    }

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
    expect(session('errors')->first('email'))->not->toBe(__('auth.failed'));
});

test('el usuario cierra sesión', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post('/logout')->assertRedirect('/');

    $this->assertGuest();
});

test('un usuario desactivado con la sesión abierta es expulsado en el siguiente request', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get('/dashboard')->assertOk();

    $user->forceFill(['deactivated_at' => now()])->save();

    $this->get('/dashboard')
        ->assertRedirect(route('login'))
        ->assertSessionHas('status', __('users.session_ended'));
    $this->assertGuest();
});

test('un usuario autenticado que entra al login es redirigido al dashboard', function () {
    $this->actingAs(User::factory()->create())
        ->get('/login')
        ->assertRedirect(route('dashboard'));
});

test('no hay registro público ni verificación de email ni autoborrado de cuenta', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', ['name' => 'X', 'email' => 'x@example.com', 'password' => 'password'])->assertNotFound();

    expect(Route::has('register'))->toBeFalse()
        ->and(Route::has('verification.notice'))->toBeFalse()
        ->and(Route::has('verification.verify'))->toBeFalse()
        ->and(Route::has('profile.destroy'))->toBeFalse();
});
