<?php

namespace App\Support\Dashboard;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

// Closed trips per week and what they cost, for the last 8 weeks (Monday to Sunday, this week
// included). Every company, and it shows money, so the card asks for "view bills".
class WeeklyTrend
{
    public const WEEKS = 8;

    // The first and last day the card covers.
    public static function range(): array
    {
        return [
            now()->startOfWeek(Carbon::MONDAY)->subWeeks(self::WEEKS - 1),
            now()->endOfWeek(Carbon::SUNDAY),
        ];
    }

    public static function forUser(User $user): ?array
    {
        [$from, $to] = self::range();

        // count(rate) skips the trips that have no rate.
        $days = DB::table('trips')
            ->where('status', 'closed')
            ->whereBetween('delivery_date', [$from->toDateString(), $to->toDateString() . ' 23:59:59'])
            ->groupBy('delivery_date')
            ->selectRaw('delivery_date, count(*) as trips_count, count(rate) as rated_count, coalesce(sum(rate), 0) as amount')
            ->get();

        if ($days->isEmpty()) {
            return null;
        }

        // Every week is listed, also one with nothing in it.
        $weeks = [];

        for ($monday = $from->copy(); $monday <= $to; $monday->addWeek()) {
            $weeks[$monday->toDateString()] = ['label' => $monday->translatedFormat('M j'), 'trips' => 0, 'cost' => 0.0];
        }

        foreach ($days as $day) {
            $monday = Carbon::parse($day->delivery_date)->startOfWeek(Carbon::MONDAY)->toDateString();
            $weeks[$monday]['trips'] += (int) $day->trips_count;
            $weeks[$monday]['cost'] = round($weeks[$monday]['cost'] + (float) $day->amount, 2);
        }

        $weeks = array_values($weeks);

        return [
            'weeks' => $weeks,
            'charts' => [
                self::chart(__('Trips delivered'), $weeks, 'trips',
                    fn (int $trips) => (string) $trips,
                    fn (int $trips) => trans_choice(':count trip|:count trips', $trips)),
                self::chart(__('Cost, before VAT'), $weeks, 'cost',
                    fn (float $cost) => self::short($cost),
                    fn (float $cost) => '₱' . number_format($cost, 2)),
            ],
            'noRate' => (int) ($days->sum('trips_count') - $days->sum('rated_count')),
        ];
    }

    // One bar per week, its height against the tallest. Only the tallest is labelled on the chart;
    // the rest are read by pointing at them, or from the table.
    private static function chart(string $title, array $weeks, string $key, callable $short, callable $full): array
    {
        $values = array_column($weeks, $key);
        $top = max($values);
        $peak = $top > 0 ? array_search($top, $values, true) : false;
        $bars = [];

        foreach ($weeks as $index => $week) {
            $bars[] = [
                'label' => $week['label'],
                // 85, not 100: the tallest bar needs room above it for its number.
                'height' => $top > 0 ? round($week[$key] / $top * 85, 1) : 0,
                'peak' => $index === $peak ? $short($week[$key]) : null,
                'text' => $full($week[$key]),
            ];
        }

        return ['title' => $title, 'bars' => $bars];
    }

    // ₱950, ₱35.2K, ₱1.3M: short enough to sit above one bar.
    private static function short(float $amount): string
    {
        return match (true) {
            $amount >= 1000000 => '₱' . round($amount / 1000000, 1) . 'M',
            $amount >= 1000 => '₱' . round($amount / 1000, 1) . 'K',
            default => '₱' . number_format($amount),
        };
    }
}
