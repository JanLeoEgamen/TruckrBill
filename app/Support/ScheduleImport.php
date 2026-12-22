<?php

namespace App\Support;

use App\Models\Trip;
use Illuminate\Support\Facades\DB;

// The schedule CSV Logistics uploads: one row per store, with the columns of today's template.
// read() turns the file into rows, check() fills in the store, driver and rate and names every
// problem, create() saves the trips. check() runs again inside create(), so a preview that went
// stale (a truck deleted, the same file sent twice) cannot save bad trips.
class ScheduleImport
{
    public const COLUMNS = ['delivery_date', 'depot', 'plate_number', 'call_time', 'trip_number', 'total_boxes', 'pcs', 'store_code', 'store_name', 'store_address', 'location', 'driver', 'helper'];

    // What a person may change on the preview (edit()): the columns a problem comes from.
    public const EDITABLE = ['delivery_date', 'depot', 'plate_number', 'trip_number', 'store_code'];

    private const REQUIRED = ['delivery_date', 'depot', 'plate_number', 'store_code'];

    public const MAX_ROWS = 2000;

    public static function read(string $path): array
    {
        $handle = fopen($path, 'r');
        $header = fgetcsv($handle, null, ',', '"', '');

        if (! $header) {
            throw new RuleViolation('The file is empty.');
        }

        // Excel puts a byte order mark before the first header.
        $header = array_map(fn ($name) => mb_strtolower(trim(str_replace("\xEF\xBB\xBF", '', (string) $name))), $header);
        // Files made before the rename call the column "group_number".
        $header = array_map(fn ($name) => $name === 'group_number' ? 'trip_number' : $name, $header);

        if ($missing = array_diff(self::REQUIRED, $header)) {
            throw new RuleViolation('The file has no column: ' . implode(', ', $missing) . '. Use the CSV template.');
        }

        $rows = [];
        $line = 1;

        while (($values = fgetcsv($handle, null, ',', '"', '')) !== false) {
            $line++;
            $row = [];

            foreach (self::COLUMNS as $column) {
                $index = array_search($column, $header, true);
                $value = $index === false ? '' : trim((string) ($values[$index] ?? ''));
                // A file saved by Excel is often not UTF-8 (the ñ in a name).
                $row[$column] = mb_check_encoding($value, 'UTF-8') ? $value : mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
            }

            if (implode('', $row) === '') {
                continue;
            }

            $rows[] = $row + ['line' => $line];

            if (count($rows) > self::MAX_ROWS) {
                throw new RuleViolation('The file has more than ' . self::MAX_ROWS . ' rows. Split it by delivery date.');
            }
        }

        fclose($handle);

        if ($rows === []) {
            throw new RuleViolation('The file has no rows.');
        }

        return $rows;
    }

