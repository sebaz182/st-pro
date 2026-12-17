<?php

namespace App\Actions\Security;

use App\Enums\ActivityEvent;
use App\Models\User;
use App\Support\SecurityActivity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Accept an invitation: sets the password, verifies the email, regenerates
 * remember_token and consumes the token. Only pending users can accept.
 */
class AcceptUserInvitation
{
    /**
     * The pending user owning a valid (existing, not expired) invitation token.
     */
    public function findInvitedUser(string $email, string $token): ?User
    {
        $email = Str::lower(trim($email));

        if ($email === '' || $token === '') {
            return null;
        }

        $user = User::query()->pending()->where('email', $email)->first();

        if ($user === null || ! Password::broker('invitations')->tokenExists($user, $token)) {
            return null;
        }

        return $user;
    }

    /**
     * @throws ValidationException
     */
    public function handle(string $email, string $token, string $password): User
    {
        return DB::transaction(function () use ($email, $token, $password) {
            $user = $this->findInvitedUser($email, $token);

            if ($user === null) {
                throw ValidationException::withMessages(['email' => __('invitations.invalid')]);
            }

            $status = Password::broker('invitations')->reset(
                ['email' => $user->email, 'token' => $token, 'password' => $password],
                function (User $user, string $password) {
                    $user->forceFill([
                        'password' => Hash::make($password),
                        'email_verified_at' => $user->email_verified_at ?? now(),
                        'remember_token' => Str::random(60),
                    ])->save();
                },
            );

            if ($status !== Password::PasswordReset) {
                throw ValidationException::withMessages(['email' => __('invitations.invalid')]);
            }

            SecurityActivity::log(ActivityEvent::InvitationAccepted, $user, [], $user);

            return $user;
        });
    }
}
