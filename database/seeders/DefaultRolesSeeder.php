<?php

namespace Database\Seeders;

use App\Enums\DefaultRole;
use App\Enums\PermissionName;
use App\Models\Role;
use Illuminate\Database\Seeder;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Default roles of every installation (docs/proyecto.md section 2.1), found
 * by their stable key (roles.key):
 *
 * - Administrador (admin, system role): created and kept with every
 *   permission by PermissionSeeder, which must run before this seeder.
 * - Recepción (reception) and Técnico (technician): not system roles, the
 *   administrator can edit them. They are created with the permissions whose
 *   PermissionName::defaultRoles() include them.
 *
 * Idempotent: an existing role is never modified (neither its name nor the
 * permissions an administrator changed). Permissions added later reach the
 * existing roles through the migration of each module.
 */
class DefaultRolesSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (DefaultRole::cases() as $default) {
            if ($default->isSystem()) {
                continue;
            }

            if (Role::findByKey($default, PermissionSeeder::GUARD) !== null) {
                $this->command?->info("El rol {$default->defaultName()} ya existe; no se modifica.");

                continue;
            }

            $values = array_map(fn (PermissionName $permission) => $permission->value, PermissionName::forDefaultRole($default));
            $this->ensurePermissionsExist($values);

            $role = new Role(['name' => $this->availableName($default), 'guard_name' => PermissionSeeder::GUARD]);
            $role->forceFill(['key' => $default->value, 'is_system' => false])->save();
            $role->syncPermissions($values);

            $this->command?->info("Rol {$role->name} creado.");
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * The default name, or "<name> (2)", "<name> (3)"... when a role created
     * from the interface already uses it (role names are unique per guard).
     */
    private function availableName(DefaultRole $default): string
    {
        $base = $default->defaultName();
        $name = $base;

        for ($i = 2; Role::query()->where('name', $name)->where('guard_name', PermissionSeeder::GUARD)->exists(); $i++) {
            $name = "{$base} ({$i})";
        }

        return $name;
    }

    /**
     * @param  list<string>  $names
     */
    private function ensurePermissionsExist(array $names): void
    {
        $found = Permission::query()
            ->where('guard_name', PermissionSeeder::GUARD)
            ->whereIn('name', $names)
            ->count();

        if ($found !== count($names)) {
            throw new RuntimeException('Faltan permisos. Corré PermissionSeeder antes que DefaultRolesSeeder.');
        }
    }
}
