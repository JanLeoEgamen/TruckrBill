<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ScopesToTrucker;
use App\Models\BillingAdjustment;
use App\Models\Masterlist;
use App\Models\Setting;
use App\Support\Approvals;
use App\Support\CompanyScope;
use App\Support\Notifier;
use App\Support\RuleViolation;
use App\Support\TableCache;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Str;

// Billing adjustment requests. A TRUCKER (its own company only) asks for a positive or negative amount on its next bill because
// of an earlier bill or trip; Approver 01 reviews it, Approver 02 sets the final amount, and the weekly run carries the approved
// amount onto the next bill (Bill::generate). The two approvers are people of the approval matrix, not permissions.
class BillingAdjustmentController extends Controller implements HasMiddleware
{
    use ScopesToTrucker;

    public static function middleware(): array
    {
        return [
            new Middleware('any-ability:view adjustments,request adjustments,approve-first adjustments,approve-final adjustments', only: ['index', 'show']),
            new Middleware('permission:request adjustments', only: ['create', 'store']),
            new Middleware('can:approve-first adjustments', only: ['first']),
            new Middleware('can:approve-final adjustments', only: ['final']),
        ];
    }

    public function index(Request $request)
    {
        $scope = $this->seeing($request->user());
        $status = $this->queryText($request, 'status');
        $type = $this->queryText($request, 'type');
        $filters = [
            'status' => array_key_exists((string) $status, BillingAdjustment::STATUSES) ? $status : null,
            'type' => array_key_exists((string) $type, BillingAdjustment::TYPES) ? $type : null,
            'search' => $this->queryText($request, 'search'),
            'trucker' => $scope === null ? $this->queryId($request, 'trucker') : null,
        ];

        return view('adjustments.index', [
            'adjustments' => BillingAdjustment::paginate($scope, $filters),
            'counts' => BillingAdjustment::countsByStatus($scope, $filters),
            'filters' => $filters,
            'truckers' => $scope === null
                ? TableCache::remember(['truckers'], 'options.truckers', fn () => Masterlist::options('truckers', 'company_name'))
                : [],
            // The button is for a person who works for a company: a Super Admin has the permission and no company.
            'canRequest' => $request->user()->can('request adjustments') && $request->user()->trucker_id !== null,
        ]);
    }

    public function show(Request $request, $id)
    {
        $adjustment = $this->adjustment($request, (int) $id);
        $user = $request->user();
        $account = Setting::adjustmentGlAccount();

        return view('adjustments.show', [
            'adjustment' => $adjustment,
            'charge' => $adjustment->status === 'approved' ? BillingAdjustment::charge((int) $adjustment->id) : null,
            'canFirst' => $adjustment->status === 'for_first' && $user->can('approve-first adjustments'),
            'canFinal' => $adjustment->status === 'for_final' && $user->can('approve-final adjustments'),
            'account' => $account,
            'canPickAccount' => $user->can('edit settings'),
            // The bill may be one this person cannot open (a depot head approving, say).
            'canOpenBill' => $user->canAny(['view bills', 'confirm bills']),
        ]);
    }

    public function create(Request $request)
    {
        $scope = $this->company($request);
        $bills = BillingAdjustment::billOptions($scope);
        $billId = (int) old('bill_id', $request->query('bill', 0));

        return view('adjustments.create', [
            'bills' => $bills,
            'billId' => $bills->contains('id', $billId) ? $billId : 0,
            // Every trip of those bills, so the form needs no script: the server checks the trip is on the bill picked.
            'trips' => BillingAdjustment::tripsOfBills($bills->pluck('id')->all())->groupBy('bill_id'),
        ]);
    }

    public function store(Request $request)
    {
        $scope = $this->company($request);
        $input = $request->validate([
            'bill_id' => ['required', 'integer'],
            'trip_id' => ['nullable', 'integer'],
            'type' => ['required', 'in:' . implode(',', array_keys(BillingAdjustment::TYPES))],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999'],
            'explanation' => ['required', 'string', 'max:' . BillingAdjustment::EXPLANATION_MAX],
        ], [], ['bill_id' => 'bill', 'trip_id' => 'trip', 'type' => 'kind of adjustment', 'explanation' => 'explanation']);

        try {
            $id = BillingAdjustment::create($scope, $input, (int) $request->user()->id);
        } catch (RuleViolation $violation) {
            return back()->withErrors(['adjustment' => $violation->getMessage()])->withInput();
        }

        $row = BillingAdjustment::find($id);

        Notifier::work('adjustment_requested', ['permission' => 'approve-first adjustments'],
            'Adjustment to review: ' . $row->company_name . ', ' . $this->money($row->type, $row->requested_amount),
            'Bill ' . $row->bill_number . ': ' . Str::limit($row->explanation, 150), route('adjustments.show', $id, false), $id);

        return redirect()->route('adjustments.show', $id)
            ->with('success', 'Request sent. Approver 01 reviews it, then Approver 02 sets the final amount.');
    }

