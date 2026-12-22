<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

// A charge from an incident report needs an approver before it can reach a bill, and the company it is
// against can contest it. Every charge that exists now is 'approved' (the default), with no window, so
// nothing already on a bill or waiting for one changes. A new incident charge is written 'proposed'.
return new class extends Migration
{
    // new permission => a role holding any of these gets it.
    private const GRANTS = [
        'approve incident charges' => ['adjust bills', 'approve-final bills'],
        'contest incidents' => ['confirm bills'],
    ];

    public function up(): void
    {
        Schema::table('bill_charges', function (Blueprint $table) {
            // proposed -> approved | rejected. `user_id` stays the person who added (proposed) it.
            $table->string('approval', 12)->default('approved')->index();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            // Why the approver or the contest turned it down.
            $table->string('reject_reason', 500)->nullable();
            // The company can contest until this moment; no bill takes the charge before it. Null = no wait.
            $table->dateTime('apply_after')->nullable();
        });

        // One contest per incident (the unique key), decided once.
        Schema::create('incident_contests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('incident_id')->unique()->constrained('incidents')->cascadeOnDelete();
            $table->foreignId('filed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 1000);
            // A list of file paths on the private disk.
            $table->text('photos')->nullable();
            // 'open', then 'accepted' (the charges are dropped) or 'denied' (they go on).
            $table->string('status', 12)->index();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->string('decision_note', 1000)->nullable();
            $table->timestamps();
        });

        $this->grant();
    }

    public function down(): void
    {
        Schema::dropIfExists('incident_contests');

        // A charge still waiting for approval has no meaning without the column: take it away first.
        DB::table('bill_charges')->whereIn('approval', ['proposed', 'rejected'])->delete();

        Schema::table('bill_charges', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['approval', 'approved_at', 'reject_reason', 'apply_after']);
        });

        DB::table('permissions')->whereIn('name', array_keys(self::GRANTS))->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    // The permissions for a database that already has roles. A fresh database has none yet: PermissionSeeder makes them.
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
