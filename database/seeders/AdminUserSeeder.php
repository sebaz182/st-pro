<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Creates the initial administrator from config('auth.initial_admin')
 * (INITIAL_ADMIN_NAME, INITIAL_ADMIN_EMAIL, INITIAL_ADMIN_PASSWORD).
 *
 * Idempotent: it never overwrites an existing password.
 * - With a password (local): sets it and marks the email as verified.
 * - Without a password (production): the user stays pending and gets an invitation.
 */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $config = config('auth.initial_admin');

        $email = Str::lower(trim((string) ($config['email'] ?? '')));

        if ($email === '') {
            throw new RuntimeException(
                'Falta el email del administrador inicial. Definí INITIAL_ADMIN_EMAIL en el archivo .env '
                .'(y opcionalmente INITIAL_ADMIN_NAME e INITIAL_ADMIN_PASSWORD) y volvé a correr los seeders.'
            );
        }

        $role = Role::findByKey(PermissionSeeder::ADMIN_ROLE, PermissionSeeder::GUARD);

        if ($role === null) {
            throw new RuntimeException(
                'No existe el rol Administrador. Corré PermissionSeeder antes que AdminUserSeeder.'
            );
        }

        $user = User::firstOrCreate(
            ['email' => $email],
            ['name' => $config['name'] ?: 'Administrador'],
        );

        if (! $user->hasRole($role)) {
            $user->assignRole($role);
        }

        $password = $config['password'] ?? null;

        if ($user->password !== null) {
            $this->command?->info("El administrador {$email} ya tiene contraseña; no se modifica.");

            return;
        }

        if ($password !== null && $password !== '') {
            $user->forceFill([
                'password' => Hash::make($password),
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();

            $this->command?->info("Administrador {$email} listo con la contraseña de INITIAL_ADMIN_PASSWORD.");

            return;
        }

        // Do not resend on every seed: only when there is no valid invitation.
        if ($user->hasValidInvitation()) {
            $this->command?->info("El administrador {$email} ya tiene una invitación vigente; no se reenvía.");

            return;
        }

        $user->sendInvitation();

        $this->command?->warn(
            "El administrador {$email} quedó pendiente (sin contraseña). "
            .'Se le envió una invitación para que elija su contraseña.'
        );
    }
}
