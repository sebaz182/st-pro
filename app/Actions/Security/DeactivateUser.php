<?php

namespace App\Actions\Security;

use App\Enums\ActivityEvent;
use App\Models\User;
use App\Support\SecurityActivity;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deactivate a user (rule 1): closes sessions, invalidates "remember me" and
 * deletes pending tokens. Never the last active administrator (rule 5),
 * checked with a row lock inside the transaction.
 */
class DeactivateUser
{
    /**
     * @throws ValidationException
     */
    public function handle(User $actor, User $user): void
    {
        DB::transaction(function () use ($actor, $user) {
            if ($user->isLastActiveAdmin()) {
                throw ValidationException::withMessages([
                    'user' => __('users.validation.last_admin_deactivate'),
                ]);
            }

            $user->deactivate();

            SecurityActivity::log(ActivityEvent::Deactivated, $user, [
                'old' => ['deactivated_at' => null],
                'attributes' => ['deactivated_at' => $user->deactivated_at->toIso8601String()],
            ], $actor);
        });
    }
}
