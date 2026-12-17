<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\User;

/**
 * Catalog of devices (types, brands, models, common faults), registered for
 * the four models: settings.workshop. quickCreate is the on the fly creation
 * of brands and models from the device form or the intake; options feeds the
 * selectors of those forms.
 */
class DeviceCatalogPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(PermissionName::SettingsWorkshop);
    }

    public function create(User $actor): bool
    {
        return $actor->can(PermissionName::SettingsWorkshop);
    }

    public function update(User $actor): bool
    {
        return $actor->can(PermissionName::SettingsWorkshop);
    }

    public function delete(User $actor): bool
    {
        return $actor->can(PermissionName::SettingsWorkshop);
    }

    public function quickCreate(User $actor): bool
    {
        return $actor->can(PermissionName::WorkOrdersCreate) || $actor->can(PermissionName::SettingsWorkshop);
    }

    public function options(User $actor): bool
    {
        return $actor->can(PermissionName::WorkOrdersCreate)
            || $actor->can(PermissionName::WorkOrdersUpdate)
            || $actor->can(PermissionName::SettingsWorkshop);
    }
}
