<?php

namespace App\Support\Dashboard;

use App\Models\Trip;
use App\Models\Incident;
use App\Models\User;
use App\Support\BillFlow;
use Illuminate\Support\Facades\DB;

// "Waiting for you": the trips, bills and open incidents this person can do something about now, as one line per
// status with a count. A trucker account only counts its own company.
class WorkQueue
{
    // permission => the trip statuses it acts on.
    private const TRIPS = [
        'confirm trips' => ['pending'],
        'manage trips' => ['declined'],
        'dispatch trips' => ['confirmed', 'dispatched'],
    ];

    public static function forUser(User $user): ?array
    {
        $tripScope = \App\Support\CompanyScope::for($user, 'view trips');
        $billScope = \App\Support\CompanyScope::for($user, 'view bills');

        // Someone with every permission is not the trucker: do not list the trucker's side for them.
        $isTrucker = $user->trucker_id !== null;

        $tripStatuses = [];

        foreach (self::TRIPS as $permission => $statuses) {
            if ($user->can($permission) && ($permission !== 'confirm trips' || $isTrucker)) {
                $tripStatuses = array_merge($tripStatuses, $statuses);
            }
        }

        $billStatuses = [];

        foreach (BillFlow::STEPS as $step) {
            foreach ($step['from'] as $status => $permission) {
                if ($user->can($permission) && ($permission !== 'confirm bills' || $isTrucker)) {
                    $billStatuses[$status] = true;
                }
            }
        }

        $lines = [];

        if ($tripStatuses) {
            $counts = self::counts('trips', $tripStatuses, $tripScope);

            foreach ($counts as $status => $count) {
                $lines[] = ['group' => 'Trips', 'status' => $status, 'label' => Trip::STATUSES[$status], 'count' => $count, 'url' => route('trips.index', ['status' => $status])];
            }
        }

        // The trucker's requests for another rate, answered on the bill by whoever adjusts bills (and sees rates: the words quote a price).
        if ($user->can('adjust bills') && $user->can('view rates')) {
            $asked = Trip::whereRateAsked(DB::table('trips'))->count();

            $asked > 0 && $lines[] = ['group' => 'Trips', 'status' => 'rate_asked', 'label' => 'Rate requests', 'count' => $asked, 'url' => route('trips.index', ['rate' => 'asked'])];
        }

        if ($billStatuses) {
            $counts = self::counts('bills', array_keys($billStatuses), $billScope, (int) $user->id);

            foreach ($counts as $status => $count) {
                $lines[] = ['group' => 'Bills', 'status' => $status, 'label' => BillFlow::STATUSES[$status], 'count' => $count, 'url' => route('bills.index', ['status' => $status])];
            }
        }

        if ($user->can('resolve incidents')) {
            $scope = \App\Support\CompanyScope::for($user, 'view incidents');

            foreach (self::counts('incidents', ['open'], $scope) as $status => $count) {
                $lines[] = ['group' => 'Incidents', 'status' => $status, 'label' => 'Open', 'count' => $count, 'url' => route('incidents.index', ['status' => $status])];
            }
        }

        array_push($lines, ...self::incidentApprovals($user));
        array_push($lines, ...self::adjustmentApprovals($user));

        return $lines ? ['lines' => $lines] : null;
    }

    // The billing adjustment requests waiting for Approver 01 or Approver 02, whichever this person is. An approver sees every
    // company's request in the list the line links to (BillingAdjustmentController::seeing), so the count is everyone's.
    private static function adjustmentApprovals(User $user): array
    {
        $lines = [];

        foreach (['approve-first adjustments' => ['for_first', 'Adjustments to review'], 'approve-final adjustments' => ['for_final', 'Adjustments to approve']] as $ability => [$status, $label]) {
            if (! $user->can($ability)) {
                continue;
            }

            $count = DB::table('billing_adjustments')->where('status', $status)->count();
            $count > 0 && $lines[] = ['group' => 'Adjustments', 'status' => $status, 'label' => $label, 'count' => $count, 'url' => route('adjustments.index', ['status' => $status])];
        }

        return $lines;
    }

