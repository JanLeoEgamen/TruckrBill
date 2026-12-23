<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsCharge;
use App\Http\Controllers\Concerns\ScopesToTrucker;
use App\Models\Bill;
use App\Models\Incident;
use App\Models\IncidentContest;
use App\Models\Masterlist;
use App\Models\Setting;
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

// Problems on a trip. The DEPOT files a report from the trip page, the DEPOT HEAD approves it (someone other than the filer)
// and only then is the company told and allowed to contest it once. LOGISTICS validates it, weighing the depot's report and the
// company's contest, and a MANAGER adds the bill charges of a validated report. Logistics also follows it up and resolves it.
// Without `view incidents` an account only reaches its own company's approved reports.
class IncidentController extends Controller implements HasMiddleware
{
    use ReadsCharge;
    use ScopesToTrucker;

    public static function middleware(): array
    {
        return [
            // approve, validate and charge are abilities answered by two keys (App\Support\Approvals): a permission and the approval matrix.
            new Middleware('any-ability:view incidents,report incidents,approve incidents,contest incidents,validate incidents,resolve incidents,charge incidents', only: ['index', 'show', 'photo', 'contestPhoto', 'file']),
            new Middleware('permission:report incidents', only: ['store']),
            new Middleware('permission:resolve incidents', only: ['resolve', 'reopen']),
            new Middleware('can:validate incidents', only: ['attachFiles']),
            new Middleware('can:charge incidents', only: ['addCharge', 'removeCharge']),
            new Middleware('can:approve incidents', only: ['approve', 'reject']),
            new Middleware('can:validate incidents', only: ['validateReport']),
            new Middleware('permission:contest incidents', only: ['contest']),
        ];
    }

