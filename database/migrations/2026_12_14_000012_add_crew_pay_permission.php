<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

// "view crew-pay" for a database that already has roles: those that schedule trips, give the 2nd
// approval or process bills get it. A fresh database has no permissions yet: PermissionSeeder makes it.
return new class extends Migration
{
    private const PERMISSION = 'view crew-pay';

    private const HOLDING = ['upload trips', 'approve-final bills', 'process bills'];

    public function up(): void
    {
        if (! DB::table('permissions')->where('guard_name', 'web')->exists()) {
            return;
        }

        $now = now();

        DB::table('permissions')->insertOrIgnore(['name' => self::PERMISSION, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
        $id = DB::table('permissions')->where('name', self::PERMISSION)->where('guard_name', 'web')->value('id');

        $roles = DB::table('role_has_permissions')
            ->whereIn('permission_id', DB::table('permissions')->whereIn('name', self::HOLDING)->where('guard_name', 'web')->select('id'))
            ->distinct()
            ->pluck('role_id');

        DB::table('role_has_permissions')->insertOrIgnore($roles->map(fn ($role) => ['permission_id' => $id, 'role_id' => $role])->all());

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('permissions')->where('name', self::PERMISSION)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
