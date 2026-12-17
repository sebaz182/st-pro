<?php

use App\Enums\PermissionName;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Feature tests run against the MySQL database "st_pro_test"
| (phpunit.xml), each one inside a transaction (RefreshDatabase).
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

// TEMPORARY: the clients/* Vue pages are built by frontend-ux after the
// backend. Remove this line once resources/js/pages/clients exists.
pest()->beforeEach(fn () => config(['inertia.testing.ensure_pages_exist' => false]))->in('Feature/Clients');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

/**
 * Permissions (PermissionName) and the system administrator role.
 *
 * Runs the seeder directly instead of test()->seed(), which goes through the
 * db:seed Artisan command (about 15 ms more in each of the many tests that
 * call it). Same result: PermissionSeeder does not use $this->command.
 */
function seedPermissions(): void
{
    app(PermissionSeeder::class)->run();
}

/**
 * A user (new or the given one) with a fresh role holding exactly these permissions.
 *
 * @param  list<PermissionName>  $permissions
 */
function userWithPermissions(array $permissions, ?User $user = null): User
{
    $user ??= User::factory()->create();

    if ($permissions === []) {
        return $user;
    }

    return $user->assignRole(roleWithPermissions($permissions));
}

/**
 * A user with every permission except the given ones.
 */
function userWithAllPermissionsExcept(PermissionName ...$except): User
{
    $permissions = array_values(array_filter(
        PermissionName::cases(),
        fn (PermissionName $permission) => ! in_array($permission, $except, true),
    ));

    return userWithPermissions($permissions);
}

/**
 * A non-system role with exactly these permissions.
 *
 * @param  list<PermissionName>  $permissions
 */
function roleWithPermissions(array $permissions, ?string $name = null): Role
{
    $role = Role::create(['name' => $name ?? 'rol-'.Str::lower(Str::random(10)), 'guard_name' => 'web']);
    $names = array_values(array_unique(array_map(fn (PermissionName $permission) => $permission->value, $permissions)));

    // One insert instead of Spatie's one row per permission (it runs in
    // almost every test). Same result as $role->syncPermissions($names).
    $ids = Permission::query()->where('guard_name', 'web')->whereIn('name', $names)->pluck('id');

    if ($ids->count() !== count($names)) {
        throw new RuntimeException('Permisos inexistentes (¿falta seedPermissions()?): '.implode(', ', $names));
    }

    if ($ids->isNotEmpty()) {
        DB::table(config('permission.table_names.role_has_permissions'))
            ->insert($ids->map(fn (int $id) => ['role_id' => $role->id, 'permission_id' => $id])->all());
    }

    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $role;
}

function adminRole(): Role
{
    return Role::query()->admin()->firstOrFail();
}

/**
 * An open session row (database session driver) of the given user.
 */
function insertSession(string $id, User $user): void
{
    DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
}

function invitationTokenExists(User $user): bool
{
    return DB::table('user_invitation_tokens')->where('email', $user->email)->exists();
}
