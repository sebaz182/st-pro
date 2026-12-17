<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\User;

/**
 * Devices of the clients (docs/proyecto.md 2.2): they use the permissions of
 * the work orders. There is no delete: a device with history is never removed.
 */
class DevicePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(PermissionName::WorkOrdersView);
    }

    public function view(User $actor): bool
    {
        return $actor->can(PermissionName::WorkOrdersView);
    }

    public function create(User $actor): bool
    {
        return $actor->can(PermissionName::WorkOrdersCreate);
    }

    public function update(User $actor): bool
    {
        return $actor->can(PermissionName::WorkOrdersUpdate);
    }
}
