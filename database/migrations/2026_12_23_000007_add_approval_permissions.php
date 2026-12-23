<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

// An approver needs TWO keys: a permission that says the person may be picked ("bill-first approvals"), and a line of the
// approval matrix that says they are. The matrix alone gave the right to approve (2026-12-23 morning); this adds the
// permissions, so taking one away from a role stops its people approving, and the Roles page shows who may.
//
// For a database that already has roles and a filled matrix, nobody loses an approval: the job roles that held the work get
// the permission, and anyone picked in the matrix whose roles do not carry it is given it straight. A fresh database has no
// permissions yet: PermissionSeeder and BusinessRoleSeeder make them.
return new class extends Migration
{
    // level => [permission, the job roles that start with it]
    private const LEVELS = [
        'bill_first' => ['bill-first approvals', ['Logistics']],
        'bill_final' => ['bill-final approvals', ['Manager']],
        'bill_check' => ['bill-check approvals', ['Finance']],
        'incident_approve' => ['incident-approve approvals', ['Depot Head']],
        'incident_validate' => ['incident-validate approvals', ['Logistics']],
        'incident_charge' => ['incident-charge approvals', ['Manager']],
        'adjustment_first' => ['adjustment-first approvals', ['Logistics']],
        'adjustment_final' => ['adjustment-final approvals', ['Manager']],
    ];

    public function up(): void
    {
        if (! DB::table('permissions')->where('guard_name', 'web')->exists()) {
            return;
        }

        $now = now();
        $superAdmin = DB::table('roles')->where('name', 'Super Admin')->where('guard_name', 'web')->value('id');

        foreach (self::LEVELS as $level => [$permission, $roles]) {
            DB::table('permissions')->insertOrIgnore(['name' => $permission, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
            $id = DB::table('permissions')->where('name', $permission)->where('guard_name', 'web')->value('id');

            $roleIds = DB::table('roles')->whereIn('name', $roles)->where('guard_name', 'web')->pluck('id');
            $superAdmin && $roleIds->push($superAdmin);
            DB::table('role_has_permissions')->insertOrIgnore($roleIds->unique()->map(fn ($role) => ['permission_id' => $id, 'role_id' => $role])->all());

            // A person already picked whose roles do not carry it (a custom role): given the permission itself.
            $viaRole = DB::table('model_has_roles')->join('role_has_permissions', 'role_has_permissions.role_id', '=', 'model_has_roles.role_id')
                ->where('model_has_roles.model_type', 'App\\Models\\User')->where('role_has_permissions.permission_id', $id)->pluck('model_has_roles.model_id');

            $direct = DB::table('approval_assignments')->where('level', $level)->pluck('user_id')->diff($viaRole)
                ->map(fn ($user) => ['permission_id' => $id, 'model_type' => 'App\\Models\\User', 'model_id' => $user])->all();

            DB::table('model_has_permissions')->insertOrIgnore($direct);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('permissions')->whereIn('name', array_column(self::LEVELS, 0))->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
