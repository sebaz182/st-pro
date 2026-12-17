<?php

namespace App\Actions\Security;

use App\Enums\ActivityEvent;
use App\Models\Role;
use App\Models\User;
use App\Support\SecurityActivity;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Replace a user's roles, keeping at least one active administrator (rule 5)
 * and logging the change (before -> after). Which roles the actor may grant
 * is validated before (Form Requests); this action enforces the invariants.
 */
class SyncUserRoles
{
    /**
     * @param  list<int>  $roleIds
     *
     * @throws ValidationException
     */
    public function handle(User $actor, User $user, array $roleIds): void
    {
        DB::transaction(function () use ($actor, $user, $roleIds) {
            $before = $user->roles()->pluck('name')->sort()->values()->all();

            $adminRoleId = Role::query()->admin()->value('id');
            $removesAdmin = $adminRoleId !== null
                && ! in_array($adminRoleId, $roleIds, true)
                && $user->roles()->whereKey($adminRoleId)->exists();

            if ($removesAdmin && $user->isLastActiveAdmin()) {
                throw ValidationException::withMessages([
                    'roles' => __('users.validation.last_admin_roles'),
                ]);
            }

            $user->syncRoles($roleIds);
            $user->unsetRelation('roles');

            $after = $user->roles()->pluck('name')->sort()->values()->all();

            if ($before !== $after) {
                SecurityActivity::log(ActivityEvent::RolesChanged, $user, [
                    'old' => ['roles' => $before],
                    'attributes' => ['roles' => $after],
                ], $actor);
            }
        });
    }
}
