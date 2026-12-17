<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Creates (or updates) the administrator the browser smoke test logs in with
 * (tests/Browser/smoke.mjs), from config('auth.browser_test_user')
 * (BROWSER_TEST_USER_EMAIL, BROWSER_TEST_USER_PASSWORD).
 *
 * Only for the local and testing environments: it does nothing anywhere
 * else, so it can never create a known password in production. It is not
 * called by DatabaseSeeder; run it explicitly:
 *
 *     php artisan db:seed --class=BrowserTestUserSeeder
 */
class BrowserTestUserSeeder extends Seeder
{
    public const ENVIRONMENTS = ['local', 'testing'];

    public function run(): void
    {
        if (! app()->environment(self::ENVIRONMENTS)) {
            $this->command?->warn('BrowserTestUserSeeder solo corre en los entornos local y testing; no se hizo nada.');

            return;
        }

        $config = config('auth.browser_test_user');
        $email = Str::lower(trim((string) ($config['email'] ?? '')));
        $password = (string) ($config['password'] ?? '');

        if ($email === '' || $password === '') {
            throw new RuntimeException(
                'Faltan las credenciales del usuario de pruebas de navegador. '
                .'Definí BROWSER_TEST_USER_EMAIL y BROWSER_TEST_USER_PASSWORD y volvé a correr el seeder.'
            );
        }

        $role = Role::findByKey(PermissionSeeder::ADMIN_ROLE, PermissionSeeder::GUARD);

        if ($role === null) {
            throw new RuntimeException('No existe el rol Administrador. Corré PermissionSeeder antes que BrowserTestUserSeeder.');
        }

        $user = User::query()->firstOrCreate(['email' => $email], ['name' => $config['name'] ?: 'QA navegador']);

        $user->forceFill([
            'password' => Hash::make($password),
            'email_verified_at' => $user->email_verified_at ?? now(),
            'deactivated_at' => null,
        ])->save();

        if (! $user->hasRole($role)) {
            $user->assignRole($role);
        }

        $this->command?->info("Usuario de pruebas de navegador {$email} listo (rol Administrador).");
    }
}
