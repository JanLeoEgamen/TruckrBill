<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The company's own trucks: a trucker marked Internal, the salary matrix its drivers and helpers are
// paid from, and what a trip needs to keep about that pay.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('truckers', function (Blueprint $table) {
            // 'Internal' = our own fleet; null or 'Outside' = a trucking company that bills us.
            $table->string('fleet', 10)->nullable();
        });

        Schema::create('salary_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('depot_id')->constrained('depots');
            $table->foreignId('truck_type_id')->constrained('truck_types');
            // A store name, city, province or area: see App\Support\SalaryFinder.
            $table->string('destination', 100);
            $table->decimal('driver_pay', 10, 2);
            $table->decimal('crew_pay', 10, 2);
            $table->date('effective_date');
            $table->timestamps();
            $table->softDeletes();
            $table->index(['depot_id', 'truck_type_id', 'effective_date']);
        });

        Schema::table('trips', function (Blueprint $table) {
            // Copied from the trucker when the trip is made or given to another truck.
            $table->boolean('is_internal')->default(false);
            // The matrix amounts of an internal trip; null = no amount found.
            $table->decimal('driver_pay', 10, 2)->nullable();
            $table->decimal('crew_pay', 10, 2)->nullable();
            // Copied from System Configuration when ticked on the trip.
            $table->decimal('driver_allowance', 10, 2)->default(0);
            $table->decimal('crew_allowance', 10, 2)->default(0);
            $table->decimal('deduction_rate', 5, 2)->default(0);
            // What happens to the pay, fixed when the trip is closed: summary, bill or show.
            $table->string('pay_mode', 10)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->dropIndex(['pay_mode']);
            $table->dropColumn(['is_internal', 'driver_pay', 'crew_pay', 'driver_allowance', 'crew_allowance', 'deduction_rate', 'pay_mode']);
        });

        Schema::dropIfExists('salary_rates');

        Schema::table('truckers', function (Blueprint $table) {
            $table->dropColumn('fleet');
        });
    }
};
