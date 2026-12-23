<?php

namespace App\Models;

use App\Support\CrewPay;
use App\Support\RateFinder;
use App\Support\RuleViolation;
use App\Support\SalaryFinder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// Trips and their stops. Static query builder methods. Every change of state goes through change(),
// which locks the trip and re-checks its status inside the transaction.
class Trip
{
    public const STATUSES = [
        'pending' => 'Pending',
        'confirmed' => 'Confirmed',
        'declined' => 'Declined',
        'dispatched' => 'Dispatched',
        'closed' => 'Closed',
        'cancelled' => 'Cancelled',
    ];

    // What happens next, in plain words, for the trip's page.
    public const HINTS = [
        'pending' => 'Waiting for the trucker to confirm the trip.',
        'confirmed' => 'Waiting for the depot to dispatch the truck.',
        'declined' => 'Waiting for Logistics to give it to another truck, or cancel it.',
        'dispatched' => 'The truck is out. The depot marks each store, then closes the trip.',
        'closed' => 'Delivered. It goes on the next weekly bill.',
        'cancelled' => 'This trip will not happen. Its stores were cancelled with it, or put in the waiting stops.',
    ];

    // Where a rate came from when nothing priced it (`trips.rate_basis`; a price list or the salary matrix writes its own words).
    public const BASIS_TYPED = 'Set by Logistics';

    public const BASIS_REQUESTED = "Trucker's request, accepted on the bill";

    // The most a person can type as one trip's rate: a slipped key (3,600,000 for 3,600) is refused.
    public const MAX_RATE = 1000000;

    // Before the truck leaves: the stops and the truck can still change.
    public const OPEN = ['pending', 'confirmed', 'declined'];

    // While the trip can still be driven, its driver can be changed (an outside trucker's trip; our own name it on the pay form).
    public const DRIVER_EDITABLE = ['pending', 'confirmed', 'dispatched'];

    // Why a stop waits for a truck: it came back from a trip, or it was taken off one. The stops of
    // a cancelled trip stay on it and wait only when the person chose so (a waiting copy is made).
    // What the depot can say of a store on a trip. Only a backload goes back to the waiting stops; a cancelled store stays
    // on the trip as a record and takes no part in its rate.
    public const RESULTS = ['served', 'backload', 'cancelled'];

    public const WAITING = ['backload' => 'Backload', 'unassigned' => 'Unassigned'];

    // Where a waiting stop can go instead of a trip. It leaves the waiting list and stays on record
    // (trip_stops.disposition): nothing is sent to Transpotify, it only says where the stop went.
    public const DISPOSITIONS = ['transpotify' => 'Sent to Transpotify', 'returned' => 'Returned to farm'];

    // A stop taken off a trip with "Remove it" (not "waiting for a truck") is the same record, one more kind: it is not a
    // choice of the waiting stops page (DISPOSITIONS is what that page accepts), only a label there.
    public const REMOVED = 'removed';
    public const DISPOSITION_LABELS = self::DISPOSITIONS + ['removed' => 'Removed from a trip'];

    // Closing a trip starts the remarks of the waiting copy of a backload with this: it is what
    // tells the two kinds apart.
    public const BACKLOAD_NOTE = 'Backload: ';

    // A tracking link stops working this many days after the trip is completed or cancelled.
    public const SHARE_DAYS = 7;

    // A driver's page shows completed trips of this many days back, and at most DRIVER_MAX trips.
    public const DRIVER_PAST_DAYS = 14;

    public const DRIVER_MAX = 60;

    // The most trips one bulk confirm takes.
    public const CONFIRM_MAX = 500;

    // The most waiting stops shown, and so the most one bulk assign takes.
    public const WAITING_MAX = 300;

    protected static function query(): Builder
    {
        return DB::table('trips')
            ->join('trucks', 'trucks.id', '=', 'trips.truck_id')
            ->join('truckers', 'truckers.id', '=', 'trips.trucker_id')
            ->join('depots', 'depots.id', '=', 'trips.depot_id')
            // The trip's own type, not the truck's: what it was made and priced as.
            ->join('truck_types', 'truck_types.id', '=', 'trips.truck_type_id')
            ->leftJoin('drivers', 'drivers.id', '=', 'trips.driver_id')
            ->select([
                'trips.*', 'trucks.plate_number', 'truck_types.name as truck_type', 'truckers.company_name',
                'depots.name as depot_name', 'drivers.name as driver_name',
                'depots.latitude as depot_latitude', 'depots.longitude as depot_longitude',
            ]);
    }