    public function index(Request $request)
    {
        $scope = $this->truckerScope($request->user(), 'view incidents');
        $status = $this->queryText($request, 'status');
        $type = $this->queryText($request, 'type');
        $filters = [
            'status' => array_key_exists((string) $status, Incident::STATUSES) || in_array($status, Incident::FLOW_FILTERS, true) ? $status : null,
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
        $seesCharges = $user->canAny(['adjust bills', 'view bills', 'confirm bills', 'charge incidents']);
        $validated = Incident::validated($incident);

        $charges = $seesCharges ? Bill::incidentCharges((int) $incident->id) : collect();
        $contest = IncidentContest::forIncident((int) $incident->id);
        $filedByMe = (int) $incident->reported_by === (int) $user->id;
        $ownCompany = \App\Support\CompanyScope::owns($user, (int) $incident->trucker_id);
        $approved = in_array($incident->status, Incident::APPROVED, true);
        $contested = $contest?->status === 'open';

        return view('incidents.show', [
            'incident' => $incident,
            'seesCharges' => $seesCharges,
            'approved' => $approved,
            'validated' => $validated,
            // Where its charges are booked: one account for every incident (System Configuration, Billing).
            'incidentAccount' => Setting::incidentGlAccount(),
            'canPickAccount' => $user->can('edit settings'),
            'charges' => $charges,
            'contest' => $contest,
            'contestPhotos' => $contest ? IncidentContest::photos($contest) : [],
            // The depot head's turn, but never on a report they filed themselves.
            'canDecide' => $user->can('approve incidents') && $incident->status === 'pending' && ! $filedByMe,
            'filedByMe' => $filedByMe,
            'canContest' => $user->can('contest incidents') && $ownCompany && Incident::contestable($incident),
            // Logistics' turn: approved, not validated, and the company contested or its time is over.
            'waitsForValidation' => $approved && $incident->validated_at === null,
            'canValidate' => $user->can('validate incidents') && $approved && $incident->validated_at === null && ! $filedByMe
                && ($contested || $incident->contest_until === null || $incident->contest_until <= now()->toDateTimeString()),
            // A manager's turn: validated, and not yet charged or waived.
            'canCharge' => $user->can('charge incidents') && $validated,
            // Logistics' files on the report: everyone who can see the report sees them; Logistics adds more while it is approved.
            'files' => Incident::files($incident),
            'canAttach' => $user->can('validate incidents') && $approved && count(Incident::files($incident)) < Incident::FILES_MAX,
            'photos' => Incident::photos($incident),
            // The trip may have moved to another company since: then this account cannot open it.
            'canOpenTrip' => $user->canAny(['view trips', 'confirm trips']) && ($scope === null || \App\Support\CompanyScope::allows($scope, (int) $incident->trip_trucker_id)),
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
            'location' => ['nullable', 'string', 'max:200'],
            'description' => ['required', 'string', 'max:2000'],
            'photos' => ['nullable', 'array', 'max:' . Incident::PHOTOS_MAX],
            'photos.*' => ['file', 'mimes:jpeg,jpg,png,webp', 'max:8192'],
        ], [], ['happened_at' => 'date and time', 'store_id' => 'store', 'location' => 'place', 'description' => 'what happened', 'photos.*' => 'photo']);

        $photos = array_values(array_map(fn ($file) => $file->store('incidents', 'local'), $request->file('photos', [])));
        $incidentId = null;

        try {
            // The trip is locked so that it cannot be given to another truck while the report is written.
            Trip::change((int) $id, Incident::TRIP_STATUSES, function (object $locked) use ($input, $photos, $scope, $user, &$incidentId) {
                if (! \App\Support\CompanyScope::allows($scope, (int) $locked->trucker_id)) {
                    throw new RuleViolation('This trip is no longer yours.');
                }

                $storeId = isset($input['store_id']) ? (int) $input['store_id'] : null;

                if ($storeId && ! DB::table('trip_stops')->where('trip_id', $locked->id)->where('store_id', $storeId)->exists()) {
                    throw new RuleViolation('That store is not on this trip.');
                }

                $incidentId = Incident::create([
                    'trip_id' => $locked->id, 'truck_id' => $locked->truck_id, 'trucker_id' => $locked->trucker_id,
                    'store_id' => $storeId, 'type' => $input['type'],
                    'happened_at' => Carbon::parse($input['happened_at'])->toDateTimeString(),
                    'location' => $input['location'] ?? null, 'description' => $input['description'],
                    'photos' => $photos ? json_encode($photos) : null, 'reported_by' => $user->id,
                ]);
            });
        } catch (RuleViolation $violation) {
            Storage::disk('local')->delete($photos);

            return back()->withErrors(['incident' => $violation->getMessage()])->withInput();
        }

        // Nobody but the approvers hears of it yet: the company is told when it is approved.
        $incident = Incident::find($incidentId);
        $body = $incident->plate_number . ', ' . Carbon::parse($incident->happened_at)->format('M j g:i A') . ': ' . Str::limit($incident->description, 150);

        Notifier::work('incident_filed', ['permission' => 'approve incidents'], 'Incident to approve: ' . $incident->company_name . ', ' . Incident::TYPES[$incident->type],
            $body, route('incidents.show', $incidentId, false), $incidentId);

        return back()->with('success', 'Incident filed. The depot head approves it before the company is told.')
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

    // Approve a pending report (the depot head): the company is told and its time to contest it starts; Logistics is told that
    // a report will wait for its validation, and the depot that filed it hears it was approved.
    public function approve(Request $request, $id)
    {
        $incident = $this->incident($request, (int) $id);
        $days = Setting::incidentContestDays();

        try {
            Incident::decide((int) $id, true, $request->user()->id, null, $days);
        } catch (RuleViolation $violation) {
            return back()->withErrors(['incident' => $violation->getMessage()]);
        }

        $url = route('incidents.show', $incident->id, false);
        $title = $incident->company_name . ': ' . Incident::TYPES[$incident->type];
        $body = $incident->plate_number . ', ' . Carbon::parse($incident->happened_at)->format('M j g:i A') . ': ' . Str::limit($incident->description, 150);
        $until = $days > 0 ? ' You can contest it until ' . now()->addDays($days)->format('M j, g:i A') . '.' : '';

        Notifier::work('incident_reported', ['trucker_id' => (int) $incident->trucker_id], 'Incident reported on you: ' . Incident::TYPES[$incident->type], $body . $until, $url, (int) $incident->id);
        Notifier::work('incident_approved', ['permission' => 'validate incidents'], 'Incident to validate: ' . $title, $body . ($days > 0 ? ' The company can contest it for ' . $days . ' ' . Str::plural('day', $days) . '.' : ''), $url, (int) $incident->id);

        if ($incident->reported_by) {
            Notifier::work('incident_decided', ['user_id' => (int) $incident->reported_by], 'Incident approved: ' . $incident->company_name, $incident->plate_number . '. The company is told.', $url, (int) $incident->id);
        }

        return back()->with('success', $days > 0
            ? 'Incident approved. The company is told and can contest it for ' . $days . ' ' . Str::plural('day', $days) . '. Logistics validates it after that.'
            : 'Incident approved. The company is told. Logistics validates it now.')
            ->with('celebrate', 'incident-approved');
    }
    public function reject(Request $request, $id)
    {
        $incident = $this->incident($request, (int) $id);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']], [], ['reason' => 'reason'])['reason'];

        try {
            Incident::decide((int) $id, false, $request->user()->id, $reason, 0);
        } catch (RuleViolation $violation) {
            return back()->withErrors(['incident' => $violation->getMessage()]);
        }

        if ($incident->reported_by) {
            Notifier::work('incident_decided', ['user_id' => (int) $incident->reported_by], 'Incident turned down: ' . $incident->company_name,
                $incident->plate_number . ': ' . Str::limit($reason, 150), route('incidents.show', $incident->id, false), (int) $incident->id);
        }

        return back()->with('success', 'Incident turned down. The company is never told.');
    }

    // Logistics validates the report, weighing the depot's report and the company's contest (if any): `validate` stands by
    // the report (an open contest is denied), `withdraw` drops it (an open contest is accepted). It is final.
    public function validateReport(Request $request, $id)
    {
        $incident = $this->incident($request, (int) $id);
        $input = $request->validate([
            'decision' => ['required', 'in:validate,withdraw'],
            'note' => ['nullable', 'string', 'max:1000', 'required_if:decision,withdraw'],
            'files' => ['nullable', 'array', 'max:' . Incident::FILES_MAX],
            'files.*' => ['file', 'mimes:jpeg,jpg,png,webp,pdf', 'max:8192'],
        ], [], ['decision' => 'decision', 'note' => 'note', 'files.*' => 'file']);
        $uphold = $input['decision'] === 'validate';
        $files = $this->storeFiles($request);

        try {
            Incident::validate((int) $id, $uphold, $request->user()->id, $input['note'] ?? null, $files);
        } catch (RuleViolation $violation) {
            Storage::disk('local')->delete(array_column($files, 'path'));

            return back()->withErrors(['incident' => $violation->getMessage()]);
        }

        $url = route('incidents.show', $incident->id, false);
        $title = $incident->company_name . ': ' . Incident::TYPES[$incident->type];
        $body = $incident->plate_number . ($input['note'] ?? '' ? ': ' . Str::limit($input['note'], 150) : '');

        // The company hears the outcome, and the depot that filed it.
        Notifier::work('incident_validated', ['trucker_id' => (int) $incident->trucker_id], ($uphold ? 'Incident validated: ' : 'Incident withdrawn: ') . Incident::TYPES[$incident->type], $body, $url, (int) $incident->id);

        if ($incident->reported_by) {
            Notifier::work('incident_validated', ['user_id' => (int) $incident->reported_by], ($uphold ? 'Incident validated: ' : 'Incident withdrawn: ') . $title, $body, $url, (int) $incident->id);
        }

        // A validated report goes to a manager, who adds its charges.
        if ($uphold) {
            Notifier::work('incident_to_charge', ['permission' => 'charge incidents'], 'Incident to charge: ' . $title, $incident->plate_number . ': add its charges.', $url, (int) $incident->id);
        }

        // Only a report that stands is a milestone: a withdrawn one is dropped, nothing to celebrate.
        return back()->with('success', $uphold ? 'Report validated. A manager adds its charges.' : 'Report withdrawn. Nothing goes on a bill.')
            ->with('celebrate', $uphold ? 'incident-validated' : null);
    }

    // Logistics attaches photos or PDFs to an approved report, on their own (also with a decision: see validateReport).
    public function attachFiles(Request $request, $id)
    {
        $this->incident($request, (int) $id);
        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:' . Incident::FILES_MAX],
            'files.*' => ['file', 'mimes:jpeg,jpg,png,webp,pdf', 'max:8192'],
        ], [], ['files' => 'files', 'files.*' => 'file']);
        $files = $this->storeFiles($request);

        try {
            Incident::attachFiles((int) $id, $files);
        } catch (RuleViolation $violation) {
            Storage::disk('local')->delete(array_column($files, 'path'));

            return back()->withErrors(['incident' => $violation->getMessage()]);
        }

        return back()->with('success', count($files) === 1 ? 'File attached.' : count($files) . ' files attached.');
    }

