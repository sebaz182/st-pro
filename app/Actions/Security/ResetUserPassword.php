<?php

namespace App\Actions\Security;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Complete a password reset from the emailed link (docs/modulos/seguridad.md,
 * rules 3 and 12):
 * - only active users: pending users activate through their invitation and
 *   inactive users cannot regain access with a leftover token;
 * - an unknown email gets the same answer as an invalid token, so the form
 *   cannot be used to find out which accounts exist;
 * - the new password closes every open session and invalidates "remember me".
 */
class ResetUserPassword
{
    /**
     * @return string the broker status (Password::PasswordReset on success)
     */
    public function handle(string $email, string $token, #[\SensitiveParameter] string $password): string
    {
        $status = Password::broker('users')->reset(
            [
                'email' => Str::lower(trim($email)),
                'token' => $token,
                'password' => $password,
                // Closures are applied to the user lookup query.
                'status' => fn (Builder $query) => $query->active(),
            ],
            function (User $user, string $password) {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                DB::table(config('session.table', 'sessions'))->where('user_id', $user->getKey())->delete();

                event(new PasswordReset($user));
            },
        );

        return $status === Password::InvalidUser ? Password::InvalidToken : $status;
    }
}
