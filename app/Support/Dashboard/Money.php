<?php

namespace App\Support\Dashboard;

use App\Models\User;
use Illuminate\Support\Facades\DB;

// Three figures: what is still owed, what was paid this month, and what this month's deliveries cost.
// Every company, so the card asks for "view bills".
class Money
{
    // A bill in one of these has had its check released.
    private const RELEASED = ['for_closing', 'closed'];

    public static function forUser(User $user): array
    {
        $from = now()->startOfMonth();
        $to = now()->endOfMonth();

        $unpaid = array_diff_key(BillPipeline::stages(), array_flip(self::RELEASED));
        $unpaidCount = (int) array_sum(array_column($unpaid, 'count'));

        // Paid = the check was released this month. A released check reported as not received moves the
        // bill back, so it stops counting until it is released again.
        $paid = DB::table('bills')
            ->whereIn('status', self::RELEASED)
            ->whereExists(fn ($query) => $query->selectRaw('1')
                ->from('bill_events')
                ->whereColumn('bill_events.bill_id', 'bills.id')
                ->where('bill_events.status', 'for_closing')
                ->where('bill_events.created_at', '>=', $from))
            ->selectRaw('count(*) as bills_count, coalesce(sum(total), 0) as amount')
            ->first();

        // count(rate) skips the trips that have no rate.
        $delivered = DB::table('trips')
            ->where('status', 'closed')
            ->whereBetween('delivery_date', [$from->toDateString(), $to->toDateString() . ' 23:59:59'])
            ->selectRaw('count(*) as trips_count, count(rate) as rated_count, coalesce(sum(rate), 0) as amount')
            ->first();

        $noRate = (int) $delivered->trips_count - (int) $delivered->rated_count;

        return [
            'month' => $from->translatedFormat('F'),
            'tiles' => [
                [
                    'label' => __('Not yet paid'),
                    'amount' => (float) array_sum(array_column($unpaid, 'amount')),
                    'note' => trans_choice(':count bill, VAT included|:count bills, VAT included', $unpaidCount),
                    'url' => null,
                ],
                [
                    'label' => __('Paid this month'),
                    'amount' => (float) $paid->amount,
                    'note' => trans_choice(':count bill, VAT included|:count bills, VAT included', (int) $paid->bills_count),
                    'url' => null,
                ],
                [
                    'label' => __('Delivered this month'),
                    'amount' => (float) $delivered->amount,
                    'note' => trans_choice(':count closed trip, before VAT|:count closed trips, before VAT', (int) $delivered->trips_count)
                        . ($noRate ? ' · ' . trans_choice(':count has no rate|:count have no rate', $noRate) : ''),
                    'url' => $user->can('view trips')
                        ? route('trips.index', ['status' => 'closed', 'from' => $from->toDateString(), 'to' => $to->toDateString()])
                        : null,
                ],
            ],
        ];
    }
}
