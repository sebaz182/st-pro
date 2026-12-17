<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Authorization for user administration. Always checks permissions, never
 * role names. Anti-escalation: actions on another user require that user's
 * permissions to be a subset of the actor's (docs/modulos/seguridad.md, rule 8).
 */
class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(PermissionName::UsersView);
    }

    public function create(User $actor): bool
    {
        return $actor->can(PermissionName::UsersCreate);
    }

    /**
     * Assign roles to users (create or update). Which roles may be granted is
     * validated in the Form Requests (subset rule).
     */
    public function assignRoles(User $actor): bool
    {
        return $actor->can(PermissionName::RolesAssign);
    }

    public function update(User $actor, User $user): Response
    {
        if (! $actor->can(PermissionName::UsersUpdate)) {
            return Response::deny();
        }

        return $this->ensureSubset($actor, $user);
    }

    /**
     * Change another user's email (rule 13): users.change_email on top of
     * users.update (subset rule). Nobody changes their own email: the Form
     * Request answers that with a validation error, not a 403.
     */
    public function changeEmail(User $actor, User $user): Response
    {
        if (! $actor->can(PermissionName::UsersChangeEmail)) {
            return Response::deny();
        }

        return $this->update($actor, $user);
    }

    public function deactivate(User $actor, User $user): Response
    {
        if (! $actor->can(PermissionName::UsersDeactivate)) {
            return Response::deny();
        }

        if ($actor->is($user)) {
            return Response::deny(__('users.policy.self'));
        }

        if ($user->isInactive()) {
            return Response::deny(__('users.policy.already_inactive'));
        }

        return $this->ensureSubset($actor, $user);
    }

    public function activate(User $actor, User $user): Response
    {
        if (! $actor->can(PermissionName::UsersDeactivate)) {
            return Response::deny();
        }

        if ($actor->is($user)) {
            return Response::deny(__('users.policy.self'));
        }

        if (! $user->isInactive()) {
            return Response::deny(__('users.policy.not_inactive'));
        }

        return $this->ensureSubset($actor, $user);
    }

    public function resendInvitation(User $actor, User $user): Response
    {
        if (! $actor->can(PermissionName::UsersCreate)) {
            return Response::deny();
        }

        if (! $user->isPending()) {
            return Response::deny(__('users.policy.not_pending'));
        }

        return $this->ensureSubset($actor, $user);
    }

    public function sendPasswordReset(User $actor, User $user): Response
    {
        if (! $actor->can(PermissionName::UsersUpdate)) {
            return Response::deny();
        }

        if (! $user->isActive()) {
            return Response::deny(__('users.policy.not_active'));
        }

        return $this->ensureSubset($actor, $user);
    }

    /**
     * Hard delete: only users with a pending invitation.
     */
    public function delete(User $actor, User $user): Response
    {
        if (! $actor->can(PermissionName::UsersDelete)) {
            return Response::deny();
        }

        if ($actor->is($user)) {
            return Response::deny(__('users.policy.self'));
        }

        if (! $user->isPending()) {
            return Response::deny(__('users.policy.not_pending'));
        }

        return $this->ensureSubset($actor, $user);
    }

    private function ensureSubset(User $actor, User $user): Response
    {
        return $actor->hasAllPermissionsOf($user)
            ? Response::allow()
            : Response::deny(__('users.policy.not_subset'));
    }
}
