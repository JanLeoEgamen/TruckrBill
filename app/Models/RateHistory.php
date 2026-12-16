<?php

namespace App\Models;

use App\Support\RateFinder;
use App\Support\TableCache;
use Illuminate\Support\Facades\DB;

// The history of a price (Master Data -> Rates -> History): the changes made to a rate's price
// (`rate_histories`, append only) and who added each rate (`rates.created_by`).
class RateHistory
{
    protected const TABLE = 'rate_histories';

    // One row per price that really moved; both arrays are keyed by rate id.
    public static function record(array $oldAmounts, array $newAmounts): void
    {
        $rows = [];
        $now = now();

        foreach ($newAmounts as $rateId => $amount) {
            if (isset($oldAmounts[$rateId]) && round((float) $oldAmounts[$rateId], 2) !== round((float) $amount, 2)) {
                $rows[] = ['rate_id' => $rateId, 'old_amount' => $oldAmounts[$rateId], 'new_amount' => $amount, 'changed_by' => auth()->id(), 'changed_at' => $now];
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table(self::TABLE)->insert($chunk);
        }
    }

    // What makes two rates one price: the same depot, truck type and place, as an import tells them apart.
    private static function place(object $rate): string
    {
        return implode('|', [
            (int) $rate->depot_id, (int) $rate->truck_type_id,
            RateFinder::key($rate->location), RateFinder::key($rate->province), RateFinder::key($rate->city),
        ]);
    }

    // The rates the Rates page lists, one per place: the price in effect today, or the first to come
    // where none has started. The others are under History.
    public static function currentIds(): array
    {
        $rates = TableCache::remember(['rates'], 'rates.places', fn () => DB::table('rates')
            ->whereNull('deleted_at')
            ->orderBy('effective_date')
            ->orderBy('id')
            ->get(['id', 'depot_id', 'truck_type_id', 'location', 'province', 'city', 'effective_date'])
            ->map(fn (object $rate) => [(int) $rate->id, self::place($rate), substr((string) $rate->effective_date, 0, 10)])
            ->all());

        $today = now()->toDateString();
        $shown = [];

        // Oldest first: each price that has started replaces the one before it (of one date, the newest
        // record, as RateFinder picks it).
        foreach ($rates as [$id, $place, $from]) {
            if ($from <= $today || ! isset($shown[$place]) || $shown[$place][1] === $from) {
                $shown[$place] = [$id, $from];
            }
        }

        return array_column($shown, 0);
    }

    // A new price is usually a new rate with a later start date, so the history of a rate is every
    // start date of its price: same depot, truck type and place (as an import tells rates apart).
    // Newest start date first; `state` marks the one in effect today and those still to come.
    public static function of(object $rate): array
    {
        $versions = DB::table('rates as r')
            ->leftJoin('users as u', 'u.id', '=', 'r.created_by')
            ->whereNull('r.deleted_at')
            ->where('r.depot_id', $rate->depot_id)
            ->where('r.truck_type_id', $rate->truck_type_id)
            ->orderByDesc('r.effective_date')
            ->orderByDesc('r.id')
            ->select(['r.id', 'r.depot_id', 'r.truck_type_id', 'r.location', 'r.province', 'r.city', 'r.amount', 'r.effective_date', 'r.created_at'])
            ->selectRaw(User::fullNameSql('u') . ' as added_by')
            ->get()
            ->filter(fn (object $row) => self::place($row) === self::place($rate))
            ->values();

        $changes = DB::table(self::TABLE . ' as h')
            ->leftJoin('users as u', 'u.id', '=', 'h.changed_by')
            ->whereIn('h.rate_id', $versions->pluck('id'))
            ->orderByDesc('h.id')
            ->select(['h.rate_id', 'h.old_amount', 'h.new_amount', 'h.changed_at'])
            ->selectRaw(User::fullNameSql('u') . ' as changed_by')
            ->get()
            ->groupBy('rate_id');

        $today = now()->toDateString();
        // Newest first, so the first one that has started is the price in effect, as RateFinder picks it.
        $current = $versions->first(fn (object $row) => substr((string) $row->effective_date, 0, 10) <= $today)?->id;

        return $versions->map(function (object $row) use ($changes, $current, $today) {
            $from = substr((string) $row->effective_date, 0, 10);

            return [
                'id' => (int) $row->id,
                'amount' => (float) $row->amount,
                'effective_date' => $from,
                'state' => $row->id === $current ? 'current' : ($from > $today ? 'upcoming' : 'past'),
                'added_at' => $row->created_at,
                'added_by' => $row->added_by,
                'changes' => ($changes[$row->id] ?? collect())->map(fn (object $change) => [
                    'old_amount' => (float) $change->old_amount,
                    'new_amount' => (float) $change->new_amount,
                    'changed_at' => $change->changed_at,
                    'changed_by' => $change->changed_by,
                ])->all(),
            ];
        })->all();
    }
}
