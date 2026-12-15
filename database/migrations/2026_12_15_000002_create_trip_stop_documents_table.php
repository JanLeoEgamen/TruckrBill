<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Files kept with a stop (a signed delivery receipt, a photo of the goods). They belong to the stop,
// so a stop moved to another trip keeps them.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trip_stop_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_stop_id')->constrained('trip_stops')->cascadeOnDelete();
            // On the private disk, under a generated name. `name` is what the file was called.
            $table->string('path');
            $table->string('name', 150);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_stop_documents');
    }
};
