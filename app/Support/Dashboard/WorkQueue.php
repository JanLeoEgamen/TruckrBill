<?php

namespace App\Support\Dashboard;

use App\Models\Trip;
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
        'manage trips' => ['rate_requested', 'declined'],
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

        if ($billStatuses) {
            $counts = self::counts('bills', array_keys($billStatuses), $billScope);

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

        array_push($lines, ...self::incidentCharges($user));

        return $lines ? ['lines' => $lines] : null;
    }

    // The incident charges this person has a turn in: ones to approve or whose contest is to decide (someone who proposed
    // a charge is not asked to decide on it), and, for a company account, approved ones it can still contest.
    private static function incidentCharges(User $user): array
    {
        $lines = [];
        $url = fn (string $status) => route('incidents.index', ['status' => $status]);
        $line = fn (string $status, string $label, int $count) => ['group' => 'Incidents', 'status' => $status, 'label' => $label, 'count' => $count, 'url' => $url($status)];

        if ($user->can('approve incident charges')) {
            $scope = \App\Support\CompanyScope::for($user, 'view incidents');
            $incidents = fn () => DB::table('incidents')->when($scope !== null, fn ($q) => \App\Support\CompanyScope::apply($q, 'incidents.trucker_id', $scope));
            $minePresent = fn ($q, string $approval) => $q->from('bill_charges')->whereColumn('bill_charges.incident_id', 'incidents.id')
                ->where('bill_charges.approval', $approval)->where('bill_charges.user_id', $user->id);

            $toApprove = $incidents()
                ->whereExists(fn ($q) => $q->from('bill_charges')->whereColumn('bill_charges.incident_id', 'incidents.id')->where('bill_charges.approval', 'proposed'))
                ->whereNotExists(fn ($q) => $minePresent($q, 'proposed'))
                ->count();

            $contested = $incidents()
                ->whereExists(fn ($q) => $q->from('incident_contests')->whereColumn('incident_contests.incident_id', 'incidents.id')->where('incident_contests.status', 'open'))
                ->whereNotExists(fn ($q) => $minePresent($q, 'approved'))
                ->count();

            $toApprove > 0 && $lines[] = $line('to_approve', 'Charges to approve', $toApprove);
            $contested > 0 && $lines[] = $line('contested', 'Contests to decide', $contested);
        }

        // A company account only: the one who holds the permission and belongs to a company.
        if ($user->can('contest incidents') && $user->trucker_id !== null) {
            $open = DB::table('incidents')->whereIn('incidents.trucker_id', \App\Support\CompanyScope::ids($user))
                ->whereExists(fn ($q) => $q->from('bill_charges')->whereColumn('bill_charges.incident_id', 'incidents.id')
                    ->where('bill_charges.approval', 'approved')->whereNull('bill_charges.bill_id')->where('bill_charges.apply_after', '>', now()))
                ->whereNotExists(fn ($q) => $q->from('incident_contests')->whereColumn('incident_contests.incident_id', 'incidents.id'))
                ->count();

            $open > 0 && $lines[] = $line('contestable', 'Charges you can contest', $open);
        }

        return $lines;
    }

    private static function counts(string $table, array $statuses, int|array|null $truckerId): array
    {
        return DB::table($table)
            ->whereIn('status', $statuses)
            ->when($truckerId !== null, fn ($query) => \App\Support\CompanyScope::apply($query, 'trucker_id', $truckerId))
            ->groupBy('status')
            ->selectRaw('status, count(*) as total')
            ->pluck('total', 'status')
            ->all();
    }
}
