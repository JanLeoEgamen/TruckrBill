<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// A charge can come from an incident report. Until the incident's trip is billed it has no bill yet.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bill_charges', function (Blueprint $table) {
            $table->unsignedBigInteger('bill_id')->nullable()->change();
            $table->foreignId('incident_id')->nullable()->constrained('incidents')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        DB::table('bill_charges')->whereNull('bill_id')->delete();

        Schema::table('bill_charges', function (Blueprint $table) {
            $table->dropConstrainedForeignId('incident_id');
            $table->unsignedBigInteger('bill_id')->nullable(false)->change();
        });
    }
};