    // A bill charge because of this report (a manager). The report has to be validated by Logistics.
    public function addCharge(Request $request, $id)
    {
        $incident = $this->incident($request, (int) $id);
        $account = Setting::incidentGlAccount();

        if (! $account) {
            return back()->withErrors(['incident' => 'No GL account is set for incident charges yet. An administrator picks it in System Configuration, Billing.'])->withInput();
        }

        $charge = $this->chargeInput($request, $account);

        try {
            Bill::addIncidentCharge((int) $incident->id, $charge, $request->user()->id);
        } catch (RuleViolation $violation) {
            return back()->withErrors(['incident' => $violation->getMessage()])->withInput();
        }

        // The trip already on a bill: the charge goes on it at once (the report is validated, so nothing holds it).
        $onBill = Bill::applyIncidentCharges((int) $incident->id, $request->user()->id);

        return back()->with('success', $onBill > 0
            ? 'Charge added and put on the bill of the trip.'
            : 'Charge added. It goes on the bill when the trip is billed.')
            ->with('celebrate', 'incident-charged');
    }

    // The company disputes the report. Until Logistics validates it no bill takes its charges.
    public function contest(Request $request, $id)
    {
        $incident = $this->incident($request, (int) $id);
        $user = $request->user();

        // Only the company the report is against, never staff acting for it.
        abort_unless(\App\Support\CompanyScope::owns($user, (int) $incident->trucker_id), 403);

        $input = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
            'photos' => ['nullable', 'array', 'max:' . Incident::PHOTOS_MAX],
            'photos.*' => ['file', 'mimes:jpeg,jpg,png,webp', 'max:8192'],
        ], [], ['reason' => 'why you contest it', 'photos.*' => 'photo']);

        $photos = array_values(array_map(fn ($file) => $file->store('incidents', 'local'), $request->file('photos', [])));

        try {
            IncidentContest::file((int) $id, $user->id, $input['reason'], $photos);
        } catch (RuleViolation $violation) {
            Storage::disk('local')->delete($photos);

            return back()->withErrors(['incident' => $violation->getMessage()])->withInput();
        }

        Notifier::work('incident_contested', ['permission' => 'validate incidents'], 'Incident contested: ' . $incident->company_name,
            $incident->plate_number . ': ' . Str::limit($input['reason'], 150), route('incidents.show', $incident->id, false), (int) $incident->id);

        return back()->with('success', 'Contest sent. Logistics weighs it when it validates the report.');
    }
    public function removeCharge(Request $request, $id, $charge)
    {
        $this->incident($request, (int) $id);

        try {
            Bill::removeIncidentCharge((int) $id, (int) $charge, $request->user()->id);
        } catch (RuleViolation $violation) {
            return back()->withErrors(['incident' => $violation->getMessage()]);
        }

        // A report with no charge left is for the manager to charge again.
        if (Bill::incidentCharges((int) $id)->isEmpty()) {
            Incident::markUncharged((int) $id);
        }

        return back()->with('success', 'Charge removed.');
    }

    public function photo(Request $request, $id, $file)
    {
        $path = Incident::photos($this->incident($request, (int) $id))[(int) $file] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }

    public function file(Request $request, $id, $file)
    {
        $attached = Incident::files($this->incident($request, (int) $id))[(int) $file] ?? null;
        abort_unless($attached && Storage::disk('local')->exists($attached['path']), 404);

        return Storage::disk('local')->response($attached['path'], $attached['name']);
    }

    public function contestPhoto(Request $request, $id, $file)
    {
        $incident = $this->incident($request, (int) $id);
        $contest = IncidentContest::forIncident((int) $incident->id) ?? abort(404);
        $path = IncidentContest::photos($contest)[(int) $file] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }

    // The uploaded `files[]` of the request, stored on the private disk: [['path' => ..., 'name' => ...], ...].
    private function storeFiles(Request $request): array
    {
        return array_values(array_map(
            fn ($file) => ['path' => $file->store('incidents', 'local'), 'name' => Str::limit($file->getClientOriginalName(), 120, '')],
            $request->file('files', [])
        ));
    }

    private function incident(Request $request, int $id): object
    {
        $incident = Incident::find($id) ?? abort(404);
        $this->ensureOwn($request->user(), 'view incidents', $incident);

        // A company never learns of a report before a manager approved it, or after one was turned down.
        abort_if($this->truckerScope($request->user(), 'view incidents') !== null && in_array($incident->status, Incident::HIDDEN_FROM_COMPANY, true), 404);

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
