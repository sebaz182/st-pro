<?php

namespace App\Actions\Security;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Models\Role;
use App\Models\User;
use App\Support\SecurityActivity;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Access recovery from the server console (`php artisan admin:recover`), for
 * when nobody can sign in as administrator. The user is reactivated, gets the
 * system administrator role (permissions and role are created if missing), loses their
 * password, sessions, "remember me" and pending tokens, and receives a new
 * invitation to choose a password. Logged as "access_recovered" without causer.
 */
class RecoverAdminAccess
{
    /**
     * @return array{reactivated: bool, admin_role_assigned: bool}
     */
    public function handle(User $user): array
    {
        $this->ensureAdminRole();

        return DB::transaction(function () use ($user) {
            $reactivated = $user->deactivated_at !== null;
            $role = $this->adminRole();
            $roleAssigned = ! $user->hasRole($role);

            if ($reactivated) {
                $user->activate();
            }

            if ($roleAssigned) {
                $user->assignRole($role);
            }

            // Back to pending: the old password (possibly known by someone
            // else) stops working and every signed in device is closed.
            $user->forceFill([
                'password' => null,
                'remember_token' => Str::random(60),
            ])->save();

            DB::table(config('session.table', 'sessions'))->where('user_id', $user->getKey())->delete();

            $user->deleteAuthTokens();
            $user->sendInvitation();

            SecurityActivity::log(ActivityEvent::AccessRecovered, $user, [
                'via' => 'console',
                'reactivated' => $reactivated,
                'admin_role_assigned' => $roleAssigned,
            ]);

            return ['reactivated' => $reactivated, 'admin_role_assigned' => $roleAssigned];
        });
    }

    /**
     * The permission list and the administrator role with every permission. The
     * seeder is idempotent; it only runs when something is missing.
     */
    private function ensureAdminRole(): void
    {
        $role = Role::findByKey(Role::ADMIN, PermissionSeeder::GUARD);

        $complete = $role !== null
            && $role->permissions()->whereIn('name', PermissionName::values())->count() === count(PermissionName::cases());

        if (! $complete) {
            app(PermissionSeeder::class)->run();
        }
    }

    private function adminRole(): Role
    {
        return Role::query()
            ->where('key', Role::ADMIN)
            ->where('guard_name', PermissionSeeder::GUARD)
            ->firstOrFail();
    }
}
