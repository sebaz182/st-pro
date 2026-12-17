<?php

namespace App\Actions\Security;

use App\Enums\ActivityEvent;
use App\Enums\UserUpdateOutcome;
use App\Models\User;
use App\Notifications\EmailChangedNotification;
use App\Support\SecurityActivity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Update a user's data and, optionally, roles. Changing the email deletes
 * the pending invitation and reset tokens. Then:
 * - a pending user gets a new invitation (rule 10);
 * - an active user has every session closed, "remember me" invalidated and a
 *   notice sent to the PREVIOUS address (rule 13).
 *
 * Nobody changes their own email (rule 13): UpdateUserRequest rejects it,
 * and this action refuses it too for any other caller. Changing another
 * user's email requires users.change_email (UserPolicy::changeEmail).
 * Independent of the HTTP request (mobile app ready).
 */
class UpdateUser
{
    public function __construct(private SyncUserRoles $syncUserRoles) {}

    /**
     * @param  array{name: string, email: string, is_technician?: bool}  $data
     * @param  list<int>|null  $roleIds  null = do not touch roles
     *
     * @throws ValidationException when the actor tries to change their own email
     */
    public function handle(User $actor, User $user, array $data, ?array $roleIds = null): UserUpdateOutcome
    {
        if ($actor->is($user) && Str::lower($data['email']) !== Str::lower((string) $user->email)) {
            throw ValidationException::withMessages(['email' => __('users.validation.cannot_change_own_email')]);
        }

        return DB::transaction(function () use ($actor, $user, $data, $roleIds) {
            $oldEmail = $user->email;
            $emailChanged = $oldEmail !== $data['email'];
            $resendInvitation = $user->isPending() && $emailChanged;
            $secureAccount = $user->isActive() && $emailChanged;

            // Invitation and reset tokens are keyed by the old email: delete them
            // before the change, so no link sent to the old address keeps working.
            if ($emailChanged) {
                $user->deleteAuthTokens();
            }

            $user->fill([
                'name' => $data['name'],
                'email' => $data['email'],
            ]);

            if ($secureAccount) {
                $user->forceFill(['remember_token' => Str::random(60)]);
            }

            // Whether the user can be assigned as technician, only when sent.
            if (array_key_exists('is_technician', $data)) {
                $user->forceFill(['is_technician' => (bool) $data['is_technician']]);
            }

            $user->save();

            if ($roleIds !== null) {
                $this->syncUserRoles->handle($actor, $user, $roleIds);
            }

            if ($resendInvitation) {
                $user->sendInvitation();
                SecurityActivity::log(ActivityEvent::InvitationSent, $user, [], $actor);

                return UserUpdateOutcome::InvitationSent;
            }

            if ($secureAccount) {
                $this->secureAccount($actor, $user, $oldEmail);

                return UserUpdateOutcome::EmailChanged;
            }

            return UserUpdateOutcome::Updated;
        });
    }

    /**
     * Close every session of the user and warn the previous address (queued,
     * sent after the transaction commits; it carries no link nor token).
     */
    private function secureAccount(User $actor, User $user, string $oldEmail): void
    {
        DB::table(config('session.table', 'sessions'))
            ->where('user_id', $user->getKey())
            ->delete();

        Notification::route('mail', $oldEmail)->notify(
            new EmailChangedNotification($user->name, $user->email, CarbonImmutable::now()),
        );

        SecurityActivity::log(ActivityEvent::EmailChanged, $user, [
            'old' => ['email' => $oldEmail],
            'attributes' => ['email' => $user->email],
        ], $actor);
    }
}
