<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

// The salary matrix spreadsheet as it is laid out today, on its first sheet:
//   - blocks titled "Driver (Elf Truck)" / "Crew (10W Truck)" ..., a "From\To" row under each title,
//     origins down the first column and destinations across;
//   - "Incentive Table" in a cell: a farm to farm transfer, paid by the farm transfer incentive table;
//   - a DC incentive table ("FROM DC VAL" ...): the same for every truck type, "FREE" = 0.
// Where the file gives two amounts for one trip, the first one stands and the conflict is reported.
class SalaryMatrix
{
    // The spreadsheet's origins => [depot, its profit center when it has to be made].
    private const DEPOTS = [
        'madera farm' => ['MADERA', null],
        'san pascual farm' => ['SAN PASCUAL', null],
        'victory farm' => ['VICTORY', null],
        'dc plaridel' => ['PLARIDEL', null],
        'dc sta rosa' => ['STA ROSA', null],
        'dc val' => ['VALENZUELA', null],
    ];

    // Destinations written differently in the file than a store would have them.
    private const PLACES = ['Zambales (iba)' => 'Iba'];

    private const TYPES = ['ELF', 'FORWARD', '10W'];

    // $grid: row number => [column number => value].
    // Returns ['rates' => [[depot, type, destination, driver_pay, crew_pay]], 'conflicts' => [text]].
    public static function read(array $grid): array
    {
        $cells = [];
        $conflicts = [];

        $put = function (string $role, string $depot, string $type, string $destination, float $amount) use (&$cells, &$conflicts) {
            $key = $depot . '|' . $type . '|' . $destination;

            if (isset($cells[$key][$role])) {
                if ($cells[$key][$role] !== $amount) {
                    $conflicts[$key . $role] = $role . ', ' . $type . ', ' . $depot . ' to ' . $destination . ': ' . $cells[$key][$role] . ' and ' . $amount;
                }

                return;
            }

            $cells[$key][$role] = $amount;
        };

        $farm = self::farmIncentives($grid);

        foreach ($grid as $rowNumber => $row) {
            foreach ($row as $column => $value) {
                if (trim($value) !== 'From\\To' || ! preg_match('/^(Driver|Crew) \((Elf|Forward|10W) Truck\)/i', trim($grid[$rowNumber - 1][$column] ?? ''), $title)) {
                    continue;
                }

                $role = mb_strtolower($title[1]);
                $type = mb_strtoupper($title[2]);

                // Down the origins, then across the destinations, each until the first empty cell.
                for ($line = $rowNumber + 1; trim($grid[$line][$column] ?? '') !== ''; $line++) {
                    $from = mb_strtolower(trim($grid[$line][$column]));
                    $depot = self::DEPOTS[$from][0] ?? null;

                    if ($depot === null) {
                        continue;
                    }

                    for ($across = $column + 1; trim($row[$across] ?? '') !== ''; $across++) {
                        $name = trim($row[$across]);
                        $amount = trim($grid[$line][$across] ?? '');

                        // A depot to itself is not a trip.
                        if (mb_strtolower($name) === $from) {
                            continue;
                        }

                        if (strcasecmp($amount, 'Incentive Table') === 0) {
                            $amount = $farm[$type][$role] ?? '';
                        }

                        if (is_numeric($amount)) {
                            $put($role, $depot, $type, self::PLACES[$name] ?? $name, (float) $amount);
                        }
                    }
                }
            }
        }

        self::dcIncentives($grid, $put);

        $rates = [];

        foreach ($cells as $key => $amounts) {
            [$depot, $type, $destination] = explode('|', $key);
            $rates[] = [
                'depot' => $depot, 'type' => $type, 'destination' => $destination,
                'driver_pay' => $amounts['driver'] ?? 0.0, 'crew_pay' => $amounts['crew'] ?? 0.0,
            ];
        }

        if ($rates === []) {
            throw new RuleViolation('No salary amounts were found. Is this the salary matrix file?');
        }

        return ['rates' => $rates, 'conflicts' => array_values($conflicts)];
    }

