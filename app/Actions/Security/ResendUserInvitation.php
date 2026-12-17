<?php

namespace App\Actions\Security;

use App\Enums\ActivityEvent;
use App\Models\User;
use App\Support\SecurityActivity;
use Illuminate\Support\Facades\DB;

/**
 * Resend the invitation to a pending user: the previous token is replaced.
 */
class ResendUserInvitation
{
    public function handle(User $actor, User $user): void
    {
        DB::transaction(function () use ($actor, $user) {
            $user->sendInvitation();

            SecurityActivity::log(ActivityEvent::InvitationResent, $user, [], $actor);
        });
    }
}
