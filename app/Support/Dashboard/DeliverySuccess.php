<?php

namespace App\Support\Dashboard;

use App\Models\User;
use Illuminate\Support\Facades\DB;

// Of the stores on closed trips in the last 8 weeks, how many were served and how many came back.
// A backload stays on its trip as a record (the redelivery is a new stop), so each attempt counts
// once. Every company, so the card asks for "view trips".
class DeliverySuccess
{
    public static function forUser(User $user): ?array
    {
        [$from, $to] = WeeklyTrend::range();

        $counts = DB::table('trip_stops')
            ->join('trips', 'trips.id', '=', 'trip_stops.trip_id')
            ->where('trips.status', 'closed')
            ->whereBetween('trips.delivery_date', [$from->toDateString(), $to->toDateString() . ' 23:59:59'])
            ->groupBy('trip_stops.result')
            ->selectRaw('trip_stops.result, count(*) as total')
            ->pluck('total', 'result');

        $served = (int) ($counts['served'] ?? 0);
        $backload = (int) ($counts['backload'] ?? 0);

        if ($served + $backload === 0) {
            return null;
        }

        return [
            'served' => $served,
            'backload' => $backload,
            // Rounded down, so one backload never shows as 100%.
            'percent' => intdiv($served * 100, $served + $backload),
        ];
    }
}
