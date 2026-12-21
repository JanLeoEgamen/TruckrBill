<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The driver presses "Start trip" on their phone: the time, and the place when the phone gave one, are kept with
// the trip (like "I arrived" on a stop). Only written while the switch in System Configuration -> Maps is on.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->dateTime('started_at')->nullable();
            $table->decimal('started_latitude', 10, 7)->nullable();
            $table->decimal('started_longitude', 10, 7)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->dropColumn(['started_at', 'started_latitude', 'started_longitude']);
        });
    }
};
