<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permissions of Step 4 (docs/modulos/ordenes-de-trabajo.md section 5): creates
 * them and adds them to the default roles that ALREADY exist (found by
 * roles.key). Runs once per installation, so a permission the administrator
 * later removes never comes back. The list is written out on purpose: it must
 * not change when the enum does.
 */
return new class extends Migration
{
    /** @var array<string, list<string>> permission => role keys */
    private const GRANTS = [
        'work_orders.assign' => ['admin', 'reception'],
        'work_orders.diagnose' => ['admin', 'technician'],
        'work_orders.decide' => ['admin', 'reception', 'technician'],
        'work_orders.cancel' => ['admin', 'reception'],
        'work_orders.view_password' => ['admin', 'technician'],
        'work_orders.history' => ['admin', 'technician'],
        'work_orders.notes_all' => ['admin'],
    ];

    public function up(): void
    {
        $now = now();

        foreach (self::GRANTS as $name => $roleKeys) {
            DB::table('permissions')->insertOrIgnore([
                'name' => $name, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now,
            ]);

            $permissionId = DB::table('permissions')->where('name', $name)->where('guard_name', 'web')->value('id');

            foreach (DB::table('roles')->whereIn('key', $roleKeys)->where('guard_name', 'web')->pluck('id') as $roleId) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Additive migration: permissions are not removed.
    }
};
