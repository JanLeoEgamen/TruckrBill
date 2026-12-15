<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A GL account is only its label: it is what the dropdown shows, what the charge is called and what goes
// into GL Account in the BOS file. The separate number goes.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gl_accounts', function (Blueprint $table) {
            $table->dropUnique(['code']);
        });

        Schema::table('gl_accounts', function (Blueprint $table) {
            $table->dropColumn('code');
            $table->unique('name');
        });

        Schema::table('bill_charges', function (Blueprint $table) {
            $table->dropColumn('gl_account');
        });
    }

    public function down(): void
    {
        Schema::table('bill_charges', function (Blueprint $table) {
            $table->string('gl_account', 30)->nullable();
        });

        Schema::table('gl_accounts', function (Blueprint $table) {
            $table->dropUnique(['name']);
            $table->string('code', 30)->nullable()->unique();
        });
    }
};
