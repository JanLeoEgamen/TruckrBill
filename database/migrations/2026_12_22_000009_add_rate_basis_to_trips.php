<?php

use App\Support\RateFinder;
use App\Support\SalaryFinder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Where a trip's rate came from, in words ("City price · Santa Rosa, Laguna"), kept with the rate: prices change later and a trip
// keeps the one it was given, so the reason has to be kept too. A stop has its own (the trip takes its highest stop's).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->string('rate_basis', 190)->nullable()->after('rate');
        });

        Schema::table('trip_stops', function (Blueprint $table) {
            $table->string('rate_basis', 190)->nullable()->after('rate');
        });

        $this->backfill();
    }

    // Trips that already exist: a stop gets its basis only when the price list of its day still gives the very amount it was
    // saved with (otherwise we would invent a reason), and a trip a person priced says so. The rest stay blank.
    private function backfill(): void
    {
        $rates = new RateFinder();
        $salaries = new SalaryFinder();

        DB::table('trips')->orderBy('id')->chunkById(200, function ($trips) use ($rates, $salaries) {
            foreach ($trips as $trip) {
                $stops = DB::table('trip_stops')
                    ->join('stores', 'stores.id', '=', 'trip_stops.store_id')
                    ->where('trip_stops.trip_id', $trip->id)
                    ->get(['trip_stops.id', 'trip_stops.rate', 'stores.name', 'stores.city', 'stores.province', 'stores.location']);

                $best = null;
                $bestAmount = null;

                foreach ($stops as $stop) {
                    $date = substr((string) $trip->delivery_date, 0, 10);
                    $basis = null;

                    if ($trip->is_internal) {
                        $pay = $salaries->find((int) $trip->depot_id, (int) $trip->truck_type_id, $stop, $date);
                        $basis = $pay !== null && $stop->rate !== null && abs($pay['driver'] + $pay['crew'] - (float) $stop->rate) < 0.005 ? $pay['basis'] : null;
                    } else {
                        $found = $rates->explain((int) $trip->depot_id, (int) $trip->truck_type_id, $stop, $date);
                        $basis = $found !== null && $stop->rate !== null && abs($found['amount'] - (float) $stop->rate) < 0.005 ? $found['basis'] : null;
                    }

                    if ($basis !== null) {
                        DB::table('trip_stops')->where('id', $stop->id)->update(['rate_basis' => $basis]);

                        if ($bestAmount === null || (float) $stop->rate > $bestAmount) {
                            $bestAmount = (float) $stop->rate;
                            $best = $basis;
                        }
                    }
                }

                // A rate a person typed or accepted (the request is cleared once answered, so the two cannot be told apart).
                if ($trip->rate_locked && ! $trip->is_internal) {
                    $best = 'Set by Logistics';
                }

                if ($best !== null) {
                    DB::table('trips')->where('id', $trip->id)->update(['rate_basis' => $best]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('trip_stops', function (Blueprint $table) {
            $table->dropColumn('rate_basis');
        });

        Schema::table('trips', function (Blueprint $table) {
            $table->dropColumn('rate_basis');
        });
    }
};