    // Each row gets: ok, problem, repeat, date, depot_id, truck, store, rate, driver_name, key (its trip).
    // Today's files list a store on several rows: those are ONE stop (`repeat` marks the extra rows).
    public static function check(array $rows): array
    {
        $depots = DB::table('depots')->whereNull('deleted_at')->get()->keyBy(fn ($d) => self::plain($d->name));

        $trucks = DB::table('trucks')
            ->join('truckers', 'truckers.id', '=', 'trucks.trucker_id')
            ->leftJoin('drivers', 'drivers.id', '=', 'trucks.driver_id')
            ->whereNull('trucks.deleted_at')
            ->get(['trucks.*', 'drivers.name as driver_name', 'truckers.fleet'])
            ->keyBy(fn ($t) => self::plain($t->plate_number));

        $stores = DB::table('stores')->whereNull('deleted_at')
            ->whereIn('code', array_values(array_unique(array_column($rows, 'store_code'))))
            ->get()->keyBy('code');

        $dates = array_values(array_unique(array_filter(array_map(fn ($r) => self::date($r['delivery_date']), $rows))));

        // Trips already saved for these days: sending the same file twice must not double them.
        $scheduled = [];

        if ($dates !== []) {
            DB::table('trips')->where('status', '!=', 'cancelled')
                ->whereBetween('delivery_date', [min($dates), max($dates) . ' 23:59:59'])
                ->get(['delivery_date', 'depot_id', 'truck_id', 'trip_number'])
                ->each(function ($trip) use (&$scheduled) {
                    $scheduled[self::key(substr($trip->delivery_date, 0, 10), $trip->depot_id, $trip->truck_id, $trip->trip_number)] = true;
                });
        }

        // A copy of a trip is refused whatever number it carries: the same depot, truck and day with the very same
        // stores as a trip already saved, or as another trip of this file, is the same trip twice.
        $saved = [];

        if ($dates !== []) {
            DB::table('trips')
                ->join('trip_stops', 'trip_stops.trip_id', '=', 'trips.id')
                ->join('stores', 'stores.id', '=', 'trip_stops.store_id')
                ->where('trips.status', '!=', 'cancelled')
                ->whereBetween('trips.delivery_date', [min($dates), max($dates) . ' 23:59:59'])
                ->get(['trips.id', 'trips.delivery_date', 'trips.depot_id', 'trips.truck_id', 'stores.code'])
                ->groupBy('id')
                ->each(function ($lines) use (&$saved) {
                    $first = $lines->first();
                    $saved[substr($first->delivery_date, 0, 10) . '|' . $first->depot_id . '|' . $first->truck_id][self::storeSet($lines->pluck('code'))] = true;
                });
        }

        $codesOf = [];
        $dayOf = [];

        foreach ($rows as $row) {
            $date = self::date($row['delivery_date']);
            $depot = $depots->get(self::plain($row['depot']));
            $truck = $trucks->get(self::plain($row['plate_number']));

            if ($date && $depot && $truck) {
                $key = self::key($date, $depot->id, $truck->id, $row['trip_number']);
                $codesOf[$key][] = $row['store_code'];
                $dayOf[$key] = $date . '|' . $depot->id . '|' . $truck->id;
            }
        }

        $copies = [];

        foreach ($codesOf as $key => $codes) {
            $set = self::storeSet($codes);

            if (isset($saved[$dayOf[$key]][$set])) {
                $copies[$key] = true;
            }

            $saved[$dayOf[$key]][$set] = true;
        }

        $finder = new RateFinder();
        $salaries = new SalaryFinder();
        $seen = [];

        // The helper is typed on any one row of a truck's day: an internal trip pays a crew only with one.
        $truckDay = fn (array $row) => implode('|', [self::date($row['delivery_date']), self::plain($row['depot']), self::plain($row['plate_number']), self::tripNumber($row['trip_number'])]);
        $helpers = [];

        foreach ($rows as $row) {
            if (($row['helper'] ?? '') !== '') {
                $helpers[$truckDay($row)] ??= $row['helper'];
            }
        }

        return array_map(function (array $row) use ($depots, $trucks, $stores, $scheduled, $copies, $finder, $salaries, $truckDay, $helpers, &$seen) {
            $date = self::date($row['delivery_date']);
            $depot = $depots->get(self::plain($row['depot']));
            $truck = $trucks->get(self::plain($row['plate_number']));
            $store = $stores->get($row['store_code']);
            $key = $date && $depot && $truck ? self::key($date, $depot->id, $truck->id, $row['trip_number']) : null;

            $problem = match (true) {
                $date === null => trim($row['delivery_date']) === ''
                    ? 'Delivery date is empty. Use ' . FlexibleDate::HINT
                    : 'Delivery date "' . mb_substr($row['delivery_date'], 0, 20) . '" is not a date. Use ' . FlexibleDate::HINT,
                $depot === null => 'Unknown depot',
                $truck === null => 'Plate not in masterlist',
                $store === null => 'Unknown store code',
                isset($scheduled[$key]) => 'Truck already scheduled that day',
                isset($copies[$key]) => 'Same trip already scheduled',
                default => null,
            };

            // The same truck, day and store again, with or without a problem: one line to fix, not one per copy.
            $line = self::stopKey($row);
            $repeat = isset($seen[$line]);
            $seen[$line] = true;

            // Our own truck is paid from the salary matrix, an outside one from the rates.
            $internal = $truck?->fleet === 'Internal';
            $rate = null;
            $pay = null;
            $basis = null;

            if ($problem === null && $internal) {
                $pay = $salaries->find((int) $depot->id, (int) $truck->truck_type_id, $store, $date);
                $basis = $pay['basis'] ?? null;
                $rate = $pay === null ? null : CrewPay::amounts((object) [
                    'driver_pay' => $pay['driver'], 'crew_pay' => $pay['crew'], 'helper' => $helpers[$truckDay($row)] ?? null,
                ])['total'];
            } elseif ($problem === null) {
                $found = $finder->explain((int) $depot->id, (int) $truck->truck_type_id, $store, $date);
                $rate = $found['amount'] ?? null;
                $basis = $found['basis'] ?? null;
            }

            return array_merge($row, [
                'internal' => $internal,
                'driver_pay' => $pay['driver'] ?? null,
                'crew_pay' => $pay['crew'] ?? null,
                'ok' => $problem === null,
                'problem' => $problem,
                'repeat' => $repeat,
                'date' => $date,
                'depot_id' => $depot?->id,
                'truck_id' => $truck?->id,
                'trucker_id' => $truck?->trucker_id,
                'truck_type_id' => $truck?->truck_type_id,
                'driver_id' => $truck?->driver_id,
                'driver_name' => $truck?->driver_name,
                'store_id' => $store?->id,
                'store_label' => $store?->name,
                'area' => $store?->city ?: $store?->province,
                'rate' => $rate,
                'rate_basis' => $basis,
                'key' => $key,
            ]);
        }, $rows);
    }

