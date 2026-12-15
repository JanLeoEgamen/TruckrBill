<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A checked schedule file kept for later ("Save as draft"). It holds the rows as they were read from the CSV,
// not the result of the check: the check is run again when the draft is opened, because depots, trucks,
// stores and prices may have changed since. Each draft belongs to the person who saved it.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schedule_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            // What the file was called, so the list is readable.
            $table->string('name', 150);
            // JSON of the rows ScheduleImport::read made.
            $table->longText('rows');
            $table->unsignedInteger('row_count')->default(0);
            $table->timestamps();

            $table->index(['user_id', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_drafts');
    }
};
