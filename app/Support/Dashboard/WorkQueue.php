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
        $tripScope = $user->can('view trips') ? null : (int) ($user->trucker_id ?? 0);
        $billScope = $user->can('view bills') ? null : (int) ($user->trucker_id ?? 0);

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
            $scope = $user->can('view incidents') ? null : (int) ($user->trucker_id ?? 0);

            foreach (self::counts('incidents', ['open'], $scope) as $status => $count) {
                $lines[] = ['group' => 'Incidents', 'status' => $status, 'label' => 'Open', 'count' => $count, 'url' => route('incidents.index', ['status' => $status])];
            }
        }

        return $lines ? ['lines' => $lines] : null;
    }

    private static function counts(string $table, array $statuses, ?int $truckerId): array
    {
        return DB::table($table)
            ->whereIn('status', $statuses)
            ->when($truckerId !== null, fn ($query) => $query->where('trucker_id', $truckerId))
            ->groupBy('status')
            ->selectRaw('status, count(*) as total')
            ->pluck('total', 'status')
            ->all();
    }
}
