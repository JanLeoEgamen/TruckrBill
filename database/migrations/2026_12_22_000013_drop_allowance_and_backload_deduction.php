<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// The allowances of our own crews are paid in cash outside the app, and a refused backload is charged
// on an incident report, so a trip no longer keeps either. What was paid stays in trips.rate: only the
// ticks and their three settings go.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->dropColumn(['driver_allowance', 'crew_allowance', 'deduction_rate']);
        });

        DB::table('settings')->whereIn('key', [
            'internal.driver_allowance', 'internal.crew_allowance', 'internal.backload_deduction',
        ])->delete();
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->decimal('driver_allowance', 10, 2)->default(0);
            $table->decimal('crew_allowance', 10, 2)->default(0);
            $table->decimal('deduction_rate', 5, 2)->default(0);
        });
    }
};
