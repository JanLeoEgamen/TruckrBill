<?php

namespace App\Support\Dashboard;

use App\Models\User;
use App\Support\BillFlow;
use App\Support\Memo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

// Where the unfinished bills are: for each stage, how many, how much, and how long the oldest one has
// been sitting there. Every company, so the card asks for "view bills".
class BillPipeline
{
    public static function forUser(User $user): ?array
    {
        $stages = self::stages();

        if (! $stages) {
            return null;
        }

        $largest = max(array_column($stages, 'amount'));
        $lines = [];

        foreach ($stages as $status => $stage) {
            $lines[] = [
                'label' => BillFlow::STATUSES[$status],
                'count' => $stage['count'],
                'amount' => $stage['amount'],
                'days' => (int) Carbon::parse($stage['since'])->startOfDay()->diffInDays(today()),
                // The bar's length, against the stage holding the most money.
                'share' => $largest > 0 ? round($stage['amount'] / $largest * 100, 1) : 0,
                'url' => route('bills.index', ['status' => $status]),
            ];
        }

        return ['lines' => $lines];
    }

    // status => [count, amount, since], in the order a bill passes them, only the stages that hold one.
    // Also what the money card adds up, so it is read once for both.
    public static function stages(): array
    {
        return Memo::get('dashboard.open-bills', fn () => self::read());
    }

    private static function read(): array
    {
        // Everything not finished: the straight path without its end, and the bills sent back.
        $open = [...array_diff(BillFlow::PATH, ['closed']), 'returned'];

        $rows = DB::table('bills')
            ->leftJoin('bill_events', 'bill_events.bill_id', '=', 'bills.id')
            ->whereIn('bills.status', $open)
            ->orderBy('bill_events.id')
            ->get(['bills.id', 'bills.status', 'bills.total', 'bills.created_at', 'bill_events.status as event_status', 'bill_events.created_at as event_at']);

        $stages = [];

        foreach ($rows->groupBy('id') as $events) {
            $bill = $events->first();
            $since = null;

            // It arrived with the first event of the last unbroken run in its present status: fixing a
            // returned bill writes more events, and those do not restart the wait.
            foreach ($events as $event) {
                $since = $event->event_status === $bill->status ? ($since ?? $event->event_at) : null;
            }

            $since ??= $bill->created_at;
            $stage = $stages[$bill->status] ?? ['count' => 0, 'amount' => 0.0, 'since' => $since];

            $stages[$bill->status] = [
                'count' => $stage['count'] + 1,
                'amount' => round($stage['amount'] + (float) $bill->total, 2),
                'since' => min($stage['since'], $since),
            ];
        }

        return array_replace(array_intersect_key(array_flip($open), $stages), $stages);
    }
}
