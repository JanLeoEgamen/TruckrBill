<?php

namespace App\Support\Dashboard;

use App\Models\Trip;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

// The big panel: today's deliveries, or the next day that has any. A trucker account only sees its
// own company.
class Today
{
    public static function forUser(User $user): array
    {
        $scope = \App\Support\CompanyScope::for($user, 'view trips');
        $today = now()->toDateString();
        $next = self::trips($scope)->where('delivery_date', '>=', $today)->min('delivery_date');
        $date = $next ? substr($next, 0, 10) : null;

        $counts = $date
            ? self::trips($scope)->whereDate('delivery_date', $date)->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status')->all()
            : [];
        $total = (int) array_sum($counts);

        $upload = $user->can('upload trips') ? ['label' => __('Upload schedule'), 'url' => route('schedule.create')] : null;
        $seeDay = $date ? route('trips.index', ['from' => $date, 'to' => $date]) : null;

        if ($date === $today) {
            return [
                'eyebrow' => __('Today\'s deliveries'),
                'title' => trans_choice(':count trip today|:count trips today', $total),
                'text' => collect(Trip::STATUSES)->only(array_keys($counts))
                    ->map(fn (string $label, string $status) => $counts[$status] . ' ' . __($label))
                    ->implode(' · '),
                'actions' => array_values(array_filter([['label' => __('See today\'s trips'), 'url' => $seeDay], $upload])),
            ];
        }

        if ($date) {
            return [
                'eyebrow' => __('Next delivery'),
                'title' => __('No trips today'),
                'text' => trans_choice('The next one is :date, with :count trip.|The next one is :date, with :count trips.', $total, ['date' => Carbon::parse($date)->translatedFormat('l, M j')]),
                'actions' => array_values(array_filter([['label' => __('See that day'), 'url' => $seeDay], $upload])),
            ];
        }

        return [
            'eyebrow' => __('Deliveries'),
            'title' => __('No trips scheduled'),
            'text' => $upload ? __('Upload a schedule to plan the next deliveries.') : __('Trips show here once they are scheduled.'),
            'actions' => [$upload ?? ['label' => __('See all trips'), 'url' => route('trips.index')]],
        ];
    }

    private static function trips(int|array|null $truckerId): Builder
    {
        return DB::table('trips')
            ->where('status', '!=', 'cancelled')
            // Counted like the Trips list it links to: an archived trip is left out.
            ->whereNull('archived_at')
            ->when($truckerId !== null, fn (Builder $query) => \App\Support\CompanyScope::apply($query, 'trucker_id', $truckerId));
    }
}
