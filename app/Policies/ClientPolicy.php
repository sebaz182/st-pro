<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\User;

/**
 * Authorization for clients (docs/proyecto.md 2.2). Permissions only.
 */
class ClientPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(PermissionName::ClientsView);
    }

    public function view(User $actor): bool
    {
        return $actor->can(PermissionName::ClientsView);
    }

    public function create(User $actor): bool
    {
        return $actor->can(PermissionName::ClientsCreate);
    }

    public function update(User $actor): bool
    {
        return $actor->can(PermissionName::ClientsUpdate);
    }

    public function delete(User $actor): bool
    {
        return $actor->can(PermissionName::ClientsDelete);
    }

    public function history(User $actor): bool
    {
        return $actor->can(PermissionName::ClientsHistory);
    }
}
