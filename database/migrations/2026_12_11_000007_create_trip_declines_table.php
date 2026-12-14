<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Who declined which trip. The trip itself forgets: giving it to another truck replaces its trucker,
// status and reason. Append only. The trips that are declined right now are copied in; declines that
// were already reassigned cannot be recovered.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trip_declines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->foreignId('trucker_id')->constrained('truckers')->cascadeOnDelete();
            $table->string('reason', 500)->nullable();
            $table->dateTime('created_at')->index();
        });

        DB::table('trip_declines')->insertUsing(
            ['trip_id', 'trucker_id', 'reason', 'created_at'],
            DB::table('trips')->where('status', 'declined')->select(['id', 'trucker_id', 'reason', 'updated_at'])
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_declines');
    }
};
