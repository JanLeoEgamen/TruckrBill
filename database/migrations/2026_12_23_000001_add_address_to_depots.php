<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Where a depot is, in words. Optional: the map pin (latitude / longitude) says where it is on the map,
// this says it to a person reading the Depots list.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('depots', function (Blueprint $table) {
            $table->string('address', 500)->nullable()->after('profit_center');
        });
    }

    public function down(): void
    {
        Schema::table('depots', function (Blueprint $table) {
            $table->dropColumn('address');
        });
    }
};
