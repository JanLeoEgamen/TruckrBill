<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The GL account of incident charges is one setting now (System Configuration, Billing: incidents.gl_account_id), not
// a pick on each report. Charges already made keep the number and name copied onto them; the pick on the report is lost.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('incidents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('gl_account_id');
        });
    }

    public function down(): void
    {
        Schema::table('incidents', function (Blueprint $table) {
            $table->foreignId('gl_account_id')->nullable()->constrained('gl_accounts');
        });
    }
};
