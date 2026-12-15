<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A note on a charge, beside its name.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bill_charges', function (Blueprint $table) {
            $table->string('remarks', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bill_charges', function (Blueprint $table) {
            $table->dropColumn('remarks');
        });
    }
};