    // The incident reports this person has a turn in: the depot head's (to approve), Logistics' (to validate), a manager's
    // (to charge) and, for a company account, the approved ones it can still contest. Whoever filed a report is not asked to
    // approve or validate it.
    private static function incidentApprovals(User $user): array
    {
        $lines = [];
        $url = fn (string $status) => route('incidents.index', ['status' => $status]);
        $line = fn (string $status, string $label, int $count) => ['group' => 'Incidents', 'status' => $status, 'label' => $label, 'count' => $count, 'url' => $url($status)];
        $scope = \App\Support\CompanyScope::for($user, 'view incidents');
        $incidents = fn () => DB::table('incidents')->when($scope !== null, fn ($q) => \App\Support\CompanyScope::apply($q, 'incidents.trucker_id', $scope));
        $notMine = fn ($q) => $q->where(fn ($any) => $any->whereNull('incidents.reported_by')->orWhere('incidents.reported_by', '!=', $user->id));

        if ($user->can('approve incidents')) {
            $count = $notMine($incidents())->where('incidents.status', 'pending')->count();
            $count > 0 && $lines[] = $line('pending', 'Reports to approve', $count);
        }

        if ($user->can('validate incidents')) {
            $count = $notMine(Incident::toValidate($incidents()))->count();
            $count > 0 && $lines[] = $line('to_validate', 'Reports to validate', $count);
        }

        if ($user->can('charge incidents')) {
            $count = $incidents()->whereIn('incidents.status', Incident::APPROVED)->whereNotNull('incidents.validated_at')->whereNull('incidents.charged_at')->count();
            $count > 0 && $lines[] = $line('to_charge', 'Reports to charge', $count);
        }

        // A company account only: the one who holds the permission and belongs to a company.
        if ($user->can('contest incidents') && $user->trucker_id !== null) {
            $open = DB::table('incidents')->whereIn('incidents.trucker_id', \App\Support\CompanyScope::ids($user))
                ->whereIn('incidents.status', Incident::APPROVED)->whereNull('incidents.validated_at')->where('incidents.contest_until', '>', now())
                ->whereNotExists(fn ($q) => $q->from('incident_contests')->whereColumn('incident_contests.incident_id', 'incidents.id'))
                ->count();

            $open > 0 && $lines[] = $line('contestable', 'Reports you can contest', $open);
        }

        return $lines;
    }
    // $userId (bills only): a bill at an approval stage that this person changed is not theirs to approve, so it is not
    // counted for them (the same rule as Approvals::blockedOnBill, which hides its button and refuses the post).
    private static function counts(string $table, array $statuses, int|array|null $truckerId, ?int $userId = null): array
    {
        return DB::table($table)
            ->whereIn('status', $statuses)
            ->when($table === 'bills' && $userId !== null, fn ($query) => $query->where(fn ($either) => $either
                ->whereNotIn('status', array_keys(\App\Support\Approvals::BILL_LEVEL_BY_STATUS))
                ->orWhereNotExists(fn ($edited) => $edited->from('bill_events')->whereColumn('bill_events.bill_id', 'bills.id')
                    ->where('bill_events.user_id', $userId)->whereIn('bill_events.action', \App\Support\Approvals::BILL_EDITS))))
            // A trip someone archived is off the plate, as the Trips list the line links to leaves it out.
            ->when($table === 'trips', fn ($query) => $query->whereNull('archived_at'))
            ->when($truckerId !== null, fn ($query) => \App\Support\CompanyScope::apply($query, 'trucker_id', $truckerId))
            ->groupBy('status')
            ->selectRaw('status, count(*) as total')
            ->pluck('total', 'status')
            ->all();
    }
}
