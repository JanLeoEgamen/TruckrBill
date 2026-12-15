<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A trip is one truck's deliveries for one day; a stop is one store on it. A stop with no trip is
// waiting to be put on one (removed from a truck, or came back as a backload).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trips', function (Blueprint $table) {
            $table->id();
            $table->date('delivery_date')->index();
            $table->foreignId('depot_id')->constrained('depots');
            $table->foreignId('truck_id')->constrained('trucks');
            $table->foreignId('trucker_id')->constrained('truckers');
            $table->foreignId('driver_id')->nullable()->constrained('drivers')->nullOnDelete();
            $table->string('helper', 150)->nullable();
            $table->string('call_time', 20)->nullable();
            $table->string('group_number', 20)->default('');
            $table->unsignedInteger('total_boxes')->nullable();
            $table->unsignedInteger('total_pcs')->nullable();
            // Null = no price in the rate list matched. Never 0 by accident.
            $table->decimal('rate', 10, 2)->nullable();
            // A rate typed or agreed by a person: changing the stops no longer recalculates it.
            $table->boolean('rate_locked')->default(false);
            $table->decimal('requested_rate', 10, 2)->nullable();
            $table->string('status', 20)->index();
            // Why it was declined or cancelled, or why another rate was asked.
            $table->string('reason', 500)->nullable();
            $table->string('signature_path')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('confirmed_at')->nullable();
            $table->foreignId('dispatched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('dispatched_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('closed_at')->nullable();
            $table->foreignId('bill_id')->nullable()->constrained('bills')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('trip_stops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->nullable()->constrained('trips')->cascadeOnDelete();
            $table->foreignId('store_id')->constrained('stores');
            $table->foreignId('depot_id')->constrained('depots');
            $table->date('delivery_date');
            $table->decimal('rate', 10, 2)->nullable();
            // null = not delivered yet, 'served', 'backload'.
            $table->string('result', 20)->nullable();
            $table->string('remarks', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_stops');
        Schema::dropIfExists('trips');
    }
};
