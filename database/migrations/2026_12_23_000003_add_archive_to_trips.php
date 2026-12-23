<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Archiving hides a finished trip from the Trips list; it is a flag, never a status, so billing and the reports still
// see the trip. `archived_by` is null when the daily run archived it. `unarchived_at` remembers that a person brought
// it back, so the daily run does not hide it again overnight.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->dateTime('archived_at')->nullable()->index();
            $table->unsignedBigInteger('archived_by')->nullable();
            $table->dateTime('unarchived_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->dropIndex(['archived_at']);
            $table->dropColumn(['archived_at', 'archived_by', 'unarchived_at']);
        });
    }
};
