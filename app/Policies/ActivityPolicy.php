<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\User;

/**
 * Authorization for the activity log (Spatie\Activitylog\Models\Activity).
 * The log is insert-only: there are no update or delete abilities.
 */
class ActivityPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(PermissionName::ActivityView);
    }
}
