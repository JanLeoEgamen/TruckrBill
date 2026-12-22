<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// The pay of an internal delivery: depot + truck type + destination, using the matrix in effect on the
// delivery date. The destination of a matrix row is matched with the store's name, then its city, its
// province and its area; else null: "No rate". Never 0 by accident (0 is a row that says free).
// Make ONE instance per save: it reads each depot + truck type's rows once.
class SalaryFinder
{
    private array $lists = [];

    // ['driver' => float, 'crew' => float, 'basis' => 'Salary matrix · Santa Rosa'] or null. $store: name, city, province, location.
    public function find(int $depotId, int $truckTypeId, object $store, string $date): ?array
    {
        $rows = $this->list($depotId, $truckTypeId)
            ->filter(fn (object $row) => substr((string) $row->effective_date, 0, 10) <= substr($date, 0, 10));

        foreach ([$store->name ?? null, $store->city ?? null, $store->province ?? null, $store->location ?? null] as $place) {
            $key = self::key($place);
            $match = $key === '' ? null : $rows->first(fn (object $row) => self::key($row->destination) === $key);

            if ($match) {
                return [
                    'driver' => (float) $match->driver_pay, 'crew' => (float) $match->crew_pay,
                    'basis' => RateFinder::words('Salary matrix', [$match->destination]),
                ];
            }
        }

        return null;
    }

    // Newest first, so the first match is the amount in effect.
    private function list(int $depotId, int $truckTypeId): Collection
    {
        return $this->lists[$depotId . '|' . $truckTypeId] ??= DB::table('salary_rates')
            ->whereNull('deleted_at')
            ->where('depot_id', $depotId)
            ->where('truck_type_id', $truckTypeId)
            ->orderByDesc('effective_date')
            ->orderByDesc('id')
            ->get();
    }

    // As trip rates compare places, and also without "(Capital)": "City of Tarlac (Capital)" is Tarlac.
    public static function key(?string $value): string
    {
        return RateFinder::key(preg_replace('/\([^)]*\)/u', ' ', (string) $value));
    }
}
