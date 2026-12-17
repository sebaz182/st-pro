<?php

use App\Models\User;
use Database\Seeders\BrowserTestUserSeeder;
use Illuminate\Support\Facades\Hash;

/*
 * User of the browser smoke test (tests/Browser/smoke.mjs). Only created in
 * the local and testing environments, never in production.
 */

beforeEach(function () {
    seedPermissions();
    config(['auth.browser_test_user' => ['name' => 'QA navegador', 'email' => ' QA@Local.Test ', 'password' => 'Clave-de-QA-1']]);
});

test('en testing crea un admin activo con el email verificado y la contraseña configurada', function () {
    $this->seed(BrowserTestUserSeeder::class);

    $user = User::query()->where('email', 'qa@local.test')->sole();
    expect($user->name)->toBe('QA navegador')
        ->and($user->isActive())->toBeTrue()
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(Hash::check('Clave-de-QA-1', $user->password))->toBeTrue()
        ->and($user->hasRole(adminRole()))->toBeTrue();
});

test('es idempotente y reactiva al usuario con la contraseña configurada', function () {
    $this->seed(BrowserTestUserSeeder::class);
    User::query()->where('email', 'qa@local.test')->update(['deactivated_at' => now(), 'password' => Hash::make('otra')]);

    $this->seed(BrowserTestUserSeeder::class);

    $user = User::query()->where('email', 'qa@local.test')->sole();
    expect(User::query()->where('email', 'qa@local.test')->count())->toBe(1)
        ->and($user->isActive())->toBeTrue()
        ->and(Hash::check('Clave-de-QA-1', $user->password))->toBeTrue()
        ->and($user->roles()->count())->toBe(1);
});

test('en producción no hace nada', function () {
    $this->app->detectEnvironment(fn () => 'production');

    try {
        // Directly: "db:seed" would ask for confirmation in production.
        app(BrowserTestUserSeeder::class)->run();
    } finally {
        $this->app->detectEnvironment(fn () => 'testing');
    }

    expect(User::query()->where('email', 'qa@local.test')->exists())->toBeFalse();
});

test('sin credenciales falla con un mensaje claro', function () {
    config(['auth.browser_test_user.password' => null]);

    expect(fn () => $this->seed(BrowserTestUserSeeder::class))
        ->toThrow(RuntimeException::class, 'BROWSER_TEST_USER_PASSWORD');
});

test('DatabaseSeeder no lo llama', function () {
    expect(file_get_contents(database_path('seeders/DatabaseSeeder.php')))->not->toContain('BrowserTestUserSeeder');
});