    public static function find(int $id): ?object
    {
        return self::query()->where('trips.id', $id)->first();
    }

    public static function findByShareToken(string $token): ?object
    {
        return self::query()->where('trips.share_token', $token)->first();
    }

    // A cancelled trip takes no more changes, so its last one is when it was cancelled.
    public static function shareEnded(object $trip): bool
    {
        $over = match ($trip->status) {
            'closed' => $trip->closed_at,
            'cancelled' => $trip->updated_at,
            default => null,
        };

        return $over !== null && Carbon::parse($over)->addDays(self::SHARE_DAYS)->isPast();
    }

    // A trip on the road that has a driver and was never started cannot be closed, while the Start trip button is on
    // (System Configuration -> Maps). With no driver named nobody could press it, and with the button off the rule is off
    // too, so neither case is ever stuck. Works on a trip row as `find()` and `change()` give it.
    public static function awaitsStart(object $trip): bool
    {
        return $trip->status === 'dispatched' && $trip->driver_id !== null && $trip->started_at === null && Setting::live()['started'];
    }

    // The depot sent the truck out before the trucker answered, and the trucker has not answered since: the tag on the trip.
    // Works on a trip row as `find()` and `change()` give it. Once confirmed the flag stays (the history), the tag goes.
    public static function awaitsConfirmation(object $trip): bool
    {
        return (bool) $trip->dispatched_unconfirmed && $trip->confirmed_at === null && in_array($trip->status, ['dispatched', 'closed'], true);
    }

    // A trip can be archived when nothing is left to do on it: it was cancelled, or it is closed and its bill is paid and
    // closed, or it is closed on our own truck that is not billed (pay summary / shown only). A closed trip with a bill
    // still open could be released from it (a disapproved bill frees its trips), so it waits. Works on a trip row as
    // `find()` and `change()` give it; the same rule as whereArchivable().
    public static function archivable(object $trip): bool
    {
        if ($trip->archived_at !== null) {
            return false;
        }

        if ($trip->status === 'cancelled') {
            return true;
        }

        if ($trip->status !== 'closed') {
            return false;
        }

        if ($trip->bill_id !== null) {
            return DB::table('bills')->where('id', $trip->bill_id)->value('status') === 'closed';
        }

        return (bool) $trip->is_internal && in_array($trip->pay_mode, ['summary', 'show'], true);
    }

    // The SQL of archivable(), for the daily run. $query reads `trips` (a join is fine).
    public static function whereArchivable(Builder $query): Builder
    {
        return $query->whereNull('trips.archived_at')->where(fn (Builder $any) => $any
            ->where('trips.status', 'cancelled')
            ->orWhere(fn (Builder $closed) => $closed->where('trips.status', 'closed')->where(fn (Builder $paid) => $paid
                ->whereIn('trips.bill_id', DB::table('bills')->where('status', 'closed')->select('id'))
                ->orWhere(fn (Builder $own) => $own->whereNull('trips.bill_id')->where('trips.is_internal', true)->whereIn('trips.pay_mode', ['summary', 'show'])))));
    }

    // Hide one trip BY HAND (permission `archive trips`): any status, a pending or a dispatched trip too, because it is only a
    // flag (billing, the dashboards, the driver page and the tracking link do not read it). Only the daily run is limited to
    // finished trips (archivable() / whereArchivable()). Call inside change(): it re-checks under the lock.
    public static function archive(object $trip, ?int $by): void
    {
        if ($trip->archived_at !== null) {
            throw new RuleViolation('This trip is already archived.');
        }

        self::update((int) $trip->id, ['archived_at' => now(), 'archived_by' => $by]);
    }

    // Bring a trip back to the list. It is marked so the daily run leaves it alone.
    public static function unarchive(object $trip): void
    {
        if ($trip->archived_at === null) {
            throw new RuleViolation('This trip is not archived.');
        }

        self::update((int) $trip->id, ['archived_at' => null, 'archived_by' => null, 'unarchived_at' => now()]);
    }

