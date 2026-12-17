<?php

namespace App\Actions\Security;

use App\Enums\ActivityEvent;
use App\Models\User;
use App\Support\SecurityActivity;
use Illuminate\Support\Facades\Password;

/**
 * Send a password reset link to an active user from the administration
 * (rule 12). Uses the normal reset broker, so its throttle also applies.
 */
class SendUserPasswordReset
{
    /**
     * @return bool false when the broker throttled the request
     */
    public function handle(User $actor, User $user): bool
    {
        $status = Password::broker('users')->sendResetLink(['email' => $user->email]);

        if ($status !== Password::ResetLinkSent) {
            return false;
        }

        SecurityActivity::log(ActivityEvent::PasswordResetSent, $user, [], $actor);

        return true;
    }
}
