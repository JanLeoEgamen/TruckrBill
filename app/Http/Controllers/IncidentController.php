<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsCharge;
use App\Http\Controllers\Concerns\ScopesToTrucker;
use App\Models\Bill;
use App\Models\Incident;
use App\Models\Masterlist;
use App\Models\Trip;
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
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

// Problems on a trip: reported from the trip page, followed up and resolved by staff. Without
// `view incidents` an account only reaches its own company's.
class IncidentController extends Controller implements HasMiddleware
{
    use ReadsCharge;
    use ScopesToTrucker;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:view incidents|report incidents|resolve incidents', only: ['index', 'show', 'photo']),
            new Middleware('permission:report incidents', only: ['store']),
            new Middleware('permission:resolve incidents', only: ['resolve', 'reopen']),
            new Middleware('permission:adjust bills', only: ['addCharge', 'removeCharge']),
        ];
    }

    public function index(Request $request)
    {
        $scope = $this->truckerScope($request->user(), 'view incidents');
        $status = $this->queryText($request, 'status');
        $type = $this->queryText($request, 'type');
        $filters = [
            'status' => array_key_exists((string) $status, Incident::STATUSES) ? $status : null,
            'type' => array_key_exists((string) $type, Incident::TYPES) ? $type : null,
            'search' => $this->queryText($request, 'search'),
            'from' => $this->queryDate($request, 'from'),
            'to' => $this->queryDate($request, 'to'),
            'trucker' => $scope === null ? $this->queryId($request, 'trucker') : null,
        ];

        return view('incidents.index', [
            'incidents' => Incident::paginate($scope, $filters),
            'counts' => Incident::countsByStatus($scope, $filters),
            'filters' => $filters,
            'truckers' => $scope === null
                ? TableCache::remember(['truckers'], 'options.truckers', fn () => Masterlist::options('truckers', 'company_name'))
                : [],
        ]);
    }

    public function show(Request $request, $id)
    {
        $incident = $this->incident($request, (int) $id);
        $user = $request->user();
        $scope = $this->truckerScope($user, 'view trips');

        // Money is for those who handle or receive bills, not for the depot.
        $seesCharges = $user->canAny(['adjust bills', 'view bills', 'confirm bills']);

        return view('incidents.show', [
            'incident' => $incident,
            'seesCharges' => $seesCharges,
            'glAccounts' => $this->glAccountOptions($user),
            'charges' => $seesCharges ? Bill::incidentCharges((int) $incident->id) : collect(),
            'photos' => Incident::photos($incident),
            // The trip may have moved to another company since: then this account cannot open it.
            'canOpenTrip' => $user->canAny(['view trips', 'confirm trips']) && ($scope === null || (int) $incident->trip_trucker_id === $scope),
        ]);
    }

    // Posted from the trip's page. {id} is the trip.
    public function store(Request $request, $id)
    {
        $user = $request->user();
        $trip = Trip::find((int) $id) ?? abort(404);
        $this->ensureOwn($user, 'view incidents', $trip);
        $scope = $this->truckerScope($user, 'view incidents');

        $input = $request->validate([
            'type' => ['required', 'in:' . implode(',', array_keys(Incident::TYPES))],
            'happened_at' => ['required', 'date', 'before_or_equal:now'],
            'store_id' => ['nullable', 'integer'],
            'gl_account_id' => ['nullable', 'integer', Rule::exists('gl_accounts', 'id')->whereNull('deleted_at')],
            'location' => ['nullable', 'string', 'max:200'],
            'description' => ['required', 'string', 'max:2000'],
            'photos' => ['nullable', 'array', 'max:' . Incident::PHOTOS_MAX],
            'photos.*' => ['file', 'mimes:jpeg,jpg,png,webp', 'max:8192'],
        ], [], ['happened_at' => 'date and time', 'store_id' => 'store', 'gl_account_id' => 'GL account', 'location' => 'place', 'description' => 'what happened', 'photos.*' => 'photo']);

        // Accounts belong to whoever handles bills: from anyone else the field is not taken.
        $glAccountId = $user->can('adjust bills') ? ($input['gl_account_id'] ?? null) : null;

        $photos = array_values(array_map(fn ($file) => $file->store('incidents', 'local'), $request->file('photos', [])));
        $incidentId = null;

        try {
            // The trip is locked so that it cannot be given to another truck while the report is written.
            Trip::change((int) $id, Incident::TRIP_STATUSES, function (object $locked) use ($input, $glAccountId, $photos, $scope, $user, &$incidentId) {
                if ($scope !== null && (int) $locked->trucker_id !== $scope) {
                    throw new RuleViolation('This trip is no longer yours.');
                }

                $storeId = isset($input['store_id']) ? (int) $input['store_id'] : null;

                if ($storeId && ! DB::table('trip_stops')->where('trip_id', $locked->id)->where('store_id', $storeId)->exists()) {
                    throw new RuleViolation('That store is not on this trip.');
                }

                $incidentId = Incident::create([
                    'trip_id' => $locked->id, 'truck_id' => $locked->truck_id, 'trucker_id' => $locked->trucker_id,
                    'store_id' => $storeId, 'type' => $input['type'], 'gl_account_id' => $glAccountId,
                    'happened_at' => Carbon::parse($input['happened_at'])->toDateTimeString(),
                    'location' => $input['location'] ?? null, 'description' => $input['description'],
                    'photos' => $photos ? json_encode($photos) : null, 'reported_by' => $user->id,
                ]);
            });
        } catch (RuleViolation $violation) {
            Storage::disk('local')->delete($photos);

            return back()->withErrors(['incident' => $violation->getMessage()])->withInput();
        }

        $incident = Incident::find($incidentId);
        $title = $incident->company_name . ': ' . Incident::TYPES[$incident->type];
        $body = $incident->plate_number . ', ' . Carbon::parse($incident->happened_at)->format('M j g:i A') . ': ' . Str::limit($incident->description, 150);
        $url = route('incidents.show', $incidentId, false);

        Notifier::work('incident_reported', ['permission' => 'resolve incidents'], $title, $body, $url, $incidentId);

        // Reported by staff: the company has not heard of it yet.
        if ($user->trucker_id === null) {
            Notifier::work('incident_reported', ['trucker_id' => (int) $incident->trucker_id], $title, $body, $url, $incidentId);
        }

        return back()->with('success', 'Incident reported. Logistics is told.')
            ->with('toast_link', $this->toastLink($request, ['view incidents', 'report incidents'], 'View incident', route('incidents.show', $incidentId)));
    }

    public function resolve(Request $request, $id)
    {
        $incident = $this->incident($request, (int) $id);
        $resolution = $request->validate(['resolution' => ['required', 'string', 'max:1000']], [], ['resolution' => 'what was done'])['resolution'];

        return $this->attempt((int) $id, 'open', [
            'status' => 'resolved', 'resolution' => $resolution, 'resolved_by' => $request->user()->id, 'resolved_at' => now(),
        ], 'Incident resolved.', function () use ($incident, $resolution) {
            Notifier::work('incident_resolved', ['trucker_id' => (int) $incident->trucker_id], 'Incident resolved: ' . Incident::TYPES[$incident->type],
                $incident->plate_number . ': ' . Str::limit($resolution, 150), route('incidents.show', $incident->id, false), (int) $incident->id);
        });
    }

    // Resolved too early: open again. What was written stays in the audit trail.
    public function reopen(Request $request, $id)
    {
        $this->incident($request, (int) $id);

        return $this->attempt((int) $id, 'resolved', [
            'status' => 'open', 'resolution' => null, 'resolved_by' => null, 'resolved_at' => null,
        ], 'Incident opened again.');
    }

    // A charge or deduction because of this incident. It goes on the bill of the trip.
    public function addCharge(Request $request, $id)
    {
        $incident = $this->incident($request, (int) $id);
        $charge = $this->chargeInput($request);

        try {
            $number = Bill::addIncidentCharge($incident, $charge, $request->user()->id);
        } catch (RuleViolation $violation) {
            return back()->withErrors(['incident' => $violation->getMessage()])->withInput();
        }

        return back()->with('success', $number ? 'Charge added to bill ' . $number . '.' : 'Charge saved. It goes on the bill when the trip is billed.');
    }

    public function removeCharge(Request $request, $id, $charge)
    {
        $this->incident($request, (int) $id);

        try {
            Bill::removeIncidentCharge((int) $id, (int) $charge, $request->user()->id);
        } catch (RuleViolation $violation) {
            return back()->withErrors(['incident' => $violation->getMessage()]);
        }

        return back()->with('success', 'Charge removed.');
    }

    public function photo(Request $request, $id, $file)
    {
        $path = Incident::photos($this->incident($request, (int) $id))[(int) $file] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }

    private function incident(Request $request, int $id): object
    {
        $incident = Incident::find($id) ?? abort(404);
        $this->ensureOwn($request->user(), 'view incidents', $incident);

        return $incident;
    }

    private function attempt(int $id, string $status, array $changes, string $done, ?Closure $after = null): RedirectResponse
    {
        try {
            Incident::change($id, $status, $changes);
        } catch (RuleViolation $violation) {
            return back()->withErrors(['incident' => $violation->getMessage()]);
        }

        if ($after) {
            $after();
        }

        return back()->with('success', $done);
    }
}
