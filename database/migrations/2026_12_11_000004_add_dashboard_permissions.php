<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

// Three new dashboard cards. On an existing database, every role that already sees "Waiting for you"
// is given them too, so the new dashboard shows without anyone editing roles. (Each card still asks
// for a trips permission on top, so a role gets nothing it could not already read.) A fresh database
// has no permissions yet: PermissionSeeder makes them.
return new class extends Migration
{
    private const NEW = ['view dashboard-today', 'view dashboard-reminders', 'view dashboard-calendar'];

    public function up(): void
    {
        $queue = DB::table('permissions')->where('name', 'view work-queue')->where('guard_name', 'web')->value('id');

        if (! $queue) {
            return;
        }

        $roles = DB::table('role_has_permissions')->where('permission_id', $queue)->pluck('role_id');
        $now = now();

        foreach (self::NEW as $name) {
            DB::table('permissions')->insertOrIgnore(['name' => $name, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
            $id = DB::table('permissions')->where('name', $name)->where('guard_name', 'web')->value('id');

            DB::table('role_has_permissions')->insertOrIgnore(
                $roles->map(fn ($role) => ['permission_id' => $id, 'role_id' => $role])->all()
            );
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('permissions')->whereIn('name', self::NEW)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
