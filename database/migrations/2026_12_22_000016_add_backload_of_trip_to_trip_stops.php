<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// A backload comes back to the waiting stops as a new stop. This remembers the trip it came back from, so the Waiting
// stops page can put together the stores of a trip that was backloaded whole. It is only a pointer for the page: nothing
// prices or bills from it. Not a foreign key: the trip keeps its own record either way.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trip_stops', function (Blueprint $table) {
            $table->unsignedBigInteger('backload_of_trip_id')->nullable()->index();
        });

        // Backloads already waiting: found again by their store, depot and delivery day on a closed trip's backload.
        // Read once; the newest trip wins when two match. A stop that matches nothing simply stays on its own.
        $origins = DB::table('trip_stops as waiting')
            ->join('trip_stops as origin', function ($join) {
                $join->on('origin.store_id', '=', 'waiting.store_id')
                    ->on('origin.depot_id', '=', 'waiting.depot_id')
                    ->on('origin.delivery_date', '=', 'waiting.delivery_date');
            })
            ->whereNull('waiting.trip_id')
            ->whereNull('waiting.disposition')
            ->where('waiting.remarks', 'like', 'Backload: %')
            ->where('origin.result', 'backload')
            ->whereNotNull('origin.trip_id')
            ->groupBy('waiting.id')
            ->selectRaw('waiting.id, max(origin.trip_id) as trip_id')
            ->get();

        foreach ($origins as $row) {
            DB::table('trip_stops')->where('id', $row->id)->update(['backload_of_trip_id' => $row->trip_id]);
        }
    }

    public function down(): void
    {
        Schema::table('trip_stops', function (Blueprint $table) {
            $table->dropIndex(['backload_of_trip_id']);
            $table->dropColumn('backload_of_trip_id');
        });
    }
};
