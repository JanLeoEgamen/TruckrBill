<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

// Billing adjustment requests: a trucker asks for a positive or negative amount to be carried into its next bill, because of
// a variance on an earlier bill or trip. Approver 01 reviews it, Approver 02 sets the final amount, and the approved amount
// waits as a bill charge (bill_charges.adjustment_id, no bill yet) that the next weekly run puts on a bill of that trucker.
return new class extends Migration
{
    // The two new permissions and who gets them on a database that already has roles. A fresh database has none yet:
    // PermissionSeeder and BusinessRoleSeeder make them.
    private const GRANTS = [
        'request adjustments' => ['Trucker', 'Super Admin'],
        'view adjustments' => ['Logistics', 'Manager', 'Finance', 'Super Admin'],
    ];

    public function up(): void
    {
        Schema::create('billing_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trucker_id')->constrained('truckers');
            // The earlier bill the concern is about (required), and optionally the trip on it.
            $table->foreignId('bill_id')->constrained('bills');
            $table->foreignId('trip_id')->nullable()->constrained('trips')->nullOnDelete();
            $table->string('type', 10); // positive | negative
            $table->decimal('requested_amount', 12, 2); // always above zero: the type says the sign
            $table->decimal('final_amount', 12, 2)->nullable(); // set by Approver 02, above zero too
            $table->text('explanation');
            // for_first -> for_final -> approved | rejected
            $table->string('status', 20)->default('for_first');
            $table->string('rejected_level', 10)->nullable(); // first | final
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('first_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('first_at')->nullable();
            $table->text('first_note')->nullable();
            $table->foreignId('final_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('final_at')->nullable();
            $table->text('final_note')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->index(['status', 'trucker_id']);
        });

        // The approved amount, waiting for (or already on) a bill.
        Schema::table('bill_charges', function (Blueprint $table) {
            $table->foreignId('adjustment_id')->nullable()->constrained('billing_adjustments')->cascadeOnDelete();
        });

        if (! DB::table('permissions')->where('guard_name', 'web')->exists()) {
            return;
        }

        $now = now();

        foreach (self::GRANTS as $permission => $roles) {
            DB::table('permissions')->insertOrIgnore(['name' => $permission, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
            $id = DB::table('permissions')->where('name', $permission)->where('guard_name', 'web')->value('id');
            $roleIds = DB::table('roles')->whereIn('name', $roles)->where('guard_name', 'web')->pluck('id');

            DB::table('role_has_permissions')->insertOrIgnore($roleIds->map(fn ($role) => ['permission_id' => $id, 'role_id' => $role])->all());
        }

        // Approver 01 and 02 start as the people of the 1st and 2nd approval of a bill (the matrix can change it at once).
        $live = DB::table('users')->whereNull('deleted_at')->pluck('id')->flip();
        $rows = [];

        foreach (['bill_first' => 'adjustment_first', 'bill_final' => 'adjustment_final'] as $from => $to) {
            foreach (DB::table('approval_assignments')->where('level', $from)->pluck('user_id') as $userId) {
                $live->has($userId) && $rows[] = ['level' => $to, 'user_id' => $userId, 'created_by' => null, 'created_at' => $now];
            }
        }

        DB::table('approval_assignments')->insert($rows);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('bill_charges')->whereNotNull('adjustment_id')->delete();

        Schema::table('bill_charges', function (Blueprint $table) {
            $table->dropConstrainedForeignId('adjustment_id');
        });

        Schema::dropIfExists('billing_adjustments');

        DB::table('approval_assignments')->whereIn('level', ['adjustment_first', 'adjustment_final'])->delete();
        DB::table('permissions')->whereIn('name', array_keys(self::GRANTS))->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
