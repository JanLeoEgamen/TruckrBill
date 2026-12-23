<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

// The approval matrix: WHO may give each approval, by name. It replaces six permissions (a role could hold them, so anyone
// given the role could approve) with a list of people per level. A database that already has roles keeps today's
// behaviour: everyone who held a permission, through a role or directly, is put on its level, then the permission is
// removed. "manage approvals" (who edits the matrix) goes to Super Admin only.
return new class extends Migration
{
    // permission removed => the level its holders start on. "process bills" stays a permission (the BOS file, the RFP
    // number and the release are Finance's work, not approvals), so the new "check bills" level starts from it.
    private const MOVED = [
        'approve-first bills' => 'bill_first',
        'approve-final bills' => 'bill_final',
        'approve incidents' => 'incident_approve',
        'validate incidents' => 'incident_validate',
        'charge incidents' => 'incident_charge',
    ];

    public function up(): void
    {
        Schema::create('approval_assignments', function (Blueprint $table) {
            $table->id();
            $table->string('level', 40);
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at')->nullable();
            $table->unique(['level', 'user_id']);
        });

        if (! DB::table('permissions')->where('guard_name', 'web')->exists()) {
            return;
        }

        $now = now();
        $rows = [];

        foreach (self::MOVED + ['process bills' => 'bill_check'] as $permission => $level) {
            $id = DB::table('permissions')->where('name', $permission)->where('guard_name', 'web')->value('id');

            if (! $id) {
                continue;
            }

            $viaRole = DB::table('role_has_permissions')->join('model_has_roles', 'model_has_roles.role_id', '=', 'role_has_permissions.role_id')
                ->where('role_has_permissions.permission_id', $id)->where('model_has_roles.model_type', 'App\\Models\\User')->pluck('model_has_roles.model_id');
            $direct = DB::table('model_has_permissions')->where('permission_id', $id)->where('model_type', 'App\\Models\\User')->pluck('model_id');

            // Super Admin holds everything and needs no line: it can act on every level.
            $admins = DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->where('roles.name', 'Super Admin')->pluck('model_has_roles.model_id');

            foreach ($viaRole->merge($direct)->unique()->diff($admins) as $userId) {
                $rows[] = ['level' => $level, 'user_id' => $userId, 'created_by' => null, 'created_at' => $now];
            }
        }

        // Only people who still exist: a soft deleted account keeps its row but cannot sign in.
        $live = DB::table('users')->whereNull('deleted_at')->pluck('id')->flip();
        DB::table('approval_assignments')->insert(array_values(array_filter($rows, fn ($row) => $live->has($row['user_id']))));

        // "process bills" is kept (Finance still types RFP numbers); the five approvals stop being permissions.
        $gone = DB::table('permissions')->whereIn('name', array_keys(self::MOVED))->where('guard_name', 'web')->pluck('id');
        DB::table('role_has_permissions')->whereIn('permission_id', $gone)->delete();
        DB::table('model_has_permissions')->whereIn('permission_id', $gone)->delete();
        DB::table('permissions')->whereIn('id', $gone)->delete();

        $manage = DB::table('permissions')->where('name', 'manage approvals')->where('guard_name', 'web')->value('id');

        if (! $manage) {
            DB::table('permissions')->insert(['name' => 'manage approvals', 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
            $manage = DB::table('permissions')->where('name', 'manage approvals')->where('guard_name', 'web')->value('id');
        }

        $superAdmin = DB::table('roles')->where('name', 'Super Admin')->where('guard_name', 'web')->value('id');
        $superAdmin && DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $manage, 'role_id' => $superAdmin]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    // The permissions are not brought back: the matrix is the only record of who held them.
    public function down(): void
    {
        DB::table('permissions')->where('name', 'manage approvals')->where('guard_name', 'web')->delete();
        Schema::dropIfExists('approval_assignments');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
