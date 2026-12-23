<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

// "archive trips" for a database that already has roles: Logistics, Manager and Super Admin get it. A fresh database has
// no permissions yet: PermissionSeeder and BusinessRoleSeeder make it.
return new class extends Migration
{
    private const PERMISSION = 'archive trips';

    private const ROLES = ['Logistics', 'Manager', 'Super Admin'];

    public function up(): void
    {
        if (! DB::table('permissions')->where('guard_name', 'web')->exists()) {
            return;
        }

        $now = now();

        DB::table('permissions')->insertOrIgnore(['name' => self::PERMISSION, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
        $id = DB::table('permissions')->where('name', self::PERMISSION)->where('guard_name', 'web')->value('id');

        $roles = DB::table('roles')->whereIn('name', self::ROLES)->where('guard_name', 'web')->pluck('id');

        DB::table('role_has_permissions')->insertOrIgnore($roles->map(fn ($role) => ['permission_id' => $id, 'role_id' => $role])->all());

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('permissions')->where('name', self::PERMISSION)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
