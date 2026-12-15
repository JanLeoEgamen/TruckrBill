<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

// The incident permissions for a database that already has roles: each goes to the roles that do the
// matching work on trips. A fresh database has no permissions yet: PermissionSeeder makes them.
return new class extends Migration
{
    // new permission => a role holding any of these gets it.
    private const GRANTS = [
        'view incidents' => ['view trips'],
        'report incidents' => ['confirm trips', 'dispatch trips', 'upload trips'],
        'resolve incidents' => ['upload trips'],
    ];

    public function up(): void
    {
        if (! DB::table('permissions')->where('guard_name', 'web')->exists()) {
            return;
        }

        $now = now();

        foreach (self::GRANTS as $permission => $holding) {
            DB::table('permissions')->insertOrIgnore(['name' => $permission, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
            $id = DB::table('permissions')->where('name', $permission)->where('guard_name', 'web')->value('id');

            $roles = DB::table('role_has_permissions')
                ->whereIn('permission_id', DB::table('permissions')->whereIn('name', $holding)->where('guard_name', 'web')->select('id'))
                ->distinct()
                ->pluck('role_id');

            DB::table('role_has_permissions')->insertOrIgnore(
                $roles->map(fn ($role) => ['permission_id' => $id, 'role_id' => $role])->all()
            );
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('permissions')->whereIn('name', array_keys(self::GRANTS))->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
