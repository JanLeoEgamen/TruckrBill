<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

// The trucker comparison card. As with the other company-wide cards, an existing database gives it
// only to the roles that give the 2nd approval. A fresh database has no permissions yet:
// PermissionSeeder makes them.
return new class extends Migration
{
    private const NEW = 'view dashboard-truckers';

    public function up(): void
    {
        $approve = DB::table('permissions')->where('name', 'approve-final bills')->where('guard_name', 'web')->value('id');

        if (! $approve) {
            return;
        }

        $roles = DB::table('role_has_permissions')->where('permission_id', $approve)->pluck('role_id');
        $now = now();

        DB::table('permissions')->insertOrIgnore(['name' => self::NEW, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
        $id = DB::table('permissions')->where('name', self::NEW)->where('guard_name', 'web')->value('id');

        DB::table('role_has_permissions')->insertOrIgnore(
            $roles->map(fn ($role) => ['permission_id' => $id, 'role_id' => $role])->all()
        );

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('permissions')->where('name', self::NEW)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
