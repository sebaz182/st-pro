<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\User;

/**
 * Business data, logo, colors and themes: settings.business.
 */
class BusinessProfilePolicy
{
    public function view(User $actor): bool
    {
        return $actor->can(PermissionName::SettingsBusiness);
    }

    public function update(User $actor): bool
    {
        return $actor->can(PermissionName::SettingsBusiness);
    }
}