    // Save the rows, making the depots and truck types they name. Returns [added, updated].
    public static function save(array $rates, string $from): array
    {
        $now = now();
        $depots = [];
        $types = [];

        foreach (array_unique(array_column($rates, 'depot')) as $name) {
            $depots[$name] = self::record('depots', $name);
        }

        foreach (array_unique(array_column($rates, 'type')) as $name) {
            $types[$name] = self::record('truck_types', $name);
        }

        $existing = DB::table('salary_rates')->whereNull('deleted_at')->whereDate('effective_date', $from)->get()
            ->keyBy(fn (object $row) => $row->depot_id . '|' . $row->truck_type_id . '|' . mb_strtolower($row->destination));

        $new = [];
        $updated = 0;

        foreach ($rates as $rate) {
            $depotId = $depots[$rate['depot']];
            $typeId = $types[$rate['type']];
            $old = $existing->get($depotId . '|' . $typeId . '|' . mb_strtolower($rate['destination']));
            $amounts = ['driver_pay' => $rate['driver_pay'], 'crew_pay' => $rate['crew_pay']];

            if (! $old) {
                $new[] = $amounts + [
                    'depot_id' => $depotId, 'truck_type_id' => $typeId, 'destination' => $rate['destination'],
                    'effective_date' => $from, 'created_at' => $now, 'updated_at' => $now,
                ];
            } elseif ((float) $old->driver_pay !== $rate['driver_pay'] || (float) $old->crew_pay !== $rate['crew_pay']) {
                DB::table('salary_rates')->where('id', $old->id)->update($amounts + ['updated_at' => $now]);
                $updated++;
            }
        }

        foreach (array_chunk($new, 200) as $chunk) {
            DB::table('salary_rates')->insert($chunk);
        }

        return [count($new), $updated];
    }

    // The id of the depot / truck type with this name, made (or brought back) when there is none.
    private static function record(string $table, string $name): int
    {
        $row = DB::table($table)->where('name', $name)->first();

        if (! $row) {
            return (int) DB::table($table)->insertGetId(['name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        }

        if ($row->deleted_at !== null) {
            DB::table($table)->where('id', $row->id)->update(['deleted_at' => null]);
        }

        return (int) $row->id;
    }

    // "6W ELF TRUCK" with "DRIVER: 200" and "CREW: 150" under it, and the same for the other sizes.
    private static function farmIncentives(array $grid): array
    {
        $found = [];

        foreach ($grid as $rowNumber => $row) {
            foreach ($row as $column => $value) {
                if (! preg_match('/^\d+W (ELF|FORWARD|WINGVAN) TRUCK$/i', trim($value), $title)) {
                    continue;
                }

                $type = strcasecmp($title[1], 'WINGVAN') === 0 ? '10W' : mb_strtoupper($title[1]);

                for ($line = $rowNumber + 1; $line <= $rowNumber + 4; $line++) {
                    if (preg_match('/^(DRIVER|CREW)\s*:?\s*(\d+)/i', trim($grid[$line][$column] ?? ''), $amount)) {
                        $found[$type][mb_strtolower($amount[1])] = $amount[2];
                    }
                }
            }
        }

        return $found;
    }

    private static function dcIncentives(array $grid, callable $put): void
    {
        foreach ($grid as $rowNumber => $row) {
            if (! preg_match('/^FROM (DC .+)$/i', trim($row[1] ?? ''), $title)) {
                continue;
            }

            $depot = self::DEPOTS[mb_strtolower(trim($title[1]))][0] ?? null;

            if ($depot === null) {
                continue;
            }

            foreach (array_slice($row, 1, null, true) as $column => $destination) {
                if (trim($destination) === '') {
                    continue;
                }

                foreach ([$rowNumber + 1, $rowNumber + 2] as $line) {
                    $role = mb_strtolower(trim($grid[$line][1] ?? ''));
                    $amount = trim($grid[$line][$column] ?? '');
                    $amount = strcasecmp($amount, 'FREE') === 0 ? '0' : $amount;

                    if (($role === 'driver' || $role === 'crew') && is_numeric($amount)) {
                        foreach (self::TYPES as $type) {
                            $put($role, $depot, $type, trim($destination), (float) $amount);
                        }
                    }
                }
            }
        }
    }
}
