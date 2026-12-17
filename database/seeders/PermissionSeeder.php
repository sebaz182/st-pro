<?php

namespace Database\Seeders;

use App\Enums\DefaultRole;
use App\Enums\PermissionName;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates the permissions (App\Enums\PermissionName) and the system
 * administrator role (key "admin") with every permission. Idempotent: it
 * runs on every deploy. The role is found by its key, so a renamed role is
 * never duplicated.
 *
 * It runs in almost every feature test (seedPermissions()), so it uses a
 * fixed number of queries: one bulk insert of the missing permissions and
 * one insert of the missing rows of the admin pivot, instead of one firstOrCreate per
 * permission. Spatie events are disabled (config permission.events_enabled)
 * and the permission cache is flushed at the end, so the result is the
 * same as creating them one by one.
 */
class PermissionSeeder extends Seeder
{
    public const GUARD = 'web';

    public const ADMIN_ROLE = Role::ADMIN;

    public function run(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        $names = PermissionName::values();
        $existing = Permission::query()->where('guard_name', self::GUARD)->whereIn('name', $names)->pluck('name')->all();
        $missing = array_values(array_diff($names, $existing));

        if ($missing !== []) {
            $now = now();
            Permission::query()->insert(array_map(fn (string $name) => [
                'name' => $name,
                'guard_name' => self::GUARD,
                'created_at' => $now,
                'updated_at' => $now,
            ], $missing));
        }

        $admin = Role::findByKey(self::ADMIN_ROLE, self::GUARD)
            ?? new Role(['name' => DefaultRole::Admin->defaultName(), 'guard_name' => self::GUARD]);
        $admin->forceFill(['key' => self::ADMIN_ROLE, 'is_system' => true])->save();
        $this->grantExactly($admin, Permission::query()->where('guard_name', self::GUARD)->whereIn('name', $names)->pluck('id')->all());

        $registrar->forgetCachedPermissions();
    }

    /**
     * The role ends with exactly these permissions: removes the others and
     * adds the missing ones in a single insert (BelongsToMany::sync() inserts
     * one row per permission).
     *
     * @param  list<int>  $permissionIds
     */
    private function grantExactly(Role $role, array $permissionIds): void
    {
        $table = config('permission.table_names.role_has_permissions');
        $roleKey = config('permission.column_names.role_pivot_key') ?? 'role_id';
        $permissionKey = config('permission.column_names.permission_pivot_key') ?? 'permission_id';

        DB::table($table)->where($roleKey, $role->getKey())->whereNotIn($permissionKey, $permissionIds)->delete();

        $current = DB::table($table)->where($roleKey, $role->getKey())->pluck($permissionKey)->map(fn ($id) => (int) $id)->all();
        $missing = array_values(array_diff($permissionIds, $current));

        if ($missing !== []) {
            DB::table($table)->insert(array_map(fn (int $id) => [$roleKey => $role->getKey(), $permissionKey => $id], $missing));
        }

        $role->unsetRelation('permissions');
    }
}