    // The daily run: archive what is archivable and delivered more than $days days ago, and was never brought back by a
    // person. ONE statement, so a second run (or a click meanwhile) cannot archive anything twice. Returns how many.
    public static function archiveOlderThan(int $days): int
    {
        return (int) self::whereArchivable(DB::table('trips'))
            ->whereNull('trips.unarchived_at')
            ->whereDate('trips.delivery_date', '<', today()->subDays($days)->toDateString())
            ->update(['archived_at' => now(), 'archived_by' => null, 'updated_at' => now()]);
    }

    // The trips a driver may see on their phone: confirmed ones from today on (a cancelled one too, so
    // nobody drives for nothing), any that are out, and the last DRIVER_PAST_DAYS days of completed ones.
    // A trip nobody has confirmed yet is not for the driver. Rows hold the rate: the caller picks fields.
    public static function forDriver(int $driverId): Collection
    {
        $today = today()->toDateString();
        $since = today()->subDays(self::DRIVER_PAST_DAYS)->toDateString();

        return self::query()
            ->where('trips.driver_id', $driverId)
            ->where(fn (Builder $any) => $any
                ->where(fn (Builder $next) => $next->whereIn('trips.status', ['confirmed', 'dispatched', 'cancelled'])->whereDate('trips.delivery_date', '>=', $today))
                ->orWhere('trips.status', 'dispatched')
                ->orWhere(fn (Builder $done) => $done->where('trips.status', 'closed')->whereDate('trips.delivery_date', '>=', $since)))
            ->orderBy('trips.delivery_date')
            ->orderBy('trips.id')
            ->limit(self::DRIVER_MAX)
            ->get();
    }

    // The stops of several trips in ONE query: trip id => its stops, in order.
    public static function stopsOf(array $tripIds): Collection
    {
        if ($tripIds === []) {
            return collect();
        }

        return self::stopQuery()->whereIn('trip_stops.trip_id', $tripIds)->orderBy('trip_stops.id')->get()->groupBy('trip_id');
    }

    // One page of trips. $truckerId narrows to one company (a trucker account); null = everyone.
    public static function paginate(int|array|null $truckerId, array $filters): LengthAwarePaginator
    {
        return self::archiveScope(self::filtered(self::query(), $truckerId, $filters), $filters)
            ->selectSub(DB::table('trip_stops')->selectRaw('count(*)')->whereColumn('trip_id', 'trips.id'), 'stops_count')
            ->when($filters['status'] ?? null, fn (Builder $q, $status) => $q->where('trips.status', $status))
            ->orderByDesc('trips.delivery_date')
            ->orderBy('trucks.plate_number')
            ->paginate(20)
            ->withQueryString();
    }

    // status => how many trips match the other filters, for the numbers on the status chips.
    public static function countsByStatus(int|array|null $truckerId, array $filters): array
    {
        $query = DB::table('trips')
            ->join('trucks', 'trucks.id', '=', 'trips.truck_id')
            ->join('truckers', 'truckers.id', '=', 'trips.trucker_id');

        return self::archiveScope(self::filtered($query, $truckerId, $filters), $filters)
            ->groupBy('trips.status')
            ->selectRaw('trips.status, count(*) as total')
            ->pluck('total', 'status')
            ->all();
    }

    // How many archived trips match the other filters (any status): the number on the Archived chip.
    public static function archivedCount(int|array|null $truckerId, array $filters): int
    {
        $query = DB::table('trips')
            ->join('trucks', 'trucks.id', '=', 'trips.truck_id')
            ->join('truckers', 'truckers.id', '=', 'trips.trucker_id');

        return (int) self::filtered($query, $truckerId, $filters)->whereNotNull('trips.archived_at')->count();
    }

    // The list shows live trips, or with `archived` only the archived ones. Every other reader of trips is unaffected.
    // The one exception is the rate filter (`rate=none` / `rate=asked`): those lists back the "no rate" reminder, the rate
    // requests of the work queue and the billing run's warning, and a trip with no rate blocks billing whether or not someone
    // archived it, so it keeps showing there (marked Archived). The status counts follow the same rule as the list.
    private static function archiveScope(Builder $query, array $filters): Builder
    {
        if (! empty($filters['archived'])) {
            return $query->whereNotNull('trips.archived_at');
        }

        return ! empty($filters['rate']) ? $query : $query->whereNull('trips.archived_at');
    }

