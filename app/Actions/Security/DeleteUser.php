<?php

namespace App\Actions\Security;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Hard delete of a pending user (rule 9; the Policy enforces "pending only").
 * A pending user is never an active administrator, so the last-admin rule
 * cannot apply. The model "deleted" activity entry keeps name and email.
 */
class DeleteUser
{
    public function handle(User $user): void
    {
        DB::transaction(function () use ($user) {
            $user->deleteAuthTokens();
            $user->delete();
        });
    }
}
