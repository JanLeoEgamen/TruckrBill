<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A waiting stop can be sent somewhere other than a trip: to another logistics app (Transpotify) or back to
// the farm, to the depot the person picks. It then leaves the waiting list but stays on record, with who did it,
// when and an optional note. Nothing is sent to Transpotify: the two apps do not sync, this only says where it went.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trip_stops', function (Blueprint $table) {
            $table->string('disposition', 20)->nullable()->index();
            $table->unsignedBigInteger('disposition_depot_id')->nullable();
            $table->string('disposition_note', 500)->nullable();
            $table->dateTime('disposed_at')->nullable();
            $table->unsignedBigInteger('disposed_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('trip_stops', function (Blueprint $table) {
            $table->dropIndex(['disposition']);
            $table->dropColumn(['disposition', 'disposition_depot_id', 'disposition_note', 'disposed_at', 'disposed_by']);
        });
    }
};
