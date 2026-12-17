<?php

use App\Models\User;
use App\Notifications\UserInvitationNotification;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
});

function configureInitialAdmin(?string $email = 'admin@example.com', ?string $password = null, ?string $name = 'Administradora'): void
{
    config(['auth.initial_admin' => ['name' => $name, 'email' => $email, 'password' => $password]]);
}

test('con contraseña crea un administrador activo con el email verificado y no envía invitación', function () {
    seedPermissions();
    configureInitialAdmin(password: 'clave-inicial-1');

    $this->seed(AdminUserSeeder::class);

    $admin = User::query()->where('email', 'admin@example.com')->sole();
    expect($admin->name)->toBe('Administradora')
        ->and($admin->isActive())->toBeTrue()
        ->and(Hash::check('clave-inicial-1', $admin->password))->toBeTrue()
        ->and($admin->email_verified_at)->not->toBeNull()
        ->and($admin->hasRole(adminRole()))->toBeTrue();
    Notification::assertNothingSent();
});

test('sin contraseña deja al administrador pendiente y le envía la invitación una sola vez', function () {
    seedPermissions();
    configureInitialAdmin();

    $this->seed(AdminUserSeeder::class);
    $this->seed(AdminUserSeeder::class);

    $admin = User::query()->where('email', 'admin@example.com')->sole();
    expect($admin->isPending())->toBeTrue()
        ->and($admin->hasRole(adminRole()))->toBeTrue();
    Notification::assertSentToTimes($admin, UserInvitationNotification::class, 1);
});

test('sin contraseña reenvía la invitación si la anterior venció', function () {
    seedPermissions();
    configureInitialAdmin();
    $this->seed(AdminUserSeeder::class);

    $this->travel(config('auth.passwords.invitations.expire') + 1)->minutes();
    $this->seed(AdminUserSeeder::class);

    Notification::assertSentToTimes(User::query()->where('email', 'admin@example.com')->sole(), UserInvitationNotification::class, 2);
});

test('nunca pisa la contraseña de un usuario existente, pero le asegura el rol Administrador', function () {
    seedPermissions();
    $existing = User::factory()->create(['email' => 'admin@example.com', 'name' => 'Original']);
    configureInitialAdmin(password: 'otra-clave-1');

    $this->seed(AdminUserSeeder::class);

    $existing->refresh();
    expect(Hash::check('password', $existing->password))->toBeTrue()
        ->and(Hash::check('otra-clave-1', $existing->password))->toBeFalse()
        ->and($existing->name)->toBe('Original')
        ->and($existing->hasRole(adminRole()))->toBeTrue()
        ->and(User::query()->count())->toBe(1);
    Notification::assertNothingSent();
});

test('con contraseña activa a un administrador que había quedado pendiente', function () {
    seedPermissions();
    configureInitialAdmin();
    $this->seed(AdminUserSeeder::class);

    configureInitialAdmin(password: 'clave-inicial-1');
    $this->seed(AdminUserSeeder::class);

    $admin = User::query()->where('email', 'admin@example.com')->sole();
    expect($admin->isActive())->toBeTrue()
        ->and(Hash::check('clave-inicial-1', $admin->password))->toBeTrue();
});

test('normaliza el email a minúsculas y sin espacios', function () {
    seedPermissions();
    configureInitialAdmin(email: '  Admin@Example.COM ', password: 'clave-inicial-1');

    $this->seed(AdminUserSeeder::class);

    $this->assertDatabaseHas('users', ['email' => 'admin@example.com']);
});

test('falla con un mensaje claro si falta el email', function (?string $email) {
    seedPermissions();
    configureInitialAdmin(email: $email);

    expect(fn () => $this->seed(AdminUserSeeder::class))->toThrow(RuntimeException::class, 'INITIAL_ADMIN_EMAIL');
    expect(User::query()->count())->toBe(0);
})->with(['null' => [null], 'vacío' => [''], 'espacios' => ['   ']]);

test('falla con un mensaje claro si no se corrió el PermissionSeeder', function () {
    configureInitialAdmin(password: 'clave-inicial-1');

    expect(fn () => $this->seed(AdminUserSeeder::class))->toThrow(RuntimeException::class, 'PermissionSeeder');
    expect(User::query()->count())->toBe(0);
});

test('el DatabaseSeeder crea permisos y administrador inicial', function () {
    configureInitialAdmin(password: 'clave-inicial-1');

    $this->seed(DatabaseSeeder::class);

    expect(adminRole()->users()->count())->toBe(1)
        ->and(User::query()->sole()->email)->toBe('admin@example.com');
});