    // Trips with a trucker's request for another rate that nobody has answered: the note is still on the trip, the trip is not
    // declined or cancelled, and it is not on a bill (yet) or its bill can still take a new rate (a bill the trucker has
    // confirmed closes that door, see BillController::tripRate).
    public static function whereRateAsked(Builder $query): Builder
    {
        return $query
            ->whereNotNull('trips.requested_rate')
            ->whereNotIn('trips.status', ['declined', 'cancelled'])
            ->where(fn (Builder $any) => $any
                ->whereNull('trips.bill_id')
                ->orWhereIn('trips.bill_id', DB::table('bills')->whereIn('status', ['waiting_trucker', 'returned'])->select('id')));
    }

    // Every filter but the status: search, delivery dates, depot, trucker, "no rate", "rate asked".
    private static function filtered(Builder $query, int|array|null $truckerId, array $filters): Builder
    {
        return $query
            ->when($truckerId !== null, fn (Builder $q) => \App\Support\CompanyScope::apply($q, 'trips.trucker_id', $truckerId))
            ->when($filters['trucker'] ?? null, fn (Builder $q, $id) => $q->where('trips.trucker_id', $id))
            ->when($filters['depot'] ?? null, fn (Builder $q, $id) => $q->where('trips.depot_id', $id))
            ->when($filters['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('trips.delivery_date', '>=', $date))
            ->when($filters['to'] ?? null, fn (Builder $q, $date) => $q->whereDate('trips.delivery_date', '<=', $date))
            ->when($filters['rate'] ?? null, fn (Builder $q, $rate) => $rate === 'asked' ? self::whereRateAsked($q) : $q->whereNull('trips.rate'))
            ->when($filters['search'] ?? null, function (Builder $q, $search) {
                $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)) . '%';
                $q->where(fn (Builder $any) => $any
                    ->whereRaw("LOWER(trucks.plate_number) LIKE ? ESCAPE '!'", [$like])
                    ->orWhereRaw("LOWER(truckers.company_name) LIKE ? ESCAPE '!'", [$like]));
            });
    }

    public static function stops(int $tripId): Collection
    {
        return self::stopQuery()->where('trip_stops.trip_id', $tripId)->orderBy('trip_stops.id')->get();
    }

