<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsCharge;
use App\Http\Controllers\Concerns\ScopesToTrucker;
use App\Models\Bill;
use App\Models\Masterlist;
use App\Models\StopDocument;
use App\Models\Trip;
use App\Support\Approvals;
use App\Support\BillFlow;
use App\Support\BillStatement;
use App\Support\BosExport;
use App\Support\Notifier;
use App\Support\RuleViolation;
use App\Support\TableCache;
use App\Support\Xlsx;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

// Steps 5 to 12: make the bills, confirm, approve twice, check, take the invoice, pay and close.
// Which button exists when is App\Support\BillFlow.
class BillController extends Controller implements HasMiddleware
{
    use ReadsCharge;
    use ScopesToTrucker;

    public static function middleware(): array
    {
        return [
            // An approver holds `view bills` anyway (Approvals::requires); the approval abilities are listed so the page opens for a Super Admin override too.
            new Middleware('any-ability:view bills,confirm bills,approve-first bills,approve-final bills,check bills', only: ['index', 'show', 'invoice', 'document', 'printStatement', 'pdf', 'excel']),
            new Middleware('permission:generate bills', only: ['generate']),
            new Middleware('permission:adjust bills', only: ['tripRate', 'removeTrip', 'adjustment', 'addCharge', 'removeCharge']),
            new Middleware('permission:process bills', only: ['bosExport', 'rfp', 'saveRfp']),
            // Which of these a step needs depends on the bill's status: checked again in step().
            new Middleware('any-ability:confirm bills,approve-first bills,approve-final bills,check bills,process bills,adjust bills', only: ['step']),
        ];
    }

    public function index(Request $request)
    {
        $scope = $this->truckerScope($request->user(), 'view bills');
        $status = $this->queryText($request, 'status');
        $status = array_key_exists((string) $status, BillFlow::STATUSES) ? $status : null;
        $filters = [
            'search' => $this->queryText($request, 'search'),
            'trucker' => $scope === null ? $this->queryId($request, 'trucker') : null,
            'from' => $this->queryDate($request, 'since'),
            'to' => $this->queryDate($request, 'until'),
        ];
        [$from, $to] = Bill::weeklyRange();

        $bills = Bill::paginate($scope, $status, $filters);

        return view('bills.index', [
            'bills' => $bills,
            // Bills of this page this person changed: not theirs to approve, so no "Your turn" on them.
            'changedByMe' => Approvals::editedBillIds((int) $request->user()->id, $bills->pluck('id')->all()),
            'counts' => Bill::countsByStatus($scope, $filters),
            'status' => $status,
            'filters' => $filters,
            'truckers' => $scope === null
                ? TableCache::remember(['truckers'], 'options.truckers', fn () => Masterlist::options('truckers', 'company_name'))
                : [],
            'from' => $from?->toDateString(),
            'to' => $to->toDateString(),
            // Closed trips the weekly run will not reach, shown to those who can bill them.
            'olderFrom' => $from,
            'older' => $from && $request->user()->can('generate bills') ? Bill::unbilledBefore($from) : 0,
            // Truckers the run skips until their tax codes are set.
            'noCode' => $request->user()->can('generate bills') ? Bill::truckersWithoutTaxCodes() : [],
            'noRfp' => $request->user()->can('process bills') ? Bill::countMissingRfp() : 0,
        ]);
    }

    public function show(Request $request, $id)
    {
        $bill = $this->bill($request, (int) $id);
        $user = $request->user();

        // The buttons this person gets on this bill now (no approval of a bill they changed themselves).
        $steps = array_filter(BillFlow::STEPS, function (array $step, string $name) use ($bill, $user) {
            $permission = $step['from'][$bill->status] ?? null;

            return $permission !== null && $user->can($permission) && Approvals::blockedOnBill($bill, (int) $user->id, $name) === null;
        }, ARRAY_FILTER_USE_BOTH);

        $trips = Bill::trips((int) $bill->id);

        return view('bills.show', [
            'bill' => $bill,
            'trips' => $trips,
            'documents' => StopDocument::forTrips($trips->pluck('id')->all()),
            'charges' => Bill::charges((int) $bill->id),
            'glAccounts' => $this->glAccountOptions($user),
            'events' => Bill::events((int) $bill->id),
            'steps' => $steps,
            // Requests for an adjustment about this bill, and whether this account may send one (a company account, not a disapproved bill).
            'adjustments' => $user->canAny(['view adjustments', 'request adjustments', 'approve-first adjustments', 'approve-final adjustments'])
                ? \App\Models\BillingAdjustment::forBill((int) $bill->id, \App\Support\CompanyScope::for($user, 'view adjustments'))
                : collect(),
            'canRequestAdjustment' => $user->can('request adjustments') && $user->trucker_id !== null && $bill->status !== 'archived',
            'editable' => $bill->status === 'returned' && $user->can('adjust bills'),
            // Rates can also be changed while the bill waits for the trucker: that is where a trip's rate request is answered.
            'rateEditable' => in_array($bill->status, ['returned', 'waiting_trucker'], true) && $user->can('adjust bills'),
        ]);
    }

