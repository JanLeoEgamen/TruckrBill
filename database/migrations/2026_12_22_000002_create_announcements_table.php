<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

// Messages staff send to everyone or to chosen roles, now or at a set time. Cancelled = soft deleted.
return new class extends Migration
{
    // new permission => a role holding any of these gets it (Logistics and Manager; Super Admin holds all).
    private const GRANTS = [
        'send announcements' => ['upload trips', 'approve-final bills'],
    ];

    public function up(): void
    {
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title', 160);
            $table->string('message', 500);
            $table->string('audience', 10);
            $table->string('audience_ids', 500)->nullable();
            $table->dateTime('send_at');
            $table->dateTime('sent_at')->nullable();
            $table->unsignedInteger('recipients_count')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        $this->grant();
    }

    public function down(): void
    {
        Schema::dropIfExists('announcements');

        DB::table('permissions')->whereIn('name', array_keys(self::GRANTS))->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    // The permission for a database that already has roles. A fresh database has none yet: PermissionSeeder makes it.
    private function grant(): void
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
};
