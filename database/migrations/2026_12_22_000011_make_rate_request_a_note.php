<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// A trucker's request for another rate no longer stops the trip: the rate is adjusted when the trip is billed. The request
// is a note on the trip (`requested_rate` + its own `rate_request_reason`, apart from `reason`, which is the decline / cancel
// reason), and the *Rate request* status goes away. A trip that was waiting in that status goes back to Pending with its
// note, so the trucker can confirm it and Logistics sees the request on the bill.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->string('rate_request_reason', 500)->nullable()->after('requested_rate');
        });

        DB::table('trips')->where('status', 'rate_requested')->update([
            'rate_request_reason' => DB::raw('reason'),
            'reason' => null,
            'status' => 'pending',
        ]);
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->dropColumn('rate_request_reason');
        });
    }
};
