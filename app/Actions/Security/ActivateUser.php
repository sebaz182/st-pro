<?php

namespace App\Actions\Security;

use App\Enums\ActivityEvent;
use App\Models\User;
use App\Support\SecurityActivity;
use Illuminate\Support\Facades\DB;

/**
 * Reactivate a deactivated user. A user deactivated while pending goes back
 * to pending: since deactivating deleted their invitation, a new one is sent
 * automatically (logged as invitation_resent).
 */
class ActivateUser
{
    public function __construct(private ResendUserInvitation $resendInvitation) {}

    /**
     * @return bool Whether a new invitation was sent (the user is pending).
     */
    public function handle(User $actor, User $user): bool
    {
        return DB::transaction(function () use ($actor, $user) {
            $previous = $user->deactivated_at?->toIso8601String();

            $user->activate();

            SecurityActivity::log(ActivityEvent::Activated, $user, [
                'old' => ['deactivated_at' => $previous],
                'attributes' => ['deactivated_at' => null],
            ], $actor);

            if (! $user->isPending()) {
                return false;
            }

            $this->resendInvitation->handle($actor, $user);

            return true;
        });
    }
}
