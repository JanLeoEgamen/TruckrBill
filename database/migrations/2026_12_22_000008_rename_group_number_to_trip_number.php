<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// "Group number" is the trip number: the 1st, 2nd or 3rd trip of the same truck on the same day. An empty one meant
// the first trip, so it is written as 1 now (the schedule check treats an empty number as 1 as well).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->renameColumn('group_number', 'trip_number');
        });

        DB::table('trips')->where('trip_number', '')->update(['trip_number' => '1']);
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->renameColumn('trip_number', 'group_number');
        });
    }
};