    // The stop a row is: day, depot, truck, group and store. Rows with the same one are copies of ONE stop.
    public static function stopKey(array $row): string
    {
        $date = self::date((string) $row['delivery_date']);

        return implode('|', [$date ?? $row['delivery_date'], self::plain($row['depot']), self::plain($row['plate_number']), self::tripNumber($row['trip_number']), $row['store_code']]);
    }

    // The preview after a person's edits. `$changes` is [line => [column => new text]] (only EDITABLE columns
    // count) and `$remove` a list of lines. A stop listed on several rows is ONE stop, so an edit or a removal
    // on the row that is shown reaches its copies too; otherwise a copy would turn up as a new row of its own.
    // Pure: the rows are not checked here (check() does that when the page is drawn).
    public static function edit(array $rows, array $changes, array $remove = []): array
    {
        $stops = [];

        foreach ($rows as $row) {
            $stops[$row['line']] = self::stopKey($row);
        }

        $change = [];
        $gone = [];

        foreach ($changes as $line => $columns) {
            if (isset($stops[(int) $line])) {
                $change[$stops[(int) $line]] = array_intersect_key($columns, array_flip(self::EDITABLE));
            }
        }

        foreach ($remove as $line) {
            if (isset($stops[(int) $line])) {
                $gone[$stops[(int) $line]] = true;
            }
        }

        $kept = [];

        foreach ($rows as $row) {
            $stop = $stops[$row['line']];

            if (isset($gone[$stop])) {
                continue;
            }

            foreach ($change[$stop] ?? [] as $column => $value) {
                $row[$column] = trim((string) $value);
            }

            $kept[] = $row;
        }

        return $kept;
    }

    // Save every trip of a file with no problem rows. Returns [trucker_id => number of trips].
    public static function create(array $rows): array
    {
        return self::save($rows)['made'];
    }

