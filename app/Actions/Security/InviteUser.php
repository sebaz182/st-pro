<?php

namespace App\Actions\Security;

use App\Enums\ActivityEvent;
use App\Models\User;
use App\Support\SecurityActivity;
use Illuminate\Support\Facades\DB;

/**
 * Create a pending user (no password), assign roles and send the invitation
 * link (docs/proyecto.md section 3). The notification is queued
 * after the transaction commits.
 */
class InviteUser
{
    public function __construct(private SyncUserRoles $syncUserRoles) {}

    /**
     * @param  array{name: string, email: string, is_technician?: bool}  $data
     * @param  list<int>  $roleIds
     */
    public function handle(User $actor, array $data, array $roleIds = []): User
    {
        return DB::transaction(function () use ($actor, $data, $roleIds) {
            $user = new User([
                'name' => $data['name'],
                'email' => $data['email'],
            ]);
            $user->forceFill(['is_technician' => (bool) ($data['is_technician'] ?? false)]);
            $user->save();

            if ($roleIds !== []) {
                $this->syncUserRoles->handle($actor, $user, $roleIds);
            }

            $user->sendInvitation();
            SecurityActivity::log(ActivityEvent::InvitationSent, $user, [], $actor);

            return $user;
        });
    }
}
