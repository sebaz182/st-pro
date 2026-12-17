<?php

namespace App\Actions\Security;

use App\Enums\ActivityEvent;
use App\Models\User;
use App\Support\SecurityActivity;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * The authenticated user changes their own password (settings). Every other
 * session of the user is closed and "remember me" is invalidated everywhere,
 * while the current session stays signed in: its session id is regenerated and,
 * if it was remembered, it gets a new "remember me" cookie.
 */
class UpdateOwnPassword
{
    public function handle(User $user, #[\SensitiveParameter] string $password, Session $session): void
    {
        /** @var SessionGuard $guard */
        $guard = Auth::guard('web');

        DB::transaction(function () use ($user, $password, $guard) {
            $user->forceFill([
                'password' => Hash::make($password),
                'remember_token' => Str::random(60),
            ])->save();

            // Re-queues the "remember me" cookie of this device (only if it had
            // one) with the new token, so the current device is not signed out.
            $guard->logoutOtherDevices($password);

            SecurityActivity::log(ActivityEvent::PasswordChanged, $user, [], $user);
        });

        // New id for the current session (the old one is destroyed), then
        // every other session of the user is closed.
        $session->regenerate(destroy: true);

        DB::table(config('session.table', 'sessions'))
            ->where('user_id', $user->getKey())
            ->where('id', '!=', $session->getId())
            ->delete();
    }
}
