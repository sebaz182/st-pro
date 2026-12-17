<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\User;

/**
 * Switching modules on and off (docs/proyecto.md 1.6): settings.modules.
 * Registered for the App\Enums\Module enum.
 */
class ModulePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(PermissionName::SettingsModules);
    }

    public function update(User $actor): bool
    {
        return $actor->can(PermissionName::SettingsModules);
    }
}
