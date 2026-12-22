<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

// The approval is on the incident REPORT, not on its charges (decided 2026-12-22): Logistics files a report, a manager
// approves it, only then is the company told and can contest it, and only then can a bill charge be added.
// Charge level approval (migration ...000001) is taken out again, nothing of it had run on a real database.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('incidents', function (Blueprint $table) {
            // status: pending -> open | rejected; open -> withdrawn (a contest was accepted); open <-> resolved.
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            // Why the approver turned the report down.
            $table->string('reject_reason', 500)->nullable();
            // The company can contest until this moment, and no bill takes a charge of the report before it. Null = no wait.
            $table->dateTime('contest_until')->nullable();
        });

        // Reports that exist now were filed before there was an approval: they stand as they are, with no wait. A
        // charge still waiting for a charge-level approval has no approver any more: it is dropped, not approved by itself.
        DB::table('bill_charges')->where('approval', '!=', 'approved')->whereNull('bill_id')->delete();

        Schema::table('bill_charges', function (Blueprint $table) {
            $table->dropIndex(['approval']);
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['approval', 'approved_at', 'reject_reason', 'apply_after']);
        });

        $this->permissions();
    }

    public function down(): void
    {
        Schema::table('bill_charges', function (Blueprint $table) {
            $table->string('approval', 12)->default('approved')->index();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->string('reject_reason', 500)->nullable();
            $table->dateTime('apply_after')->nullable();
        });

        // A report still waiting for approval or turned down has no meaning without the columns.
        DB::table('incidents')->whereIn('status', ['pending', 'rejected', 'withdrawn'])->update(['status' => 'open']);

        Schema::table('incidents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['approved_at', 'reject_reason', 'contest_until']);
        });

        DB::table('permissions')->where('name', 'approve incidents')->where('guard_name', 'web')->update(['name' => 'approve incident charges']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    // For a database that already has roles (a fresh one gets them from PermissionSeeder): the permission is named for
    // what it approves now, a manager holds it (the filer, Logistics, does not), and a trucker no longer files reports.
    private function permissions(): void
    {
        $permission = fn (string $name) => DB::table('permissions')->where('name', $name)->where('guard_name', 'web')->value('id');
        $role = fn (string $name) => DB::table('roles')->where('name', $name)->where('guard_name', 'web')->value('id');

        if ($old = $permission('approve incident charges')) {
            if ($permission('approve incidents')) {
                // Both exist (the seeder ran first): keep the new one, move the roles over, drop the old.
                DB::table('role_has_permissions')->where('permission_id', $old)->get()->each(fn ($row) => DB::table('role_has_permissions')
                    ->insertOrIgnore(['permission_id' => $permission('approve incidents'), 'role_id' => $row->role_id]));
                DB::table('role_has_permissions')->where('permission_id', $old)->delete();
                DB::table('model_has_permissions')->where('permission_id', $old)->delete();
                DB::table('permissions')->where('id', $old)->delete();
            } else {
                DB::table('permissions')->where('id', $old)->update(['name' => 'approve incidents']);
            }
        }

        if (($approve = $permission('approve incidents')) && ($logistics = $role('Logistics'))) {
            DB::table('role_has_permissions')->where('permission_id', $approve)->where('role_id', $logistics)->delete();
        }

        if (($report = $permission('report incidents')) && ($trucker = $role('Trucker'))) {
            DB::table('role_has_permissions')->where('permission_id', $report)->where('role_id', $trucker)->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
