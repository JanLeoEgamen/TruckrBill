<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Live position: where a truck was while its trip was on the road, as its driver's phone reported it, and
// the place and time a driver pressed "I arrived" at a store. Both only exist when the switches in System
// Configuration -> Maps are on; `positions:prune` removes old points.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trip_positions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained('trips')->cascadeOnDelete();
            // Who sent it. Kept only so a point is not a mystery; no foreign key, a deleted driver must not erase the trail.
            $table->unsignedBigInteger('driver_id')->nullable();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            // How sure the phone was, in metres.
            $table->unsignedInteger('accuracy')->nullable();
            $table->dateTime('recorded_at');
            $table->index(['trip_id', 'recorded_at']);
            $table->index('recorded_at');
        });

        Schema::table('trip_stops', function (Blueprint $table) {
            $table->dateTime('arrived_at')->nullable();
            $table->decimal('arrived_latitude', 10, 7)->nullable();
            $table->decimal('arrived_longitude', 10, 7)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('trip_stops', function (Blueprint $table) {
            $table->dropColumn(['arrived_at', 'arrived_latitude', 'arrived_longitude']);
        });

        Schema::dropIfExists('trip_positions');
    }
};
