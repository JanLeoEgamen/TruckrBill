<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Something that went wrong on a trip: an accident, a breakdown, damaged goods. The truck and the
// company are copied from the trip as they were then: a trip can later be given to another truck,
// and the new company must not read the old one's report.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('incidents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->foreignId('truck_id')->constrained('trucks');
            $table->foreignId('trucker_id')->constrained('truckers');
            $table->foreignId('store_id')->nullable()->constrained('stores')->nullOnDelete();
            $table->string('type', 20);
            $table->dateTime('happened_at')->index();
            $table->string('location', 200)->nullable();
            $table->string('description', 2000);
            // A list of file paths on the private disk.
            $table->text('photos')->nullable();
            // 'open' or 'resolved'.
            $table->string('status', 20)->index();
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('resolved_at')->nullable();
            // What was done about it.
            $table->string('resolution', 1000)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incidents');
    }
};