    // Approver 01: send it on to Approver 02, or turn it down (the reason is required).
    public function first(Request $request, $id)
    {
        $adjustment = $this->adjustment($request, (int) $id);
        $input = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'note' => ['nullable', 'string', 'max:1000', 'required_if:decision,reject'],
        ], [], ['note' => 'reason']);
        $approve = $input['decision'] === 'approve';

        try {
            BillingAdjustment::decideFirst((int) $id, $approve, (int) $request->user()->id, $input['note'] ?? null);
        } catch (RuleViolation $violation) {
            return back()->withErrors(['adjustment' => $violation->getMessage()])->withInput();
        }

        $url = route('adjustments.show', $adjustment->id, false);
        $body = 'Bill ' . $adjustment->bill_number . ': ' . Str::limit($adjustment->explanation, 150);

        if ($approve) {
            Notifier::work('adjustment_to_final', ['permission' => 'approve-final adjustments'],
                'Adjustment to approve: ' . $adjustment->company_name . ', ' . $this->money($adjustment->type, $adjustment->requested_amount), $body, $url, (int) $adjustment->id);
        } else {
            $this->tellCompany($adjustment, 'Adjustment turned down: ' . $this->money($adjustment->type, $adjustment->requested_amount), Str::limit($input['note'], 150), $url);
        }

        return back()->with('success', $approve ? 'Sent on to Approver 02.' : 'Request turned down. The company is told why.');
    }

    // Approver 02: the FINAL amount (it may differ from the requested one) and approve, or turn it down.
    public function final(Request $request, $id)
    {
        $adjustment = $this->adjustment($request, (int) $id);
        $input = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'amount' => ['required_if:decision,approve', 'nullable', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999'],
            'note' => ['nullable', 'string', 'max:1000', 'required_if:decision,reject'],
        ], [], ['amount' => 'final amount', 'note' => 'reason']);
        $approve = $input['decision'] === 'approve';

        try {
            BillingAdjustment::decideFinal((int) $id, $approve, (int) $request->user()->id, isset($input['amount']) ? (float) $input['amount'] : null, $input['note'] ?? null, Setting::adjustmentGlAccount());
        } catch (RuleViolation $violation) {
            return back()->withErrors(['adjustment' => $violation->getMessage()])->withInput();
        }

        $url = route('adjustments.show', $adjustment->id, false);

        if ($approve) {
            $final = $this->money($adjustment->type, $input['amount']);
            $differs = round((float) $input['amount'], 2) !== round((float) $adjustment->requested_amount, 2);

            $this->tellCompany($adjustment, 'Adjustment approved: ' . $final,
                'Bill ' . $adjustment->bill_number . '. It goes on your next bill' . ($differs ? ' (you asked for ' . $this->money($adjustment->type, $adjustment->requested_amount) . ').' : '.'), $url);
        } else {
            $this->tellCompany($adjustment, 'Adjustment turned down: ' . $this->money($adjustment->type, $adjustment->requested_amount), Str::limit($input['note'], 150), $url);
        }

        return back()->with('success', $approve
            ? 'Approved. The final amount goes on the next bill of ' . $adjustment->company_name . '.'
            : 'Request turned down. The company is told why.')
            ->with('celebrate', $approve ? 'adjustment-approved' : null);
    }

    // The company's accounts are told the outcome (and, when it differs, the amount asked for).
    private function tellCompany(object $adjustment, string $title, string $body, string $url): void
    {
        Notifier::work('adjustment_decided', ['trucker_id' => (int) $adjustment->trucker_id], $title, $body, $url, (int) $adjustment->id);
    }

    // "+₱1,500.00" or "−₱200.00".
    private function money(string $type, float|string $amount): string
    {
        return ($type === 'negative' ? '−' : '+') . '₱' . number_format(abs((float) $amount), 2);
    }

    // Whose requests this person sees: everyone's for staff who view them or give either approval (an approver may not hold the
    // view permission), else the company's own.
    private function seeing(\App\Models\User $user): int|array|null
    {
        return $user->canAny(['view adjustments', 'approve-first adjustments', 'approve-final adjustments']) ? null : CompanyScope::for($user, 'view adjustments');
    }

    // The company this account acts for: asking is its own work, so the account needs one.
    private function company(Request $request): int|array
    {
        $scope = CompanyScope::for($request->user(), 'view adjustments');

        // `view adjustments` never goes on a trucker role, but whoever holds it sees every company and has none of its own.
        abort_unless($scope !== null && $request->user()->trucker_id !== null, 403);

        return $scope;
    }

    private function adjustment(Request $request, int $id): object
    {
        $adjustment = BillingAdjustment::find($id) ?? abort(404);
        abort_unless(CompanyScope::allows($this->seeing($request->user()), (int) $adjustment->trucker_id), 404);

        return $adjustment;
    }
}
