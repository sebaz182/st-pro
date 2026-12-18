<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\User;

/**
 * Configuración > Taller: settings.workshop. Registered for App\Support\WorkshopSettings.
 */
class WorkshopSettingsPolicy
{
    public function view(User $actor): bool
    {
        return $actor->can(PermissionName::SettingsWorkshop);
    }

    public function update(User $actor): bool
    {
        return $actor->can(PermissionName::SettingsWorkshop);
    }
}
