<?php

namespace App\Actions\Security;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Models\Role;
use App\Models\User;
use App\Support\SecurityActivity;
use Illuminate\Support\Facades\DB;

/**
 * Create or update a (non-system) role and sync its permissions, logging the
 * permission change (before -> after). Which permissions the actor may grant
 * and the is_system rule are enforced by the Form Request and the Policy.
 */
class SaveRole
{
    /**
     * @param  list<string>  $permissions
     */
    public function handle(User $actor, ?Role $role, string $name, array $permissions): Role
    {
        return DB::transaction(function () use ($actor, $role, $name, $permissions) {
            $before = $role?->permissions()->pluck('name')->sort()->values()->all() ?? [];

            if ($role === null) {
                $role = Role::create(['name' => $name, 'guard_name' => 'web']);
            } else {
                $role->fill(['name' => $name])->save();
            }

            // The screen hides the permissions of a module that is off: the role keeps them,
            // so switching the module back on restores what each role could do.
            $hidden = array_values(array_diff($before, array_map(fn (PermissionName $permission) => $permission->value, PermissionName::visible())));
            $permissions = array_values(array_unique([...$permissions, ...$hidden]));

            $role->syncPermissions($permissions);

            $after = collect($permissions)->unique()->sort()->values()->all();

            if ($before !== $after) {
                SecurityActivity::log(ActivityEvent::PermissionsChanged, $role, [
                    'old' => ['permissions' => $before],
                    'attributes' => ['permissions' => $after],
                ], $actor);
            }

            return $role;
        });
    }
}