    // The bill on paper, for whoever may open it: to print, or as a PDF or Excel file.
    public function printStatement(Request $request, $id)
    {
        $bill = $this->bill($request, (int) $id);

        return view('bills.statement', BillStatement::data($bill) + ['screen' => true, 'logo' => BillStatement::logo()]);
    }

    public function pdf(Request $request, $id)
    {
        $bill = $this->bill($request, (int) $id);

        return response(BillStatement::pdf($bill), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . BillStatement::filename($bill, 'pdf') . '"',
        ]);
    }

    public function excel(Request $request, $id)
    {
        $bill = $this->bill($request, (int) $id);

        return response()->download(BillStatement::excel($bill), BillStatement::filename($bill, 'xlsx'))->deleteFileAfterSend();
    }

    // The same run the weekly schedule does, by hand, for any dates.
    public function generate(Request $request)
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date', 'before_or_equal:to'],
            'to' => ['required', 'date', 'before_or_equal:today'],
        ], [], ['from' => 'first date', 'to' => 'last date']);

        $from = empty($validated['from']) ? null : Carbon::parse($validated['from']);
        $result = Bill::generate($from, Carbon::parse($validated['to']), $request->user()->id);
        $count = count($result['bills']);
        $none = $result['no_code'] === [] ? 'No closed trips are waiting to be billed.' : 'No bills made.';
        $message = $count === 0 ? $none : $count . ($count === 1 ? ' bill made.' : ' bills made.');

        if ($result['no_code'] !== []) {
            $message .= ' Not billed, a tax code is missing: ' . implode(', ', $result['no_code']) . '.';
        }

        if ($result['no_rate'] > 0) {
            $message .= ' ' . $result['no_rate'] . ' trip(s) have no rate and were left out.';
        }

        if ($result['older'] > 0) {
            $message .= ' ' . $result['older'] . ' trip(s) delivered before ' . $from->format('M j') . ' are still not billed.';
        }

        // The button goes to what kept trips out of the run: a missing tax code first (a whole trucker).
        $link = match (true) {
            $result['no_code'] !== [] => $this->toastLink($request, ['view masterlists'], 'View truckers', route('truckers.index')),
            $result['no_rate'] > 0 => $this->toastLink($request, ['view trips'], 'View trips without a rate', route('trips.index', ['rate' => 'none'])),
            default => null,
        };

        return redirect()->route('bills.index')->with($count ? 'success' : 'info', $message)->with('toast_link', $link)
            ->with('celebrate', $count ? 'bills-made' : null);
    }

    // One button of the bill page.
    public function step(Request $request, $id)
    {
        $step = $request->route('step');
        $definition = BillFlow::STEPS[$step] ?? abort(404);
        $bill = $this->bill($request, (int) $id);
        $permission = BillFlow::permission($step, $bill->status);

        if ($permission === null) {
            return back()->withErrors(['bill' => 'This bill has moved on. Reload the page to see where it is now.']);
        }

        abort_unless($request->user()->can($permission), 403);

        // Nobody gives the approval of a bill they changed themselves.
        if ($blocked = Approvals::blockedOnBill($bill, (int) $request->user()->id, $step)) {
            return back()->withErrors(['bill' => $blocked]);
        }

        $rules = [];

        if (isset($definition['reason'])) {
            $rules['reason'] = ['required', 'string', 'max:500'];
        }

        if ($step === 'invoice') {
            $rules['si_number'] = ['required', 'string', 'max:60'];
            $rules['invoice'] = ['required', 'array', 'max:' . Bill::INVOICE_FILES_MAX];
            $rules['invoice.*'] = ['file', 'mimes:jpeg,jpg,png,webp,pdf', 'max:8192'];
        }

        if ($step === 'process') {
            $rules['rfp_number'] = ['required', 'string', 'max:60'];
        }

        $input = $request->validate($rules, [], ['si_number' => 'sales invoice number', 'invoice' => 'photos of the invoice', 'invoice.*' => 'invoice file', 'rfp_number' => 'RFP number']);
        $files = $step === 'invoice'
            ? array_values(array_map(fn ($file) => $file->store('invoices', 'local'), $request->file('invoice')))
            : [];
        $reason = $input['reason'] ?? null;

        try {
            // Only the status the permission was checked for: a bill that moved meanwhile is refused.
            Bill::change((int) $id, [$bill->status], function (object $locked) use ($request, $step, $definition, $input, $reason, $files) {
                $changes = ['status' => $definition['to'], 'reason' => in_array($step, ['request-adjustment', 'disapprove', 'return-invoice', 'not-received'], true) ? $reason : null];
                $remarks = $reason;

                if ($step === 'invoice') {
                    $changes += ['si_number' => $input['si_number'], 'si_files' => json_encode($files)];
                    $remarks = 'Invoice ' . $input['si_number'];
                }

                if ($step === 'process') {
                    $changes['rfp_number'] = $input['rfp_number'];
                    $remarks = 'RFP ' . $input['rfp_number'];
                }

                $trips = DB::table('trips')->where('bill_id', $locked->id);

                if ($step === 'resubmit' && ! (clone $trips)->exists()) {
                    throw new RuleViolation('This bill has no trips left. Disapprove it instead.');
                }

                // A disapproved bill is archived; its trips are free to be billed again. The history
                // keeps what was on it.
                if ($step === 'disapprove') {
                    $list = Bill::trips((int) $locked->id)
                        ->map(fn ($trip) => substr($trip->delivery_date, 0, 10) . ' ' . $trip->plate_number . ' ' . number_format((float) $trip->rate, 2))
                        ->implode('; ');
                    $remarks = $reason . ($list ? ' (Released trips: ' . $list . ')' : '');
                    Bill::carryIncidentCharges((int) $locked->id);
                    Bill::carryAdjustmentCharges((int) $locked->id);
                    $trips->update(['bill_id' => null, 'updated_at' => now()]);
                }

                Bill::update((int) $locked->id, $changes);
                Bill::addEvent((int) $locked->id, $request->user()->id, $definition['label'], $definition['to'], $remarks);
            });
        } catch (RuleViolation $violation) {
            Storage::disk('local')->delete($files);

            return back()->withErrors(['bill' => $violation->getMessage()]);
        }

        if ($to = BillFlow::waitingFor($definition['to'], (int) $bill->trucker_id)) {
            Notifier::work('bill_' . $definition['to'], $to, 'Bill ' . $bill->number . ': ' . BillFlow::STATUSES[$definition['to']],
                $reason ?: $bill->company_name, route('bills.show', $bill->id, false), (int) $bill->id);
        }

        // A bill that is paid and closed is the big moment; any step forward gets the small one. A step that sends it
        // back (a danger button, Returned, Archived) is no celebration.
        $celebrate = match (true) {
            $definition['to'] === 'closed' => 'bill-closed',
            ($definition['style'] ?? null) === 'danger', in_array($definition['to'], ['returned', 'archived'], true) => null,
            default => 'bill-step',
        };

        return back()->with('success', 'Bill ' . $bill->number . ' is now: ' . BillFlow::STATUSES[$definition['to']] . '.')
            ->with('toast_link', $this->toastLink($request, ['view bills', 'confirm bills'], 'View bills', route('bills.index')))
            ->with('celebrate', $celebrate)->with('celebrate_from', $bill->status);
    }

    /* -------- RFP numbers, many at once -------- */

    public function rfp()
    {
        return view('bills.rfp', ['bills' => Bill::missingRfp(), 'total' => Bill::countMissingRfp()]);
    }

    public function saveRfp(Request $request)
    {
        $validated = $request->validate([
            'rfp' => ['required', 'array', 'max:' . Bill::RFP_PAGE_MAX],
            'rfp.*' => ['nullable', 'string', 'max:60'],
        ], [], ['rfp' => 'RFP numbers', 'rfp.*' => 'RFP number']);

        // A box left empty is a bill whose number is not known yet.
        $numbers = array_filter($validated['rfp'], fn ($number) => (string) $number !== '');

        if ($numbers === []) {
            return back()->withErrors(['rfp' => 'Type at least one RFP number.']);
        }

        ['saved' => $saved, 'moved' => $moved] = Bill::saveRfpNumbers($numbers, $request->user()->id);

        if ($saved === 0) {
            return back()->withErrors(['rfp' => 'Nothing was saved: those bills have moved on or already have a number.']);
        }

        // One notification for the lot, not one per bill.
        if ($moved !== []) {
            $first = $moved[0];
            $one = count($moved) === 1;

            Notifier::work('bill_for_release', BillFlow::waitingFor('for_release', (int) $first->trucker_id),
                ($one ? 'Bill ' . $first->number : count($moved) . ' bills') . ': ' . BillFlow::STATUSES['for_release'],
                'The RFP numbers are in. Release the checks.',
                $one ? route('bills.show', $first->id, false) : route('bills.index', ['status' => 'for_release'], false), (int) $first->id);
        }

        return back()->with('success', $saved . ($saved === 1 ? ' RFP number saved.' : ' RFP numbers saved.'))
            ->with('toast_link', $this->toastLink($request, ['view bills', 'confirm bills'], 'View bills', route('bills.index')));
    }

    /* -------- Fixing a returned bill, and answering rate requests -------- */

    // A trip's rate on its bill: while the bill is returned (the trucker's *Request adjustment*), and while it waits for
    // the trucker, which is where the trucker's request for another rate on a trip is answered. Saving the same
    // amount keeps the rate. Either way the request is answered and cleared, and the bill history says how.
    public function tripRate(Request $request, $id, $trip)
    {
        $rate = (float) $request->validate(['rate' => ['required', 'numeric', 'decimal:0,2', 'min:1', 'max:' . Trip::MAX_RATE]], [], ['rate' => 'trip rate'])['rate'];

        return $this->edit((int) $id, function (object $bill) use ($request, $id, $trip, $rate) {
            $row = $this->tripOnBill((int) $id, (int) $trip);
            $asked = $row->requested_rate !== null;
            $same = abs((float) $row->rate - $rate) < 0.005;

            if ($same && ! $asked) {
                throw new RuleViolation('That is the rate already.');
            }

            $changes = ['requested_rate' => null, 'rate_request_reason' => null, 'updated_at' => now()];

            if (! $same) {
                $changes += ['rate' => $rate, 'rate_locked' => true, 'rate_basis' => $asked && abs((float) $row->requested_rate - $rate) < 0.005 ? Trip::BASIS_REQUESTED : Trip::BASIS_TYPED];
            }

            DB::table('trips')->where('id', $row->id)->update($changes);

            $day = substr($row->delivery_date, 0, 10);
            $what = $same
                ? $day . ': the rate stays ' . number_format($rate, 2) . ', the trucker asked for ' . number_format((float) $row->requested_rate, 2)
                : $day . ': ' . number_format((float) $row->rate, 2) . ' to ' . number_format($rate, 2) . ($asked ? ' (the trucker asked for ' . number_format((float) $row->requested_rate, 2) . ')' : '');

            Bill::addEvent((int) $id, $request->user()->id, $same ? 'Rate request kept' : 'Rate changed', $bill->status, $what);
        }, 'Rate saved.', statuses: ['returned', 'waiting_trucker']);
    }

    public function removeTrip(Request $request, $id, $trip)
    {
        return $this->edit((int) $id, function () use ($request, $id, $trip) {
            $row = $this->tripOnBill((int) $id, (int) $trip);
            DB::table('trips')->where('id', $row->id)->update(['bill_id' => null, 'updated_at' => now()]);
            $charges = Bill::releaseIncidentCharges((int) $id, (int) $row->id);
            Bill::addEvent((int) $id, $request->user()->id, 'Trip removed', 'returned',
                substr($row->delivery_date, 0, 10) . ', ' . number_format((float) $row->rate, 2)
                . ($charges ? ', with its incident charges (' . $charges . ')' : ''));
        }, 'Trip removed. It can be billed again.', $this->toastLink($request, ['view trips'], 'View trip', route('trips.show', (int) $trip)));
    }

    public function adjustment(Request $request, $id)
    {
        $validated = $request->validate([
            'adjustment_amount' => ['required', 'numeric', 'between:-99999999,99999999'],
            'adjustment_remarks' => ['required_unless:adjustment_amount,0', 'nullable', 'string', 'max:500'],
        ], [], ['adjustment_amount' => 'adjustment', 'adjustment_remarks' => 'remarks']);

        return $this->edit((int) $id, function () use ($request, $id, $validated) {
            Bill::update((int) $id, $validated);
            Bill::addEvent((int) $id, $request->user()->id, 'Adjustment set', 'returned',
                number_format((float) $validated['adjustment_amount'], 2) . ' ' . ($validated['adjustment_remarks'] ?? ''));
        }, 'Adjustment saved.');
    }

    /* -------- Charges: in every status, with adjust bills -------- */

    public function addCharge(Request $request, $id)
    {
        $this->bill($request, (int) $id);
        $charge = $this->chargeInput($request);

        return $this->edit((int) $id, fn (object $bill) => Bill::insertCharge($bill, $charge, $request->user()->id),
            'Charge added.', statuses: array_keys(BillFlow::STATUSES), fromTrips: false);
    }

    public function removeCharge(Request $request, $id, $charge)
    {
        $this->bill($request, (int) $id);

        return $this->edit((int) $id, function (object $bill) use ($request, $charge) {
            $row = DB::table('bill_charges')->where('id', (int) $charge)->where('bill_id', $bill->id)->first()
                ?? throw new RuleViolation('That charge is no longer on this bill.');
            // An approved billing adjustment is carried by the run: taking it off here would lose what Approver 02 decided.
            if ($row->adjustment_id) {
                throw new RuleViolation('That charge is an approved billing adjustment. It stays on the bill.');
            }

            Bill::deleteCharge($row, $bill, $request->user()->id);
        }, 'Charge removed.', statuses: array_keys(BillFlow::STATUSES), fromTrips: false);
    }

    /* -------- Files -------- */

    public function invoice(Request $request, $id, $file = 0)
    {
        $path = Bill::invoiceFiles($this->bill($request, (int) $id))[(int) $file] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }

    // A store's file of a trip on this bill. Served from the bill, so Finance needs no right to the trip.
    public function document(Request $request, $id, $document)
    {
        $bill = $this->bill($request, (int) $id);
        $file = StopDocument::findOnBill((int) $bill->id, (int) $document);
        abort_unless($file && Storage::disk('local')->exists($file->path), 404);

        return Storage::disk('local')->response($file->path, $file->name);
    }

    public function bosExport()
    {
        $rows = BosExport::rows();

        if (count($rows) === 1) {
            return back()->withErrors(['bill' => 'No bill is waiting in "For process".']);
        }

        return response()->download(Xlsx::write($rows), 'bos_upload_' . now()->format('Y_m_d_His') . '.xlsx')->deleteFileAfterSend();
    }

    /* -------- Helpers -------- */

    private function bill(Request $request, int $id): object
    {
        $bill = Bill::find($id) ?? abort(404);

        // A staff role that acts on bills sees them all, with or without `view bills`.
        if (! $request->user()->canAny(['approve-first bills', 'approve-final bills', 'check bills', 'process bills', 'adjust bills'])) {
            $this->ensureOwn($request->user(), 'view bills', $bill);
        }

        return $bill;
    }

    private function tripOnBill(int $billId, int $tripId): object
    {
        return DB::table('trips')->where('id', $tripId)->where('bill_id', $billId)->first()
            ?? throw new RuleViolation('That trip is not on this bill.');
    }

    // A change to a bill (by default only a returned one), then its amounts again.
    private function edit(int $id, Closure $change, string $done, ?array $link = null, array $statuses = ['returned'], bool $fromTrips = true): RedirectResponse
    {
        try {
            Bill::change($id, $statuses, function (object $bill) use ($id, $change, $fromTrips) {
                $change($bill);
                Bill::recalculate($id, $fromTrips);
            });
        } catch (RuleViolation $violation) {
            return back()->withErrors(['bill' => $violation->getMessage()]);
        }

        return back()->with('success', $done)->with('toast_link', $link);
    }
}
