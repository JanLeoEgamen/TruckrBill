<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsCharge;
use App\Http\Controllers\Concerns\ScopesToTrucker;
use App\Models\Incident;
use App\Models\Masterlist;
use App\Models\Setting;
use App\Models\StopDocument;
use App\Models\StopFileType;
use App\Models\Trip;
use App\Support\CrewPay;
use App\Support\MapPins;
use App\Support\Notifier;
use App\Support\RuleViolation;
use App\Support\TableCache;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;

// Steps 3 and 4: the trucker confirms a trip, the depot sends the truck out, marks each store and
// closes the trip. Every action posts a normal form and comes back to the page.
class TripController extends Controller implements HasMiddleware
{
    use ReadsCharge;
    use ScopesToTrucker;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:view trips|confirm trips', only: ['index', 'show', 'signature', 'position']),
            new Middleware('permission:confirm trips', only: ['confirm', 'confirmMany', 'decline', 'askRate']),
            new Middleware('permission:confirm trips|manage trips', only: ['driver']),
            new Middleware('permission:manage trips', only: ['rate', 'reassign', 'cancel', 'unassigned', 'assign', 'assignMany', 'dispose', 'undispose']),
            // Changing what a trip is paid takes seeing it: the depot has "manage trips" but not "view rates".
            new Middleware('permission:view rates', only: ['rate']),
            new Middleware('permission:manage trips|dispatch trips', only: ['addStop', 'findStore', 'removeStop', 'pay']),
            new Middleware('permission:dispatch trips', only: ['dispatchTrip', 'results', 'close']),
            new Middleware('permission:archive trips', only: ['archive', 'unarchive']),
        ];
    }

    // The columns that say what a trip is paid. A person without "view rates" (the depot) gets the trip with them
    // emptied, so a view that forgets to check the permission still shows nothing.
    private const RATE_COLUMNS = ['rate', 'rate_basis', 'requested_rate', 'rate_request_reason', 'driver_pay', 'crew_pay'];

    private function withoutRates(object $row): object
    {
        foreach (self::RATE_COLUMNS as $column) {
            if (property_exists($row, $column)) {
                $row->{$column} = null;
            }
        }

        return $row;
    }

    public function index(Request $request)
    {
        $scope = $this->truckerScope($request->user(), 'view trips');
        $showRates = $request->user()->can('view rates');
        $status = $this->queryText($request, 'status');
        $from = $this->queryDate($request, 'from');
        $to = $this->queryDate($request, 'to');

        // A plain visit (the menu, "Back to trips") opens on this week, Monday to Sunday. Any link that carries a
        // filter keeps every date: the work queue's "Pending" must not hide last week's trips, and the page's own
        // links always send `from` / `to` (empty = all dates), so choosing all dates is never turned back into a week.
        $weekDefault = $request->query() === [];

        if ($weekDefault) {
            $from = now()->startOfWeek(Carbon::MONDAY)->toDateString();
            $to = now()->endOfWeek(Carbon::SUNDAY)->toDateString();
        }

        $filters = [
            'status' => array_key_exists((string) $status, Trip::STATUSES) ? $status : null,
            'search' => $this->queryText($request, 'search'),
            'from' => $from,
            'to' => $to,
            'depot' => $this->queryId($request, 'depot'),
            // A trucker account has one company: there is nothing to choose.
            'trucker' => $scope === null ? $this->queryId($request, 'trucker') : null,
            // "Without a rate" would tell the depot which trips have none: only for whoever sees rates.
            'rate' => $showRates && in_array($this->queryText($request, 'rate'), ['none', 'asked'], true) ? $this->queryText($request, 'rate') : null,
            // Finished trips that were archived are left out of the list unless asked for (the Archived chip).
            'archived' => $request->query('archived') === '1',
        ];

        $trips = Trip::paginate($scope, $filters);

        if (! $showRates) {
            $trips->getCollection()->each(fn (object $trip) => $this->withoutRates($trip));
        }

        $counts = Trip::countsByStatus($scope, $filters);
        $canPick = $request->user()->can('confirm trips') && in_array($filters['status'], [null, 'pending'], true);
        // A trip with no stops cannot be confirmed, so it is not ticked either.
        $shown = $canPick ? $trips->getCollection()->where('status', 'pending')->where('stops_count', '>', 0)->pluck('id')->all() : [];

        return view('trips.index', [
            'trips' => $trips,
            'counts' => $counts,
            'archivedCount' => Trip::archivedCount($scope, $filters),
            // The button to the waiting stops is only drawn for `manage trips`, so only they pay for the query.
            'waitingStops' => $request->user()->can('manage trips') ? Trip::unassignedCount() : 0,
            'canPick' => $canPick,
            // Pending trips "Select all" ticks beyond this page. Asked only when there are some.
            'elsewhere' => $canPick && ($counts['pending'] ?? 0) > count($shown) ? Trip::otherPending($scope, $filters, $shown) : collect(),
            'filters' => $filters,
            // The dates are the week we filled in, not something the person chose (the empty page says so).
            'weekDefault' => $weekDefault,
            'depots' => TableCache::remember(['depots'], 'options.depots', fn () => Masterlist::options('depots', 'name')),
            'truckers' => $scope === null
                ? TableCache::remember(['truckers'], 'options.truckers', fn () => Masterlist::options('truckers', 'company_name'))
                : [],
        ]);
    }

    public function show(Request $request, $id)
    {
        $trip = $this->trip($request, (int) $id);
        $user = $request->user();
        $canManage = $user->can('manage trips');

        $stops = Trip::stops((int) $trip->id);
        $maps = Setting::maps();
        $mapPins = $maps['enabled'] && $trip->status !== 'cancelled' ? MapPins::forTrip($trip, $stops, true) : null;
        $live = $mapPins && $this->mayWatch($user) ? Setting::live() : null;
        $showRates = $user->can('view rates');
        // Worked out before the amounts are emptied: the depot never gets it, the page only needs to know it has none.
        $pay = $trip->is_internal && $showRates ? CrewPay::amounts($trip) : null;

        if (! $showRates) {
            $this->withoutRates($trip);
            $stops->each(fn (object $stop) => $this->withoutRates($stop));
        }

        return view('trips.show', [
            'trip' => $trip,
            // The archive card: for whoever holds `archive trips`, on a trip of any status (by hand there is no status rule).
            'canArchive' => $user->can('archive trips'),
            // Whether the daily run would take it too (a finished trip): the card words its advice by it.
            'finished' => Trip::archivable((object) array_merge((array) $trip, ['archived_at' => null])),
            // The map: picked fields only (MapPins::forTrip), and none at all when maps are off in the settings.
            // The truck and its trail are added only when live position is on and this viewer's kind may see it.
            'maps' => $maps,
            'mapPins' => $live && $live['enabled'] ? MapPins::withLive($mapPins, $trip, true) : $mapPins,
            'liveUrl' => $live && $live['enabled'] && $trip->status === 'dispatched' ? route('trips.position', $trip->id) : null,
            'liveEvery' => $live['interval'] ?? 60,
            // When the driver pressed I arrived (and where): shown to whoever may watch the truck, while that button is on.
            'arrivals' => $this->mayWatch($user) && Setting::live()['arrived'],
            // The Close trip button waits for the driver's Start trip while that button is on (Trip::awaitsStart).
            'awaitsStart' => Trip::awaitsStart($trip),
            // When the driver pressed Start trip (and where): the same people, while that button is on.
            'startedShown' => $this->mayWatch($user) && Setting::live()['started'],
            // Internal trips: the pay, who can be the driver, and what happens to the pay after closing.
            'pay' => $pay,
            'drivers' => $trip->is_internal && $user->canAny(['manage trips', 'dispatch trips'])
                ? DB::table('drivers')->whereNull('deleted_at')->where('trucker_id', $trip->trucker_id)->where('role', 'Driver')->orderBy('name')->pluck('name', 'id')
                : collect(),
            'afterClose' => $trip->is_internal ? ($trip->pay_mode ?? Setting::internalAfterClose()) : 'bill',
            'stops' => $stops,
            'documents' => StopDocument::forStops($stops->pluck('id')->all()),
            // Every file type; each stop picks its own by its store's sale type, counter type and mother account.
            'fileTypes' => StopFileType::all(),
            // For the "Report an incident" window.
            'incidents' => $user->canAny(['view incidents', 'report incidents', 'resolve incidents'])
                ? Incident::forTrip((int) $trip->id, $this->truckerScope($user, 'view incidents'))
                : collect(),
            // The pick on the trip of an outside trucker: its own company's drivers, for the trucker and for Logistics.
            'driverChoices' => ! $trip->is_internal && in_array($trip->status, Trip::DRIVER_EDITABLE, true) && $user->canAny(['confirm trips', 'manage trips'])
                ? DB::table('drivers')->whereNull('deleted_at')->where('trucker_id', $trip->trucker_id)->where('role', 'Driver')->orderBy('name')->pluck('name', 'id')
                : null,
            'trucks' => $canManage && in_array($trip->status, Trip::OPEN, true)
                ? DB::table('trucks')->whereNull('deleted_at')->orderBy('plate_number')->pluck('plate_number', 'id')
                : collect(),
        ]);
    }

    /* -------- The trucker's answer -------- */

    public function confirm(Request $request, $id)
    {
        $this->trip($request, (int) $id);

        // Only a Pending trip can be confirmed. One the depot sent out before the trucker answered stays tagged
        // "Not confirmed by trucker" (Trip::awaitsConfirmation): the truck is already out, so there is nothing left to confirm.
        return $this->attempt((int) $id, ['pending'], function (object $locked) use ($request, $id) {
            // Checked under the row lock, with the status: a trip with no stores has nothing to drive.
            if (! DB::table('trip_stops')->where('trip_id', $locked->id)->exists()) {
                throw new RuleViolation('This trip has no stores yet, so it cannot be confirmed.');
            }

            Trip::update((int) $id, ['status' => 'confirmed', 'confirmed_by' => $request->user()->id, 'confirmed_at' => now(), 'reason' => null]);
        }, 'Trip confirmed.', null, fn () => $this->toTrips($request), 'trip-confirmed');
    }

    // The trips ticked on the list, in one press. One that is not Pending any more (or belongs to
    // another company) is left as it is, and the rest still go through.
    public function confirmMany(Request $request)
    {
        $ids = array_unique(array_map('intval', $request->validate(
            ['trips' => ['required', 'array', 'max:' . Trip::CONFIRM_MAX], 'trips.*' => ['integer']],
            ['trips.required' => 'Tick at least one trip first.'],
        )['trips']));

        $done = Trip::confirmMany($ids, $this->truckerScope($request->user(), 'view trips'), (int) $request->user()->id);

        if ($done === 0) {
            return back()->withErrors(['trip' => 'Nothing was confirmed: those trips have moved on. Reload the page to see where they are now.']);
        }

        $left = count($ids) - $done;

        return back()->with('success', $done . ($done === 1 ? ' trip confirmed.' : ' trips confirmed.')
            . ($left ? ' ' . $left . ($left === 1 ? ' was left as it is: it has' : ' were left as they are: they have') . ' moved on.' : ''))
            ->with('celebrate', 'trip-confirmed');
    }

    public function decline(Request $request, $id)
    {
        $trip = $this->trip($request, (int) $id);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']])['reason'];

        return $this->attempt((int) $id, ['pending'], function (object $locked) use ($id, $reason) {
            Trip::update((int) $id, ['status' => 'declined', 'reason' => $reason, 'requested_rate' => null, 'rate_request_reason' => null]);
            // Kept apart: reassigning the trip wipes who declined it.
            DB::table('trip_declines')->insert(['trip_id' => $locked->id, 'trucker_id' => $locked->trucker_id, 'reason' => $reason, 'created_at' => now()]);
        }, 'Trip declined.', fn () => $this->tellStaff($trip, 'trip_declined', 'declined a trip', $reason), fn () => $this->toTrips($request));
    }

    // A request for another rate is a NOTE on the trip: it does not stop it. The trucker still confirms (or declines) the
    // trip and it goes on, and the rate is adjusted when the trip is billed (the bill shows the request to Logistics).
    // It can be sent again, which replaces the note, until the trip is on a bill: then the bill's own *Request adjustment* is the way.
    public function askRate(Request $request, $id)
    {
        $trip = $this->trip($request, (int) $id);
        $validated = $request->validate([
            'requested_rate' => ['required', 'numeric', 'decimal:0,2', 'min:1', 'max:' . Trip::MAX_RATE],
            'reason' => ['required', 'string', 'max:500'],
        ], [], ['requested_rate' => 'new rate']);

        return $this->attempt((int) $id, ['pending', 'confirmed', 'dispatched', 'closed'], function (object $locked) use ($id, $validated) {
            if ($locked->bill_id) {
                throw new RuleViolation('This trip is on a bill. Use Request adjustment on the bill.');
            }

            if ($locked->is_internal) {
                throw new RuleViolation('This is our own truck: it is paid from the salary matrix.');
            }

            Trip::update((int) $id, ['requested_rate' => $validated['requested_rate'], 'rate_request_reason' => $validated['reason']]);
        }, 'Your rate request was saved. Logistics answers it when the trip is billed.', fn () => $this->tellStaff($trip, 'trip_rate_requested', 'asked for another rate', $validated['reason']), fn () => $this->toTrips($request));
    }

    // Who drives this trip. A trip starts with its truck's usual driver; the trucker (own company) or Logistics
    // can pick another driver of the company for this trip only, so a driver who covers another truck still
    // sees it on their phone. Our own trucks name the driver on the pay form.
    public function driver(Request $request, $id)
    {
        $trip = $this->trip($request, (int) $id);
        $data = $request->validate([
            'driver_id' => ['nullable', 'integer', Rule::exists('drivers', 'id')->whereNull('deleted_at')->where('role', 'Driver')->where('trucker_id', $trip->trucker_id)],
        ], [], ['driver_id' => 'driver']);

        return $this->attempt((int) $id, Trip::DRIVER_EDITABLE, function (object $locked) use ($data) {
            if ($locked->is_internal) {
                throw new RuleViolation('This is our own truck. Name the driver in the pay card instead.');
            }

            Trip::update((int) $locked->id, ['driver_id' => $data['driver_id'] ?? null]);
        }, 'Driver saved.');
    }

    /* -------- Logistics -------- */

    // A rate typed here answers the trucker's request too (the request is a note on the trip, see askRate).
    public function rate(Request $request, $id)
    {
        $this->trip($request, (int) $id);
        $rate = $request->validate(['rate' => ['required', 'numeric', 'decimal:0,2', 'min:1', 'max:' . Trip::MAX_RATE]], [], ['rate' => 'trip rate'])['rate'];

        return $this->attempt((int) $id, [...Trip::OPEN, 'dispatched', 'closed'], function (object $locked) use ($id, $rate) {
            if ($locked->bill_id) {
                throw new RuleViolation('This trip is on a bill. Change the rate on the bill.');
            }

            if ($locked->is_internal) {
                throw new RuleViolation('This is our own truck. Change the driver and crew pay instead.');
            }

            Trip::update((int) $id, ['rate' => $rate, 'rate_locked' => true, 'rate_basis' => Trip::BASIS_TYPED, 'requested_rate' => null, 'rate_request_reason' => null]);
        }, 'Rate saved.');
    }

    // Give the trip to another truck (after a decline, or a breakdown). The new trucker must confirm.
    public function reassign(Request $request, $id)
    {
        $this->trip($request, (int) $id);
        $truckId = (int) $request->validate(['truck_id' => ['required', 'integer']], [], ['truck_id' => 'truck'])['truck_id'];
        $truck = DB::table('trucks')->join('truckers', 'truckers.id', '=', 'trucks.trucker_id')
            ->whereNull('trucks.deleted_at')->where('trucks.id', $truckId)->first(['trucks.*', 'truckers.fleet']);

        if (! $truck) {
            return back()->withErrors(['truck_id' => 'That truck does not exist any more.']);
        }

        $internal = $truck->fleet === 'Internal';

        return $this->attempt((int) $id, Trip::OPEN, function () use ($id, $truck, $internal) {
            Trip::update((int) $id, [
                'truck_id' => $truck->id, 'truck_type_id' => $truck->truck_type_id, 'trucker_id' => $truck->trucker_id, 'driver_id' => $truck->driver_id,
                'status' => $internal ? 'confirmed' : 'pending', 'reason' => null, 'requested_rate' => null, 'rate_request_reason' => null, 'rate_locked' => false,
                'confirmed_by' => null, 'confirmed_at' => $internal ? now() : null,
                'is_internal' => $internal, 'driver_pay' => null, 'crew_pay' => null,
            ]);
            Trip::reprice((int) $id);
        }, $internal ? 'Truck changed.' : 'Truck changed. The trucker has to confirm.',
            $internal ? null : fn () => $this->tellTrucker(Trip::find((int) $id), 'trip_scheduled', 'You have a new trip'));
    }

    // The trip will not happen. Its stores stay on it, as a record. The person picks what else happens to them
    // (`stores`): `cancelled` (default) = nothing, they are not waiting for a truck; `waiting` = each store also
    // goes to the waiting stops as a new stop, like a backload, so the trip keeps its own record of it.
    public function cancel(Request $request, $id)
    {
        $trip = $this->trip($request, (int) $id);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'stores' => ['nullable', 'in:cancelled,waiting']]);
        $waiting = ($data['stores'] ?? 'cancelled') === 'waiting';

        return $this->attempt((int) $id, Trip::OPEN, function () use ($id, $data, $waiting) {
            Trip::update((int) $id, ['status' => 'cancelled', 'reason' => $data['reason']]);

            if ($waiting) {
                $again = DB::table('trip_stops')->where('trip_id', (int) $id)->orderBy('id')->get()->map(fn ($stop) => [
                    'trip_id' => null, 'store_id' => $stop->store_id, 'depot_id' => $stop->depot_id,
                    'delivery_date' => $stop->delivery_date, 'remarks' => $stop->remarks,
                    'created_at' => now(), 'updated_at' => now(),
                ])->all();

                if ($again) {
                    DB::table('trip_stops')->insert($again);
                }
            }
        }, $waiting ? 'Trip cancelled. Its stores are waiting for a truck.' : 'Trip cancelled.', fn () => $this->tellTrucker($trip, 'trip_cancelled', 'A trip was cancelled'),
            fn () => $waiting ? $this->toWaitingStops($request) : $this->toTrips($request));
    }

    // Hide a finished trip from the Trips list. It stays on its bill, in the reports and behind the Archived filter; nothing
    // else about it changes. The rule is re-checked under the lock (Trip::archive).
    public function archive(Request $request, $id)
    {
        $this->trip($request, (int) $id);

        return $this->attempt((int) $id, array_keys(Trip::STATUSES), fn (object $locked) => Trip::archive($locked, $request->user()->id),
            'Trip archived. It is under the Archived filter of the Trips page.', link: fn () => $this->toTrips($request));
    }

    // Bring an archived trip back to the list. The daily archive run leaves it alone from then on.
    public function unarchive(Request $request, $id)
    {
        $this->trip($request, (int) $id);

        return $this->attempt((int) $id, array_keys(Trip::STATUSES), fn (object $locked) => Trip::unarchive($locked), 'Trip brought back to the list.');
    }

    // Internal trips: who drove and helped, and (Logistics) the amounts themselves when the salary
    // matrix has none or a person knows better.
    public function pay(Request $request, $id)
    {
        $trip = $this->trip($request, (int) $id);
        $canPrice = $request->user()->can('manage trips') && $request->user()->can('view rates');

        $data = $request->validate([
            'driver_id' => ['nullable', 'integer', Rule::exists('drivers', 'id')->whereNull('deleted_at')->where('trucker_id', $trip->trucker_id)],
            'helper' => ['nullable', 'string', 'max:150'],
            'driver_pay' => ['nullable', 'numeric', 'min:0', 'max:99999999', 'required_with:crew_pay'],
            'crew_pay' => ['nullable', 'numeric', 'min:0', 'max:99999999', 'required_with:driver_pay'],
        ], [], ['driver_id' => 'driver', 'driver_pay' => 'driver amount', 'crew_pay' => 'crew amount']);

        return $this->attempt((int) $id, ['pending', 'confirmed', 'dispatched', 'closed'], function (object $locked) use ($data, $canPrice) {
            if (! $locked->is_internal) {
                throw new RuleViolation('This trip is not on our own truck.');
            }

            if ($locked->bill_id) {
                throw new RuleViolation('This trip is on a bill. Change the amount on the bill.');
            }

            $changes = [
                'driver_id' => $data['driver_id'] ?? null,
                'helper' => trim((string) ($data['helper'] ?? '')) ?: null,
            ];

            // The form comes filled in: only a changed amount counts as typed.
            $typed = $canPrice && isset($data['driver_pay'], $data['crew_pay'])
                && ($locked->driver_pay === null || (float) $data['driver_pay'] !== (float) $locked->driver_pay || (float) $data['crew_pay'] !== (float) $locked->crew_pay);

            if ($typed) {
                $changes += ['driver_pay' => $data['driver_pay'], 'crew_pay' => $data['crew_pay'], 'rate_locked' => true, 'rate_basis' => Trip::BASIS_TYPED];
            }

            Trip::update((int) $locked->id, $changes);
            Trip::recost((int) $locked->id);
        }, 'Pay saved.');
    }

    /* -------- Stops -------- */

    // The suggestions of the Add stop box: the same search as Add trip, for whoever may add a stop.
    public function findStore(Request $request, $id)
    {
        $this->trip($request, (int) $id);

        return ScheduleController::lookupStores($request);
    }

    public function addStop(Request $request, $id)
    {
        $trip = $this->trip($request, (int) $id);
        $code = trim($request->validate(['store_code' => ['required', 'string', 'max:30']])['store_code']);
        $store = DB::table('stores')->whereNull('deleted_at')->where('code', $code)->first();

        if (! $store) {
            return back()->withErrors(['store_code' => 'There is no store with the code ' . $code . '.']);
        }

        return $this->attempt((int) $id, ['pending', 'confirmed'], function () use ($trip, $store) {
            if (DB::table('trip_stops')->where('trip_id', $trip->id)->where('store_id', $store->id)->exists()) {
                throw new RuleViolation('That store is already on this trip.');
            }

            DB::table('trip_stops')->insert([
                'trip_id' => $trip->id, 'store_id' => $store->id, 'depot_id' => $trip->depot_id,
                'delivery_date' => $trip->delivery_date, 'created_at' => now(), 'updated_at' => now(),
            ]);
            Trip::reprice((int) $trip->id);
        }, 'Stop added.');
    }

    public function removeStop(Request $request, $id, $stop)
    {
        $this->trip($request, (int) $id);

        // `waiting` (the default, as before): the stop waits for another truck. `removed`: it is taken off the trip and kept
        // on record, out of the waiting list and its counts (like a stop sent away); Put back returns it to the waiting list.
        $data = $request->validate(['how' => ['nullable', 'in:waiting,' . Trip::REMOVED], 'note' => ['nullable', 'string', 'max:500']]);
        $removed = ($data['how'] ?? 'waiting') === Trip::REMOVED;
        $note = trim((string) ($data['note'] ?? ''));

        return $this->attempt((int) $id, ['pending', 'confirmed'], function () use ($id, $stop, $removed, $note, $request) {
            $moved = DB::table('trip_stops')->where('id', (int) $stop)->where('trip_id', (int) $id)
                ->update(['trip_id' => null, 'updated_at' => now()] + ($removed ? [
                    'disposition' => Trip::REMOVED, 'disposition_depot_id' => null, 'disposition_note' => $note !== '' ? $note : null,
                    'disposed_at' => now(), 'disposed_by' => $request->user()->id,
                ] : []));

            if (! $moved) {
                throw new RuleViolation('That stop is not on this trip.');
            }

            Trip::reprice((int) $id);
        }, $removed ? 'Stop removed. It is kept under Sent away on the waiting stops.' : 'Stop removed. It is waiting for a truck.',
            link: fn () => $removed ? $this->toastLink($request, ['manage trips'], 'View sent away', route('trips.unassigned', ['view' => 'sent'])) : $this->toWaitingStops($request));
    }

    public function unassigned(Request $request)
    {
        $depot = $this->queryId($request, 'depot');
        $search = $this->queryText($request, 'search');
        $kind = $this->queryText($request, 'kind');
        $kind = isset(Trip::WAITING[$kind]) ? $kind : null;
        $handled = $request->query('view') === 'sent';
        $stops = Trip::unassignedStops($depot, $search, $kind, $handled);

        return view('trips.unassigned', [
            'stops' => $stops,
            // The stores of a trip that was backloaded whole come together (not in "Sent away", which is a record).
            'blocks' => $handled ? collect() : Trip::waitingBlocks($stops),
            'depot' => $depot,
            'search' => $search,
            'kind' => $kind,
            // "Sent away": the stops that went to Transpotify or back to the farm, kept on record.
            'handled' => $handled,
            'sentCount' => DB::table('trip_stops')->whereNull('trip_id')->whereNotNull('disposition')->count(),
            'allDepots' => DB::table('depots')->whereNull('deleted_at')->orderBy('name')->pluck('name', 'id'),
            'depots' => Trip::unassignedByDepot(),
            // The trips each depot can take them: one query per depot that has waiting stops.
            'tripsByDepot' => $stops->pluck('depot_id')->unique()
                ->mapWithKeys(fn ($depotId) => [$depotId => Trip::openForDepot((int) $depotId)]),
        ]);
    }

    // The truck's place and the route it drove, as JSON, for the trip page's map to poll while the trip is on the road.
    // 404 unless live position is on and this viewer may see it (staff, or also the trip's own company: System Configuration).
    public function position(Request $request, $id)
    {
        // The map polls: it must not eat a flash message that is waiting for the next page.
        $request->session()->reflash();

        $trip = $this->trip($request, (int) $id);

        abort_unless(Setting::maps()['enabled'] && Setting::live()['enabled'] && $this->mayWatch($request->user()), 404);

        $pins = MapPins::withLive(['truck' => null, 'trail' => []], $trip, true);

        return response()->json([
            'status' => 'success',
            'onRoad' => $trip->status === 'dispatched',
            'truck' => $pins['truck'],
            'trail' => $pins['trail'],
        ])->header('Cache-Control', 'no-store, private');
    }

    // Staff (everyone who can see all trips) may watch the truck; a trucker's account only when the setting says so.
    private function mayWatch(\App\Models\User $user): bool
    {
        return $this->truckerScope($user, 'view trips') === null || Setting::live()['audience'] === 'company';
    }

    public function assign(Request $request, $id)
    {
        $tripId = (int) $request->validate(['trip_id' => ['required', 'integer']], [], ['trip_id' => 'trip'])['trip_id'];

        return $this->attempt($tripId, ['pending', 'confirmed'], function (object $trip) use ($id) {
            if (! Trip::assignStops($trip, [(int) $id])) {
                throw new RuleViolation('That stop is no longer waiting, belongs to another depot, or its store is already on this trip.');
            }
        }, 'Stop put on the trip.', link: fn () => $this->toTrip($request, $tripId));
    }

    // The stops ticked on the waiting list, onto one trip in one press. One that is not waiting any
    // more (or belongs to another depot) is left where it is, and the rest still go.
    public function assignMany(Request $request)
    {
        $data = $request->validate(
            ['trip_id' => ['required', 'integer'], 'stops' => ['required', 'array', 'max:' . Trip::WAITING_MAX], 'stops.*' => ['integer']],
            ['stops.required' => 'Tick at least one stop first.'],
            ['trip_id' => 'trip'],
        );
        $tripId = (int) $data['trip_id'];
        $ids = array_unique(array_map('intval', $data['stops']));
        $done = 0;

        try {
            Trip::change($tripId, ['pending', 'confirmed'], function (object $trip) use ($ids, &$done) {
                $done = Trip::assignStops($trip, $ids);

                if (! $done) {
                    throw new RuleViolation('Those stops are no longer waiting, belong to another depot, or their stores are already on this trip.');
                }
            });
        } catch (RuleViolation $violation) {
            return back()->withErrors(['trip' => $violation->getMessage()]);
        }

        $left = count($ids) - $done;

        return back()->with('success', $done . ($done === 1 ? ' stop' : ' stops') . ' put on the trip.'
            . ($left ? ' ' . $left . ($left === 1 ? ' was left as it is: it has' : ' were left as they are: they have') . ' moved on, or the trip already has the store.' : ''))
            ->with('toast_link', $this->toTrip($request, $tripId));
    }

    // Waiting stops sent somewhere other than a trip: Transpotify (another logistics app) or back to the farm, to the
    // depot picked. They leave the list and stay on record. One that is no longer waiting is left alone and counted.
    public function dispose(Request $request)
    {
        $data = $request->validate([
            'stops' => ['required', 'array', 'max:' . Trip::WAITING_MAX],
            'stops.*' => ['integer'],
            'how' => ['required', 'in:' . implode(',', array_keys(Trip::DISPOSITIONS))],
            'depot_id' => ['nullable', 'required_if:how,returned', 'integer', Rule::exists('depots', 'id')->whereNull('deleted_at')],
            'note' => ['nullable', 'string', 'max:500'],
        ], ['stops.required' => 'Choose at least one stop first.', 'depot_id.required_if' => 'Choose the depot it returns to.'], ['depot_id' => 'depot']);

        $ids = array_values(array_unique(array_map('intval', $data['stops'])));
        $done = Trip::dispose($ids, $data['how'], isset($data['depot_id']) ? (int) $data['depot_id'] : null, $data['note'] ?? null, (int) $request->user()->id);

        if (! $done) {
            return back()->withErrors(['stops' => 'Those stops are no longer waiting.'])->withInput();
        }

        $left = count($ids) - $done;

        return back()->with('success', $done . ($done === 1 ? ' stop' : ' stops') . ' ' . ($data['how'] === 'transpotify' ? 'sent to Transpotify.' : 'returned to the farm.')
            . ($left ? ' ' . $left . ($left === 1 ? ' was left as it is: it is' : ' were left as they are: they are') . ' no longer waiting.' : ''));
    }

    // Puts sent-away stops back in the waiting list.
    public function undispose(Request $request)
    {
        $data = $request->validate(['stops' => ['required', 'array', 'max:' . Trip::WAITING_MAX], 'stops.*' => ['integer']], ['stops.required' => 'Choose at least one stop first.']);
        $done = Trip::undispose(array_values(array_unique(array_map('intval', $data['stops']))));

        if (! $done) {
            return back()->withErrors(['stops' => 'Those stops are not sent away any more.']);
        }

        return back()->with('success', $done . ($done === 1 ? ' stop is' : ' stops are') . ' waiting for a truck again.');
    }

    /* -------- The depot -------- */

    // The driver signs on screen, then the truck leaves. (`dispatch` is taken by Laravel.)
    public function dispatchTrip(Request $request, $id)
    {
        $trip = $this->trip($request, (int) $id);
        $data = $request->validate(['signature' => ['required', 'string', 'max:300000']], ['signature.required' => 'The driver has to sign first.'])['signature'];

        // Only a PNG drawn by the signature pad: the bytes are checked, not the label on them.
        $png = Str::startsWith($data, 'data:image/png;base64,') ? base64_decode(substr($data, 22), true) : false;

        if ($png === false || ! Str::startsWith($png, "\x89PNG\r\n\x1a\n")) {
            return back()->withErrors(['signature' => 'The signature could not be read. Sign again.']);
        }

        $path = 'signatures/' . Str::uuid() . '.png';
        Storage::disk('local')->put($path, $png);

        // A Pending trip can be sent out too, when the truck is loaded and the trucker has not answered: it is tagged, and the
        // depot ticks a box to say so, so it is never done by one press. Read under the lock, told about after it is saved.
        $unconfirmed = false;

        $response = $this->attempt((int) $id, ['confirmed', 'pending'], function (object $locked) use ($request, $id, $path, &$unconfirmed) {
            if (! DB::table('trip_stops')->where('trip_id', (int) $id)->exists()) {
                throw new RuleViolation('Add a stop before dispatching.');
            }

            $unconfirmed = $locked->status === 'pending';

            if ($unconfirmed && ! $request->boolean('without_confirmation')) {
                throw new RuleViolation('The trucker has not confirmed this trip. Tick the box to dispatch it anyway.');
            }

            Trip::update((int) $id, [
                'status' => 'dispatched', 'signature_path' => $path, 'dispatched_by' => $request->user()->id, 'dispatched_at' => now(),
                'dispatched_unconfirmed' => $unconfirmed,
            ]);
        }, 'Truck dispatched.', function () use ($trip, &$unconfirmed) {
            if ($unconfirmed) {
                $this->tellTrucker($trip, 'trip_dispatched_unconfirmed', 'A trip was dispatched before you confirmed it');
            }
        }, fn () => $this->toTrips($request), 'trip-dispatched');

        if (DB::table('trips')->where('id', (int) $id)->value('signature_path') !== $path) {
            Storage::disk('local')->delete($path);
        }

        return $response;
    }

    public function signature(Request $request, $id)
    {
        $trip = $this->trip($request, (int) $id);
        abort_unless($trip->signature_path && Storage::disk('local')->exists($trip->signature_path), 404);

        return Storage::disk('local')->response($trip->signature_path);
    }

    // Served, Backload or Cancelled, one answer per store. Saving only some is fine. The moment the last store is
    // answered and everything closing asks for is in place, the trip closes by itself (the page sends it this way
    // too, so nobody has to press Close trip). When something is still missing (a file, a note, the driver's Start
    // trip) the answers are only saved, and the message says what is left.
    public function results(Request $request, $id)
    {
        $this->trip($request, (int) $id);
        $answers = $this->deliveryAnswers($request);
        $closed = false;
        $left = null;

        return $this->attempt((int) $id, ['dispatched'], function (object $locked) use ($request, $id, $answers, &$closed, &$left) {
            $this->saveAnswers((int) $id, $answers);

            // Not every store is answered yet: nothing to close, and nothing to explain.
            if (DB::table('trip_stops')->where('trip_id', (int) $id)->whereNull('result')->exists()) {
                return;
            }

            $left = $this->closeBlocker($locked, (int) $id);

            if ($left === null) {
                $this->finishClose($request, (int) $id);
                $closed = true;
            }
        // The message, the button and the milestone depend on what the change did, so they are closures taking `$closed`
        // by reference: an arrow function would copy it now, before the change has run.
        }, function () use (&$closed, &$left) {
            return $closed ? 'Every store is answered, so the trip is closed.' : ($left ? 'Delivery results saved. The trip is not closed yet. ' . $left : 'Delivery results saved.');
        }, link: function () use ($request, $id, &$closed) {
            return $closed ? $this->afterClosing($request, (int) $id) : null;
        }, celebrate: function () use (&$closed) {
            return $closed ? 'trip-closed' : null;
        });
    }

    // Every store has a result: the trip is done and waits for the weekly billing. A backload
    // goes back to the waiting list as a new stop; the trip keeps its own record of it.
    // The page sends the answers along, so one press saves them and closes.
    public function close(Request $request, $id)
    {
        $this->trip($request, (int) $id);
        $answers = $this->deliveryAnswers($request);

        return $this->attempt((int) $id, ['dispatched'], function (object $locked) use ($request, $id, $answers) {
            // A trip that was never started cannot end. Checked first, so the answers are not saved for a refused close.
            if (Trip::awaitsStart($locked)) {
                throw new RuleViolation(self::START_FIRST);
            }

            $this->saveAnswers((int) $id, $answers);

            if ($why = $this->closeBlocker($locked, (int) $id)) {
                throw new RuleViolation($why);
            }

            $this->finishClose($request, (int) $id);
        }, 'Trip closed.', link: fn () => $this->afterClosing($request, (int) $id), celebrate: 'trip-closed');
    }

    private const START_FIRST = 'The driver has not pressed Start trip yet. A trip cannot be closed before it is started.';

    // Why this trip cannot be closed right now, in the words the depot reads, or null when it can. Reads only: call it
    // inside the trip's lock, after the answers are saved. Both ways of closing ask it, so they can never disagree.
    private function closeBlocker(object $locked, int $id): ?string
    {
        if (Trip::awaitsStart($locked)) {
            return self::START_FIRST;
        }

        $stops = DB::table('trip_stops')->where('trip_id', $id)->get();

        if ($stops->contains(fn ($stop) => $stop->result === null)) {
            return 'Mark every store Served, Backload or Cancelled first.';
        }

        // A cancelled store says why (a file is welcome, never required): the depot's word is all the record has of it.
        $unexplained = $stops->filter(fn ($stop) => $stop->result === 'cancelled' && trim((string) $stop->remarks) === '');

        if ($unexplained->isNotEmpty()) {
            return 'Write a note for every Cancelled store first. Missing: ' . DB::table('stores')->whereIn('id', $unexplained->pluck('store_id'))->orderBy('name')->pluck('name')->implode(', ') . '.';
        }

        // A served store needs a file (the signed receipt, a photo); a backload does not.
        $missing = StopDocument::servedWithout($id);

        if ($missing->isNotEmpty()) {
            return 'Upload a file for every Served store first. Missing: ' . $missing->implode(', ') . '.';
        }

        return null;
    }

    // The writes of closing, once closeBlocker() found nothing in the way. Inside the trip's lock.
    private function finishClose(Request $request, int $id): void
    {
        $stops = DB::table('trip_stops')->where('trip_id', $id)->get();

        $again = $stops->where('result', 'backload')->map(fn ($stop) => [
            'trip_id' => null, 'store_id' => $stop->store_id, 'depot_id' => $stop->depot_id,
            'delivery_date' => $stop->delivery_date, 'remarks' => Trip::BACKLOAD_NOTE . ($stop->remarks ?: 'to be delivered again'),
            // Where it came back from: the waiting page groups the stores of a trip that was backloaded whole.
            'backload_of_trip_id' => $id,
            'created_at' => now(), 'updated_at' => now(),
        ])->values()->all();

        if ($again) {
            DB::table('trip_stops')->insert($again);
        }

        // A cancelled store is not part of the trip: the trip is paid the highest of the stores that were not cancelled.
        if ($stops->contains(fn ($stop) => $stop->result === 'cancelled')) {
            Trip::dropCancelledFromRate($id);
        }

        // Fixed now: a later change of the setting never bills a trip that was already paid.
        $mode = DB::table('trips')->where('id', $id)->value('is_internal') ? Setting::internalAfterClose() : null;

        Trip::update($id, ['status' => 'closed', 'closed_by' => $request->user()->id, 'closed_at' => now(), 'pay_mode' => $mode]);
    }

    /* -------- Helpers -------- */

    private function deliveryAnswers(Request $request): array
    {
        return $request->validate([
            'results' => ['nullable', 'array'],
            'results.*' => ['required', 'in:' . implode(',', Trip::RESULTS)],
            'remarks' => ['nullable', 'array'],
            'remarks.*' => ['nullable', 'string', 'max:500'],
        ]);
    }

    // Call inside the trip's lock. A stop of another trip is never touched.
    private function saveAnswers(int $tripId, array $answers): void
    {
        $results = $answers['results'] ?? [];
        $remarks = $answers['remarks'] ?? [];

        foreach (array_keys($results + $remarks) as $stopId) {
            $changes = ['updated_at' => now()];

            if (isset($results[$stopId])) {
                $changes['result'] = $results[$stopId];
            }

            if (array_key_exists($stopId, $remarks)) {
                $changes['remarks'] = $remarks[$stopId];
            }

            DB::table('trip_stops')->where('id', (int) $stopId)->where('trip_id', $tripId)->update($changes);
        }
    }

    private function trip(Request $request, int $id): object
    {
        $trip = Trip::find($id) ?? abort(404);
        $this->ensureOwn($request->user(), 'view trips', $trip);

        return $trip;
    }

    private function toTrips(Request $request): ?array
    {
        return $this->toastLink($request, ['view trips', 'confirm trips'], 'View trips', route('trips.index'));
    }

    private function toTrip(Request $request, int $id): ?array
    {
        return $this->toastLink($request, ['view trips', 'confirm trips'], 'View trip', route('trips.show', $id));
    }

    private function toWaitingStops(Request $request): ?array
    {
        return $this->toastLink($request, ['manage trips'], 'View waiting stops', route('trips.unassigned'));
    }

    // A backload waits for a new truck: whoever can give it one is taken there.
    private function afterClosing(Request $request, int $id): ?array
    {
        $backload = DB::table('trip_stops')->where('trip_id', $id)->where('result', 'backload')->exists();

        return ($backload ? $this->toWaitingStops($request) : null) ?? $this->toTrips($request);
    }

    // Run a state change under a lock, tell people after it is saved, and go back to the page.
    // `$link` gives the toast's button (Controller::toastLink), asked only when the change was saved.
    // $celebrate names a milestone (ui/celebrate.js): the page plays a short effect over the toast. Only for a
    // change that finished something, never for a refusal (that returns above).
    private function attempt(int $id, array $statuses, Closure $change, string|Closure $done, ?Closure $after = null, ?Closure $link = null, string|Closure|null $celebrate = null): RedirectResponse
    {
        try {
            Trip::change($id, $statuses, $change);
        } catch (RuleViolation $violation) {
            return back()->withErrors(['trip' => $violation->getMessage()]);
        }

        if ($after) {
            $after();
        }

        // A message or a milestone that depends on what the change did is a closure, asked once it has been saved.
        return back()->with('success', $done instanceof Closure ? $done() : $done)->with('toast_link', $link ? $link() : null)
            ->with('celebrate', $celebrate instanceof Closure ? $celebrate() : $celebrate);
    }

    private function tellStaff(object $trip, string $type, string $what, string $reason): void
    {
        // A request for another rate goes to whoever adjusts the bill (Logistics), and only if they see rates: its words can quote a price.
        $to = $type === 'trip_rate_requested' ? ['permission' => 'adjust bills', 'also' => 'view rates'] : ['permission' => 'manage trips'];

        Notifier::work($type, $to, $trip->company_name . ' ' . $what,
            $trip->plate_number . ', ' . substr($trip->delivery_date, 0, 10) . ': ' . $reason, route('trips.show', $trip->id, false), (int) $trip->id);
    }

    private function tellTrucker(object $trip, string $type, string $title): void
    {
        Notifier::work($type, ['trucker_id' => (int) $trip->trucker_id], $title,
            $trip->plate_number . ', ' . substr($trip->delivery_date, 0, 10), route('trips.show', $trip->id, false), (int) $trip->id);
    }
}
