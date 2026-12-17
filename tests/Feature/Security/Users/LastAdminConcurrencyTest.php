<?php

/*
 * Last administrator under concurrency (rule 5).
 *
 * Needs data committed through two independent connections, so it does not
 * use the RefreshDatabase transaction: it switches the default connection to
 * a copy of "mysql" and deletes what it created at the end. It writes real
 * rows to st_pro_test: do not run the suite with --parallel.
 */

use App\Actions\Security\SyncUserRoles;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

test('ve el rol Administrador quitado por una transacción concurrente al chequear el último administrador', function () {
    config([
        'database.connections.review_a' => config('database.connections.mysql'),
        'database.connections.review_b' => config('database.connections.mysql'),
    ]);
    $original = DB::getDefaultConnection();
    DB::setDefaultConnection('review_a');

    try {
        (new PermissionSeeder)->run();
        $first = User::factory()->create();
        $second = User::factory()->create();
        $first->assignRole(adminRole());
        $second->assignRole(adminRole());
        $adminRoleId = Role::query()->admin()->value('id');

        $attempt = fn () => DB::connection('review_a')->transaction(function () use ($first, $second, $adminRoleId) {
            // SyncUserRoles reads the user's roles first: this opens the snapshot.
            $second->roles()->pluck('name');

            // Meanwhile another request removes the admin role from the first admin and commits.
            DB::connection('review_b')->transaction(fn () => DB::connection('review_b')
                ->table(config('permission.table_names.model_has_roles'))
                ->where('model_id', $first->id)
                ->where('role_id', $adminRoleId)
                ->delete());

            return app(SyncUserRoles::class)->handle($first, $second, []);
        });

        expect($attempt)->toThrow(ValidationException::class);
        expect($second->fresh()->hasRole(adminRole()))->toBeTrue();
    } finally {
        foreach (['activity_log', 'model_has_roles', 'model_has_permissions', 'role_has_permissions', 'users', 'roles', 'permissions'] as $table) {
            DB::connection('review_a')->table($table)->delete();
        }
        DB::disconnect('review_a');
        DB::disconnect('review_b');
        DB::setDefaultConnection($original);
    }
});
