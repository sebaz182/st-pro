<?php

namespace App\Actions\Security;

use App\Models\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Delete a role without users (rule 7). The check is repeated here, with a
 * lock on the role row, so it also holds when called outside the web form.
 */
class DeleteRole
{
    /**
     * @throws ValidationException
     */
    public function handle(Role $role): void
    {
        DB::transaction(function () use ($role) {
            Role::query()->whereKey($role->getKey())->lockForUpdate()->first();

            if ($role->users()->exists()) {
                throw ValidationException::withMessages(['role' => __('roles.validation.has_users')]);
            }

            $role->delete();
        });
    }
}
