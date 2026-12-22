<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

// Who does what with an incident report (decided 2026-12-22): the DEPOT files it, the DEPOT HEAD approves it, the company
// can contest it, LOGISTICS validates it (the depot's report and the company's contest), and a MANAGER adds its bill charges.
return new class extends Migration
{
    // new permission => a role holding any of these gets it.
    private const GRANTS = [
        'validate incidents' => ['resolve incidents'],
        'charge incidents' => ['approve-final bills'],
    ];

    public function up(): void
    {
        Schema::table('incidents', function (Blueprint $table) {
            // Logistics' decision on an approved report (and on the company's contest of it).
            $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('validated_at')->nullable();
            $table->string('validation_note', 1000)->nullable();
            // The manager's decision about its charges: set when the first charge is added or when "No charge" is pressed.
            $table->foreignId('charged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('charged_at')->nullable();
        });

        // Reports that were approved before this change count as validated and charged, so a charge already waiting
        // is not held back and nothing old shows up as something to do.
        DB::table('incidents')->whereIn('status', ['open', 'resolved'])->update(['validated_at' => now(), 'charged_at' => now()]);

        $this->permissions();
    }

    public function down(): void
    {
        // A report approved by the depot head but not validated yet has no meaning without the columns.
        Schema::table('incidents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('validated_by');
            $table->dropConstrainedForeignId('charged_by');
            $table->dropColumn(['validated_at', 'validation_note', 'charged_at']);
        });

        DB::table('permissions')->whereIn('name', array_keys(self::GRANTS))->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    // For a database that already has roles (a fresh one gets them from PermissionSeeder and BusinessRoleSeeder).
    private function permissions(): void
    {
        $id = fn (string $name) => DB::table('permissions')->where('name', $name)->where('guard_name', 'web')->value('id');
        $role = fn (string $name) => DB::table('roles')->where('name', $name)->where('guard_name', 'web')->value('id');

        if (! DB::table('permissions')->where('guard_name', 'web')->exists()) {
            return;
        }

        $now = now();

        foreach (self::GRANTS as $permission => $holding) {
            DB::table('permissions')->insertOrIgnore(['name' => $permission, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);

            $roles = DB::table('role_has_permissions')
                ->whereIn('permission_id', DB::table('permissions')->whereIn('name', $holding)->where('guard_name', 'web')->select('id'))
                ->distinct()->pluck('role_id');

            DB::table('role_has_permissions')->insertOrIgnore(
                $roles->map(fn ($roleId) => ['permission_id' => $id($permission), 'role_id' => $roleId])->all()
            );
        }

        // The manager no longer approves (the depot head does) and Logistics no longer files (the depot does).
        foreach ([['Manager', 'approve incidents'], ['Logistics', 'report incidents']] as [$name, $permission]) {
            if ($role($name) && $id($permission)) {
                DB::table('role_has_permissions')->where('role_id', $role($name))->where('permission_id', $id($permission))->delete();
            }
        }

        // The depot head role, if an admin already made one, gets the approval.
        if ($role('Depot Head') && $id('approve incidents')) {
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $id('approve incidents'), 'role_id' => $role('Depot Head')]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
