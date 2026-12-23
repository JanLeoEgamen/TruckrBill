<?php

namespace App\Support\Dashboard;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

// A month of deliveries, counted per day. `?month=2026-12` picks the month (anything else means this
// one). A trucker account only sees its own company.
class TripCalendar
{
    // What a day shows: kind => label.
    public const KINDS = [
        'planned' => 'Planned',
        'road' => 'On the road',
        'done' => 'Delivered',
    ];

    public static function forUser(User $user): array
    {
        $scope = \App\Support\CompanyScope::for($user, 'view trips');
        $asked = request()->query('month');
        $month = is_string($asked) && preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $asked)
            ? Carbon::createFromFormat('!Y-m', $asked)
            : now()->startOfMonth();

        $start = $month->copy()->startOfWeek(Carbon::SUNDAY);
        $end = $month->copy()->endOfMonth()->endOfWeek(Carbon::SATURDAY);

        $rows = DB::table('trips')
            ->where('status', '!=', 'cancelled')
            // A day links to the Trips list, which leaves archived trips out: count the same.
            ->whereNull('archived_at')
            ->when($scope !== null, fn (Builder $query) => \App\Support\CompanyScope::apply($query, 'trucker_id', $scope))
            ->whereBetween('delivery_date', [$start->toDateString(), $end->toDateString() . ' 23:59:59'])
            ->groupBy('delivery_date', 'status')
            ->selectRaw('delivery_date, status, count(*) as total')
            ->get();

        $days = [];

        foreach ($rows as $row) {
            $date = substr($row->delivery_date, 0, 10);
            $kind = match ($row->status) {
                'dispatched' => 'road',
                'closed' => 'done',
                default => 'planned',
            };
            $days[$date][$kind] = ($days[$date][$kind] ?? 0) + (int) $row->total;
        }

        return ['month' => $month, 'start' => $start, 'end' => $end, 'days' => $days];
    }
}
