<?php

namespace App\Support\Dashboard;

use App\Models\User;
use Illuminate\Support\Facades\DB;

// One line per trucking company over the weekly trend's 8 weeks: closed trips, what they cost, the
// stores that came back, and the trips it declined. Every company, and it shows money, so the card
// asks for "view bills".
class TruckerComparison
{
    public static function forUser(User $user): ?array
    {
        [$from, $to] = WeeklyTrend::range();
        $days = [$from->toDateString(), $to->toDateString() . ' 23:59:59'];

        $trips = DB::table('trips')
            ->where('status', 'closed')
            ->whereBetween('delivery_date', $days)
            ->groupBy('trucker_id')
            ->selectRaw('trucker_id, count(*) as trips_count, coalesce(sum(rate), 0) as amount')
            ->get()
            ->keyBy('trucker_id');

        $stops = DB::table('trip_stops')
            ->join('trips', 'trips.id', '=', 'trip_stops.trip_id')
            ->where('trips.status', 'closed')
            ->whereBetween('trips.delivery_date', $days)
            ->whereNotNull('trip_stops.result')
            ->groupBy('trips.trucker_id', 'trip_stops.result')
            ->selectRaw('trips.trucker_id, trip_stops.result, count(*) as total')
            ->get()
            ->groupBy('trucker_id');

        $declines = DB::table('trip_declines')
            ->where('created_at', '>=', $from)
            ->groupBy('trucker_id')
            ->selectRaw('trucker_id, count(*) as total')
            ->pluck('total', 'trucker_id');

        // A company that only declined is listed too.
        $ids = $trips->keys()->merge($declines->keys())->unique();

        if ($ids->isEmpty()) {
            return null;
        }

        $names = DB::table('truckers')->whereIn('id', $ids)->pluck('company_name', 'id');
        $canOpen = $user->can('view trips');

        $rows = $ids->map(function ($id) use ($trips, $stops, $declines, $names, $canOpen, $from, $to) {
            $results = $stops->get($id, collect());

            return [
                'name' => $names[$id] ?? '',
                'trips' => (int) ($trips[$id]->trips_count ?? 0),
                'cost' => (float) ($trips[$id]->amount ?? 0),
                'stops' => (int) $results->sum('total'),
                'backloads' => (int) $results->where('result', 'backload')->sum('total'),
                'declines' => (int) ($declines[$id] ?? 0),
                'url' => $canOpen
                    ? route('trips.index', ['trucker' => $id, 'from' => $from->toDateString(), 'to' => $to->toDateString()])
                    : null,
            ];
        });

        // Most trips first.
        return ['rows' => $rows->sortBy([['trips', 'desc'], ['declines', 'desc'], ['name', 'asc']])->values()->all()];
    }
}
