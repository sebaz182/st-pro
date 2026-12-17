<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Authorization for roles. System roles (is_system) are read-only.
 * Which permissions may be granted is validated in the Form Requests.
 */
class RolePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(PermissionName::RolesView);
    }

    public function create(User $actor): bool
    {
        return $actor->can(PermissionName::RolesCreate);
    }

    public function update(User $actor, Role $role): Response
    {
        if (! $actor->can(PermissionName::RolesUpdate)) {
            return Response::deny();
        }

        return $role->is_system ? Response::deny(__('roles.policy.system')) : Response::allow();
    }

    public function delete(User $actor, Role $role): Response
    {
        if (! $actor->can(PermissionName::RolesDelete)) {
            return Response::deny();
        }

        return $role->is_system ? Response::deny(__('roles.policy.system')) : Response::allow();
    }
}