    // The same, and the ids of the trips made too (a trip added by hand opens its page).
    public static function save(array $rows): array
    {
        return DB::transaction(function () use ($rows) {
            // One upload at a time, so two people sending the same file cannot both pass the check.
            DB::table('depots')->orderBy('id')->lockForUpdate()->get(['id']);

            $rows = self::check($rows);

            if (collect($rows)->contains('ok', false)) {
                throw new RuleViolation('Some rows have problems now. Upload the file again.');
            }

            $made = [];
            $ids = [];
            $now = now();

            foreach (collect($rows)->groupBy('key') as $stops) {
                $first = $stops->first();
                // Boxes, pieces, call time and helper are typed once per truck, on any of its rows.
                $any = fn (string $column) => $stops->pluck($column)->first(fn ($value) => $value !== '') ?: null;
                $number = fn (string $column) => ($value = $any($column)) === null ? null : (int) preg_replace('/\D/', '', $value);

                $helper = mb_substr((string) $any('helper'), 0, 150) ?: null;
                $internal = $first['internal'];
                $driverPay = $internal ? $stops->max('driver_pay') : null;
                $crewPay = $internal ? $stops->max('crew_pay') : null;
                $rate = ! $internal ? $stops->max('rate') : (CrewPay::amounts((object) [
                    'driver_pay' => $driverPay, 'crew_pay' => $crewPay, 'helper' => $helper,
                ])['total'] ?? null);

                // The trip is paid its highest stop: that stop is where the rate comes from (an internal trip: the highest pay).
                $best = $stops->filter(fn (array $stop) => $stop['rate'] !== null)->sortByDesc('rate')->first();

                $tripId = DB::table('trips')->insertGetId([
                    'delivery_date' => $first['date'],
                    'depot_id' => $first['depot_id'],
                    'truck_id' => $first['truck_id'],
                    'truck_type_id' => $first['truck_type_id'],
                    'trucker_id' => $first['trucker_id'],
                    'driver_id' => $first['driver_id'],
                    'helper' => $helper,
                    'call_time' => mb_substr((string) $any('call_time'), 0, 20) ?: null,
                    'trip_number' => mb_substr(self::tripNumber($first['trip_number']), 0, 20),
                    'total_boxes' => $number('total_boxes'),
                    'total_pcs' => $number('pcs'),
                    'rate' => $rate,
                    'rate_basis' => $best['rate_basis'] ?? null,
                    // Our own trucks have no one to ask: the trip is ready for the depot.
                    'status' => $internal ? 'confirmed' : 'pending',
                    'confirmed_at' => $internal ? $now : null,
                    'is_internal' => $internal,
                    'driver_pay' => $driverPay,
                    'crew_pay' => $crewPay,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                DB::table('trip_stops')->insert($stops->where('repeat', false)->map(fn (array $stop) => [
                    'trip_id' => $tripId,
                    'store_id' => $stop['store_id'],
                    'depot_id' => $stop['depot_id'],
                    'delivery_date' => $stop['date'],
                    'rate' => $stop['rate'],
                    'rate_basis' => $stop['rate_basis'] ?? null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->values()->all());

                $made[$first['trucker_id']] = ($made[$first['trucker_id']] ?? 0) + 1;
                $ids[] = $tripId;
            }

            return ['made' => $made, 'ids' => $ids];
        });
    }

    // 05/20/2026 (the template), 5/20/26, 2026-05-20, May 20, 2026 ... as Y-m-d; null when it is none (FlexibleDate).
    public static function date(string $value): ?string
    {
        return FlexibleDate::parse($value);
    }

    private static function plain(?string $value): string
    {
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower((string) $value));
    }

    // Which trip of the truck that day: the first when nothing is typed, then 2, 3 ... The same truck on the same
    // day with the same number is ONE trip (its stores are the stops).
    public static function tripNumber(?string $value): string
    {
        $value = trim((string) $value);

        return $value === '' ? '1' : $value;
    }

    private static function key(string $date, int|string $depotId, int|string $truckId, ?string $tripNumber): string
    {
        return $date . '|' . $depotId . '|' . $truckId . '|' . self::tripNumber($tripNumber);
    }

    // The stores of a trip as one text (sorted), to tell a copy of a trip from a different one.
    private static function storeSet(iterable $codes): string
    {
        $codes = collect($codes)->map(fn ($code) => (string) $code)->unique()->sort()->values()->all();

        return implode(',', $codes);
    }
}
