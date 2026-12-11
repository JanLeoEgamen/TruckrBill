<?php

namespace App\Models;

use App\Support\RateFinder;
use App\Support\RuleViolation;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// Trips and their stops. Static query builder methods. Every change of state goes through change(),
// which locks the trip and re-checks its status inside the transaction.
class Trip
{
    public const STATUSES = [
        'pending' => 'Pending',
        'rate_requested' => 'Rate request',
        'confirmed' => 'Confirmed',
        'declined' => 'Declined',
        'dispatched' => 'Dispatched',
        'closed' => 'Closed',
        'cancelled' => 'Cancelled',
    ];

    // Before the truck leaves: the stops and the truck can still change.
    public const OPEN = ['pending', 'rate_requested', 'confirmed', 'declined'];

    protected static function query(): Builder
    {
        return DB::table('trips')
            ->join('trucks', 'trucks.id', '=', 'trips.truck_id')
            ->join('truckers', 'truckers.id', '=', 'trips.trucker_id')
            ->join('depots', 'depots.id', '=', 'trips.depot_id')
            ->leftJoin('drivers', 'drivers.id', '=', 'trips.driver_id')
            ->select([
                'trips.*', 'trucks.plate_number', 'trucks.truck_type', 'truckers.company_name',
                'depots.name as depot_name', 'drivers.name as driver_name',
            ]);
    }

    public static function find(int $id): ?object
    {
        return self::query()->where('trips.id', $id)->first();
    }

    // One page of trips. $truckerId narrows to one company (a trucker account); null = everyone.
    public static function paginate(?int $truckerId, array $filters): LengthAwarePaginator
    {
        return self::query()
            ->selectSub(DB::table('trip_stops')->selectRaw('count(*)')->whereColumn('trip_id', 'trips.id'), 'stops_count')
            ->when($truckerId !== null, fn (Builder $q) => $q->where('trips.trucker_id', $truckerId))
            ->when($filters['status'] ?? null, fn (Builder $q, $status) => $q->where('trips.status', $status))
            ->when($filters['date'] ?? null, fn (Builder $q, $date) => $q->whereDate('trips.delivery_date', $date))
            ->when($filters['search'] ?? null, function (Builder $q, $search) {
                $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)) . '%';
                $q->where(fn (Builder $any) => $any
                    ->whereRaw("LOWER(trucks.plate_number) LIKE ? ESCAPE '!'", [$like])
                    ->orWhereRaw("LOWER(truckers.company_name) LIKE ? ESCAPE '!'", [$like]));
            })
            ->orderByDesc('trips.delivery_date')
            ->orderBy('trucks.plate_number')
            ->paginate(20)
            ->withQueryString();
    }

    public static function stops(int $tripId): Collection
    {
        return self::stopQuery()->where('trip_stops.trip_id', $tripId)->orderBy('trip_stops.id')->get();
    }

    // Stops waiting to be put on a truck.
    public static function unassignedStops(): Collection
    {
        return self::stopQuery()->whereNull('trip_stops.trip_id')->orderBy('trip_stops.delivery_date')->orderBy('trip_stops.id')->limit(300)->get();
    }

    protected static function stopQuery(): Builder
    {
        return DB::table('trip_stops')
            ->join('stores', 'stores.id', '=', 'trip_stops.store_id')
            ->join('depots', 'depots.id', '=', 'trip_stops.depot_id')
            ->select([
                'trip_stops.*', 'stores.code as store_code', 'stores.name as store_name', 'stores.address',
                'stores.city', 'stores.province', 'stores.location', 'stores.sale_type', 'depots.name as depot_name',
            ]);
    }

    // Trips a stop can be moved to: same depot, not yet dispatched, today or later.
    public static function openForDepot(int $depotId): Collection
    {
        return self::query()
            ->where('trips.depot_id', $depotId)
            ->whereIn('trips.status', ['pending', 'confirmed'])
            ->orderBy('trips.delivery_date')
            ->orderBy('trucks.plate_number')
            ->limit(100)
            ->get();
    }

    // Lock the trip, check it is still in one of $statuses, run $change(trip). Throws RuleViolation.
    public static function change(int $id, array $statuses, Closure $change): void
    {
        DB::transaction(function () use ($id, $statuses, $change) {
            $trip = DB::table('trips')->where('id', $id)->lockForUpdate()->first();

            if (! $trip || ! in_array($trip->status, $statuses, true)) {
                throw new RuleViolation('This trip has moved on. Reload the page to see where it is now.');
            }

            $change($trip);
        });
    }

    public static function update(int $id, array $attributes): void
    {
        DB::table('trips')->where('id', $id)->update($attributes + ['updated_at' => now()]);
    }

    // Price every stop again and give the trip the highest one. A rate a person set stays.
    public static function reprice(int $tripId): void
    {
        $trip = self::find($tripId);

        if (! $trip || $trip->bill_id) {
            return;
        }

        $finder = new RateFinder();
        $highest = null;

        foreach (self::stops($tripId) as $stop) {
            $rate = $finder->find((int) $trip->depot_id, $trip->truck_type, $stop, $trip->delivery_date);
            DB::table('trip_stops')->where('id', $stop->id)->update(['rate' => $rate]);
            $highest = $rate === null ? $highest : max($rate, $highest ?? 0);
        }

        if (! $trip->rate_locked) {
            self::update($tripId, ['rate' => $highest]);
        }
    }
}