    // Stops waiting to be put on a truck, of one depot, one kind (WAITING) and / or matching a store.
    // $handled lists the stops sent away (Transpotify, back to the farm) instead of the waiting ones.
    public static function unassignedStops(?int $depotId = null, ?string $search = null, ?string $kind = null, bool $handled = false): Collection
    {
        return self::stopQuery()
            ->whereNull('trip_stops.trip_id')
            ->when($handled, fn (Builder $q) => $q->whereNotNull('trip_stops.disposition'), fn (Builder $q) => $q->whereNull('trip_stops.disposition'))
            ->when($handled, fn (Builder $q) => $q
                ->leftJoin('depots as sent_to', 'sent_to.id', '=', 'trip_stops.disposition_depot_id')
                ->leftJoin('users as sent_by', 'sent_by.id', '=', 'trip_stops.disposed_by')
                ->addSelect('sent_to.name as disposition_depot_name', DB::raw(User::fullNameSql('sent_by') . ' as disposed_by_name')))
            ->when($depotId, fn (Builder $q) => $q->where('trip_stops.depot_id', $depotId))
            ->when($kind === 'backload', fn (Builder $q) => $q->where('trip_stops.remarks', 'like', self::BACKLOAD_NOTE . '%'))
            ->when($kind === 'unassigned', fn (Builder $q) => $q->where(fn (Builder $any) => $any
                ->whereNull('trip_stops.remarks')
                ->orWhere('trip_stops.remarks', 'not like', self::BACKLOAD_NOTE . '%')))
            ->when($search, function (Builder $q) use ($search) {
                $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)) . '%';
                $q->where(fn (Builder $any) => $any
                    ->whereRaw("LOWER(stores.name) LIKE ? ESCAPE '!'", [$like])
                    ->orWhereRaw("LOWER(stores.code) LIKE ? ESCAPE '!'", [$like]));
            })
            ->when($handled,
                fn (Builder $q) => $q->orderByDesc('trip_stops.disposed_at')->orderByDesc('trip_stops.id'),
                fn (Builder $q) => $q->orderBy('trip_stops.delivery_date')->orderBy('trip_stops.id'))
            ->limit(self::WAITING_MAX)
            ->get();
    }

    // The depots that have stops waiting: id, name, how many, and how many of those are backloads.
    public static function unassignedByDepot(): Collection
    {
        return DB::table('trip_stops')
            ->join('depots', 'depots.id', '=', 'trip_stops.depot_id')
            ->whereNull('trip_stops.trip_id')
            ->whereNull('trip_stops.disposition')
            ->groupBy('depots.id', 'depots.name')
            ->orderBy('depots.name')
            ->selectRaw('depots.id, depots.name, count(*) as total, sum(case when trip_stops.remarks like ? then 1 else 0 end) as backload', [self::BACKLOAD_NOTE . '%'])
            ->get();
    }

    // The waiting list as blocks for the page: the stores of a trip that was backloaded WHOLE (every store that was not
    // cancelled came back, at least two of them still waiting) come together under that trip; every other stop is a block of
    // its own with `trip` null. A block sits where its first stop was, so the order of the list is kept.
    // Two queries at most, and none when nothing here is a backload.
    public static function waitingBlocks(Collection $stops): Collection
    {
        $origins = $stops->pluck('backload_of_trip_id')->filter()->unique()->values();

        if ($origins->isEmpty()) {
            return $stops->map(fn (object $stop) => (object) ['trip' => null, 'stops' => collect([$stop])])->values();
        }

        // Whole = the trip's stores that were not cancelled all came back.
        $came = DB::table('trip_stops')
            ->whereIn('trip_id', $origins)
            ->where(fn (Builder $q) => $q->whereNull('result')->orWhere('result', '!=', 'cancelled'))
            ->groupBy('trip_id')
            ->selectRaw("trip_id, count(*) as total, sum(case when result = 'backload' then 1 else 0 end) as backload")
            ->get()
            ->filter(fn (object $row) => (int) $row->total === (int) $row->backload)
            ->pluck('trip_id');

        $trips = self::query()->whereIn('trips.id', $came)->get()->keyBy('id');
        $blocks = collect();
        $grouped = [];

        foreach ($stops as $stop) {
            $trip = $trips->get($stop->backload_of_trip_id);

            if (! $trip) {
                $blocks->push((object) ['trip' => null, 'stops' => collect([$stop])]);
            } elseif (isset($grouped[$trip->id])) {
                $grouped[$trip->id]->stops->push($stop);
            } else {
                $blocks->push($grouped[$trip->id] = (object) ['trip' => $trip, 'stops' => collect([$stop])]);
            }
        }

        // One store of a trip is not a group: it goes back to a plain row.
        return $blocks->flatMap(fn (object $block) => $block->trip && $block->stops->count() < 2
            ? [(object) ['trip' => null, 'stops' => $block->stops]]
            : [$block])->values();
    }

    // How many stops wait for a truck, all depots: the number on the Trips page's Waiting stops button.
    public static function unassignedCount(): int
    {
        return (int) DB::table('trip_stops')->whereNull('trip_id')->whereNull('disposition')->count();
    }

    protected static function stopQuery(): Builder
    {
        return DB::table('trip_stops')
            ->join('stores', 'stores.id', '=', 'trip_stops.store_id')
            ->join('depots', 'depots.id', '=', 'trip_stops.depot_id')
            ->select([
                'trip_stops.*', 'stores.code as store_code', 'stores.name as store_name', 'stores.address',
                'stores.city', 'stores.province', 'stores.location', 'stores.sale_type', 'stores.counter_type', 'stores.is_mother_account', 'depots.name as depot_name',
                'stores.latitude', 'stores.longitude', 'stores.geo_source',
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

    // The Pending trips that match the list's filters but are not on the page: their ids (and rates,
    // for the total in the question), so what is confirmed is exactly what was counted.
    public static function otherPending(int|array|null $truckerId, array $filters, array $shown): Collection
    {
        $query = DB::table('trips')
            ->join('trucks', 'trucks.id', '=', 'trips.truck_id')
            ->join('truckers', 'truckers.id', '=', 'trips.trucker_id');

        return self::filtered($query, $truckerId, $filters)
            ->where('trips.status', 'pending')
            ->whereExists(self::hasStops())
            ->whereNotIn('trips.id', $shown)
            ->orderByDesc('trips.delivery_date')
            ->limit(self::CONFIRM_MAX - count($shown))
            ->get(['trips.id', 'trips.rate']);
    }

    // A trip with no stops has nothing to drive, so it cannot be confirmed. The correlated "has at least one stop" check
    // for whereExists(); $tripId is the trips.id column of the outer query.
    public static function hasStops(string $tripId = 'trips.id'): \Closure
    {
        return fn ($q) => $q->selectRaw('1')->from('trip_stops')->whereColumn('trip_stops.trip_id', $tripId);
    }

    // Confirm many at once; returns how many were. ONE update that re-checks the status itself, so it
    // is safe against a second click without locking first. $truckerId narrows as in paginate().
    public static function confirmMany(array $ids, int|array|null $truckerId, int $userId): int
    {
        return DB::table('trips')
            ->whereIn('id', $ids)
            ->where('status', 'pending')
            ->whereExists(self::hasStops())
            ->when($truckerId !== null, fn (Builder $q) => \App\Support\CompanyScope::apply($q, 'trucker_id', $truckerId))
            ->update(['status' => 'confirmed', 'confirmed_by' => $userId, 'confirmed_at' => now(), 'reason' => null, 'updated_at' => now()]);
    }

    public static function update(int $id, array $attributes): void
    {
        DB::table('trips')->where('id', $id)->update($attributes + ['updated_at' => now()]);
    }

    // Put waiting stops on a trip; returns how many went. Call inside change(): a stop taken by
    // someone else meanwhile, or of another depot, is left where it is.
    public static function assignStops(object $trip, array $stopIds): int
    {
        // A store goes on a trip once, as when it is added by code: one the trip already has stays
        // waiting, and so does a second ticked copy of the same store (the first one is taken).
        $have = array_flip(DB::table('trip_stops')->where('trip_id', $trip->id)->pluck('store_id')->map(fn ($id) => (int) $id)->all());
        $take = [];

        $candidates = DB::table('trip_stops')
            ->whereIn('id', $stopIds)
            ->whereNull('trip_id')
            ->whereNull('disposition')
            ->where('depot_id', $trip->depot_id)
            ->orderBy('id')
            ->pluck('store_id', 'id');

        foreach ($candidates as $stopId => $storeId) {
            if (! isset($have[(int) $storeId])) {
                $have[(int) $storeId] = true;
                $take[] = (int) $stopId;
            }
        }

        if ($take === []) {
            return 0;
        }

        $moved = DB::table('trip_stops')
            ->whereIn('id', $take)
            ->whereNull('trip_id')
            ->whereNull('disposition')
            ->where('depot_id', $trip->depot_id)
            ->update(['trip_id' => $trip->id, 'delivery_date' => $trip->delivery_date, 'result' => null, 'remarks' => null, 'updated_at' => now()]);

        if ($moved) {
            self::reprice((int) $trip->id);
        }

        return $moved;
    }

    // Sends waiting stops somewhere other than a trip. One that is no longer waiting (on a trip meanwhile, or
    // already sent away) is left alone; the count says how many were taken. $depotId is where a stop is
    // returned to (a depot that exists), and is kept only for that choice.
    public static function dispose(array $stopIds, string $how, ?int $depotId, ?string $note, int $userId): int
    {
        return DB::table('trip_stops')
            ->whereIn('id', $stopIds)
            ->whereNull('trip_id')
            ->whereNull('disposition')
            ->update([
                'disposition' => $how,
                'disposition_depot_id' => $how === 'returned' ? $depotId : null,
                'disposition_note' => $note !== null && trim($note) !== '' ? trim($note) : null,
                'disposed_at' => now(),
                'disposed_by' => $userId,
                'updated_at' => now(),
            ]);
    }

    // Puts sent-away stops back in the waiting list (a mistake, or Transpotify could not take them).
    public static function undispose(array $stopIds): int
    {
        return DB::table('trip_stops')
            ->whereIn('id', $stopIds)
            ->whereNull('trip_id')
            ->whereNotNull('disposition')
            ->update([
                'disposition' => null, 'disposition_depot_id' => null, 'disposition_note' => null,
                'disposed_at' => null, 'disposed_by' => null, 'updated_at' => now(),
            ]);
    }

    // Price every stop again and give the trip the highest one. A rate a person set stays.
    public static function reprice(int $tripId): void
    {
        $trip = self::find($tripId);

        if (! $trip || $trip->bill_id) {
            return;
        }

        if ($trip->is_internal) {
            self::repriceCrew($trip);

            return;
        }

        $finder = new RateFinder();
        $highest = null;
        $basis = null;

        foreach (self::stops($tripId) as $stop) {
            $found = $finder->explain((int) $trip->depot_id, (int) $trip->truck_type_id, $stop, $trip->delivery_date);
            $rate = $found['amount'] ?? null;
            DB::table('trip_stops')->where('id', $stop->id)->update(['rate' => $rate, 'rate_basis' => $found['basis'] ?? null]);

            // The trip is paid its highest stop, so that stop is where the trip's rate comes from. A cancelled store is not one.
            if ($stop->result !== 'cancelled' && $rate !== null && ($highest === null || $rate > $highest)) {
                $highest = $rate;
                $basis = $found['basis'];
            }
        }

        if (! $trip->rate_locked) {
            self::update($tripId, ['rate' => $highest, 'rate_basis' => $basis]);
        }
    }

    // A store the depot cancelled leaves the trip's rate: the highest rate of the others, as priced when the trip was made (the
    // stores' own rates are kept as they are). An internal trip is priced again from the salary matrix, which skips it too.
    // A rate a person set stays, and a trip already on a bill is left alone. No store left to be paid = no rate.
    public static function dropCancelledFromRate(int $tripId): void
    {
        $trip = self::find($tripId);

        if (! $trip || $trip->bill_id || $trip->rate_locked) {
            return;
        }

        if ($trip->is_internal) {
            self::repriceCrew($trip);

            return;
        }

        $best = DB::table('trip_stops')->where('trip_id', $tripId)->where('result', '<>', 'cancelled')->whereNotNull('rate')->orderByDesc('rate')->first(['rate', 'rate_basis']);

        self::update($tripId, ['rate' => $best->rate ?? null, 'rate_basis' => $best->rate_basis ?? null]);
    }

    // An internal trip is paid from the salary matrix: the highest driver and crew amounts of its
    // stops, unless a person typed them.
    private static function repriceCrew(object $trip): void
    {
        $finder = new SalaryFinder();
        $driver = null;
        $crew = null;
        $basis = null;
        $best = null;

        foreach (self::stops((int) $trip->id) as $stop) {
            $pay = $finder->find((int) $trip->depot_id, (int) $trip->truck_type_id, (object) [
                'name' => $stop->store_name, 'city' => $stop->city, 'province' => $stop->province, 'location' => $stop->location,
            ], $trip->delivery_date);

            DB::table('trip_stops')->where('id', $stop->id)->update([
                'rate' => $pay === null ? null : $pay['driver'] + $pay['crew'], 'rate_basis' => $pay['basis'] ?? null,
            ]);

            if ($pay !== null && $stop->result !== 'cancelled') {
                $driver = max($pay['driver'], $driver ?? 0);
                $crew = max($pay['crew'], $crew ?? 0);

                if ($best === null || $pay['driver'] + $pay['crew'] > $best) {
                    $best = $pay['driver'] + $pay['crew'];
                    $basis = $pay['basis'];
                }
            }
        }

        if (! $trip->rate_locked) {
            self::update((int) $trip->id, ['driver_pay' => $driver, 'crew_pay' => $crew, 'rate_basis' => $basis]);
        }

        self::recost((int) $trip->id);
    }

    // The rate of an internal trip is what its driver and helpers are paid.
    public static function recost(int $tripId): void
    {
        $trip = DB::table('trips')->where('id', $tripId)->first();

        self::update($tripId, ['rate' => CrewPay::amounts($trip)['total'] ?? null]);
    }
}
