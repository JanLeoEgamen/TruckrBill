<?php

namespace App\Models;

use App\Support\CrewPay;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// What our own drivers and helpers earned: the closed internal trips that are paid through the
// pay summary, by delivery date.
class CrewPayReport
{
    // The trips of the days, each with `amounts` (CrewPay::amounts, null = no pay was set).
    public static function trips(string $from, string $to): Collection
    {
        return DB::table('trips')
            ->join('trucks', 'trucks.id', '=', 'trips.truck_id')
            ->join('depots', 'depots.id', '=', 'trips.depot_id')
            ->leftJoin('drivers', 'drivers.id', '=', 'trips.driver_id')
            ->where('trips.status', 'closed')
            ->where('trips.pay_mode', 'summary')
            ->where('trips.delivery_date', '>=', $from)
            ->where('trips.delivery_date', '<=', $to . ' 23:59:59')
            ->orderBy('trips.delivery_date')
            ->orderBy('trucks.plate_number')
            ->get(['trips.*', 'trucks.plate_number', 'depots.name as depot_name', 'drivers.name as driver_name'])
            ->map(function (object $trip) {
                $trip->amounts = CrewPay::amounts($trip);

                return $trip;
            });
    }

    // One line per person and role: ['name', 'role', 'trips', 'amount'], drivers first, by name.
    public static function people(Collection $trips): Collection
    {
        $people = [];

        $add = function (string $key, string $name, string $role, float $amount) use (&$people) {
            $people[$key] ??= ['name' => $name, 'role' => $role, 'trips' => 0, 'amount' => 0.0];
            $people[$key]['trips']++;
            $people[$key]['amount'] = round($people[$key]['amount'] + $amount, 2);
        };

        foreach ($trips as $trip) {
            if ($trip->amounts === null) {
                continue;
            }

            $add('driver|' . ($trip->driver_id ?? 0), $trip->driver_name ?? 'No driver named', 'Driver', $trip->amounts['driver']);

            foreach ($trip->amounts['helpers'] as $helper) {
                $add('crew|' . mb_strtolower($helper['name']), $helper['name'], 'Crew', $helper['amount']);
            }
        }

        return collect($people)->sortBy([['role', 'desc'], ['name', 'asc']])->values();
    }
}
