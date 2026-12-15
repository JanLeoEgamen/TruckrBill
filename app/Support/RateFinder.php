<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// The price of a delivery: depot + truck type, using the price in effect on the delivery date.
//   1. the store's province and city;
//   2. else the province-wide price (a rate with no city);
//   3. else the lowest price of the store's area (location);
//   4. else null: "No rate". Never 0.
// A trip's rate is the highest of its stop rates. Make ONE instance per save: it reads each
// depot + truck type's price list once, however many stops ask.
class RateFinder
{
    private array $lists = [];

    public function find(int $depotId, int $truckTypeId, object $store, string $date): ?float
    {
        $rates = $this->list($depotId, $truckTypeId)
            ->filter(fn (object $rate) => substr((string) $rate->effective_date, 0, 10) <= substr($date, 0, 10));

        $province = self::key($store->province ?? null);
        $city = self::key($store->city ?? null);
        $location = self::key($store->location ?? null);

        if ($province !== '' && $city !== '') {
            $match = $rates->first(fn (object $r) => self::key($r->province) === $province && self::key($r->city) === $city);

            if ($match) {
                return (float) $match->amount;
            }
        }

        if ($province !== '') {
            $match = $rates->first(fn (object $r) => self::key($r->province) === $province && self::key($r->city) === '');

            if ($match) {
                return (float) $match->amount;
            }
        }

        if ($location !== '') {
            // The current price of every place in the area, then the lowest of them.
            $current = $rates->filter(fn (object $r) => self::key($r->location) === $location)
                ->unique(fn (object $r) => self::key($r->province) . '|' . self::key($r->city));

            if ($current->isNotEmpty()) {
                return (float) $current->min('amount');
            }
        }

        return null;
    }

    // Newest first, so the first match is the price in effect.
    private function list(int $depotId, int $truckTypeId): Collection
    {
        return $this->lists[$depotId . '|' . $truckTypeId] ??= DB::table('rates')
            ->whereNull('deleted_at')
            ->where('depot_id', $depotId)
            ->where('truck_type_id', $truckTypeId)
            ->orderByDesc('effective_date')
            ->orderByDesc('id')
            ->get();
    }

    // "City of Manila", "Manila City" and "manila" are the same place, and so are "Parañaque",
    // "Paranaque" and the garbled "ParaÃ±aque" some spreadsheet rows carry.
    public static function key(?string $value): string
    {
        $value = strtr(mb_strtolower(trim((string) $value)), ['ñ' => 'n', 'ã±' => 'n', 'ã‘' => 'n']);
        $value = preg_replace('/\bcity of\b|\bcity\b/u', ' ', $value);

        return trim(preg_replace('/\s+/u', ' ', $value));
    }
}
