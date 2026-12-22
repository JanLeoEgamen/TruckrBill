<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

// "view rates" for a database that already has roles: every role keeps seeing rates, except the depot's two
// (Depot, Depot Head), which are the reason it exists. A fresh database has no permissions yet: PermissionSeeder
// makes it and BusinessRoleSeeder gives it to the job roles that hold it.
return new class extends Migration
{
    private const PERMISSION = 'view rates';

    private const WITHOUT = ['Depot', 'Depot Head'];

    public function up(): void
    {
        if (! DB::table('permissions')->where('guard_name', 'web')->exists()) {
            return;
        }

        $now = now();

        DB::table('permissions')->insertOrIgnore(['name' => self::PERMISSION, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
        $id = DB::table('permissions')->where('name', self::PERMISSION)->where('guard_name', 'web')->value('id');

        $roles = DB::table('roles')->where('guard_name', 'web')->whereNotIn('name', self::WITHOUT)->pluck('id');

        DB::table('role_has_permissions')->insertOrIgnore($roles->map(fn ($role) => ['permission_id' => $id, 'role_id' => $role])->all());

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('permissions')->where('name', self::PERMISSION)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
