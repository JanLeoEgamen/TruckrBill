<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The company a depot's deliveries are charged to. Optional text for the Depots list: nothing reads it
// for pricing or billing yet.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('depots', function (Blueprint $table) {
            $table->string('charging_company', 120)->nullable()->after('profit_center');
        });
    }

    public function down(): void
    {
        Schema::table('depots', function (Blueprint $table) {
            $table->dropColumn('charging_company');
        });
    }
};
