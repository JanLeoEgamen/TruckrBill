<?php

namespace App\Console\Commands;

use App\Models\RateHistory;
use App\Models\TaxCode;
use App\Support\RuleViolation;
use App\Support\Xlsx;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

// Bring the starting data in from the AppSheet spreadsheets:
//   truckrbill_masterlist.xlsx  depots, truckers, drivers, trucks, rates (and any new truck type they name)
//   DIR LIST v2.xlsx            stores (sheet "customers"; the code in an upload is its customer_number)
// Safe to run again: a record is matched by its code / plate / name and updated, never duplicated.
// Users and PINs are not imported: people get their own sign-in.
class ImportMasterData extends Command
{
    protected $signature = 'truckrbill:import {folder : The folder that holds the two spreadsheets} {--dry-run : Count what would be imported, save nothing}';

    protected $description = 'Import truckers, trucks, drivers, rates, depots and stores from the Excel files';

    public const MASTER = 'truckrbill_masterlist.xlsx';

    public const STORES = 'DIR LIST v2.xlsx';

    private array $skipped = [];

    // Truck type name => id, as far as this run has needed it.
    private array $truckTypes = [];

    public function handle(): int
    {
        $folder = rtrim($this->argument('folder'), '/\\') . DIRECTORY_SEPARATOR;

        foreach ([self::MASTER, self::STORES] as $file) {
            if (! is_file($folder . $file)) {
                $this->error('Missing file: ' . $folder . $file);

                return self::FAILURE;
            }
        }

        $this->truckTypes = [];
        ini_set('memory_limit', '1G');
        DB::beginTransaction();

        try {
            $this->depots($folder . self::MASTER);
            $this->truckers($folder . self::MASTER);
            $this->drivers($folder . self::MASTER);
            $this->trucks($folder . self::MASTER);
            $this->rates($folder . self::MASTER);
            $this->stores($folder . self::STORES);
        } catch (RuleViolation $violation) {
            DB::rollBack();
            $this->error($violation->getMessage());

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            DB::rollBack();
            $this->warn('Dry run: nothing was saved.');
        } else {
            DB::commit();
        }

        foreach ($this->skipped as $reason => $count) {
            $this->warn('Skipped ' . $count . ': ' . $reason);
        }

        return self::SUCCESS;
    }

    private function depots(string $file): void
    {
        $count = 0;

        foreach (Xlsx::rows($file, 'profit_center') as $row) {
            $this->save('depots', ['name' => $this->text($row['depot'] ?? '')], ['profit_center' => $this->text($row['profit_center'] ?? '') ?: null]);
            $count++;
        }

        $this->info('Depots: ' . $count);
    }

    private function truckers(string $file): void
    {
        $count = 0;
        $taxCodes = DB::table('tax_codes')->whereNull('deleted_at')->get(['id', 'type', 'code'])
            ->mapWithKeys(fn (object $tax) => [$tax->type . ' ' . $tax->code => $tax->id]);

        foreach (Xlsx::rows($file, 'logistic_trucker') as $row) {
            $code = mb_strtoupper($this->text($row['trucker_id'] ?? ''));
            $name = $this->text($row['trucker_company_name'] ?? '');

            if ($code === '' || $name === '') {
                $this->skip('trucker with no code or name');

                continue;
            }

            if (str_contains(mb_strtolower($code . ' ' . $name), 'test')) {
                $this->skip('test trucker (and its trucks and drivers)');

                continue;
            }

            $value = fn (string $column) => $this->text($row[$column] ?? '') ?: null;

            // The sheet names a tax code; one that is not on the Tax Codes page is reported, and what
            // the trucker already has is kept.
            $taxes = [];

            foreach ([['vat_code_id', 'vat_code', TaxCode::VAT], ['wtax_code_id', 'wtax', TaxCode::WITHHOLDING]] as [$key, $column, $type]) {
                $typed = mb_strtoupper($this->text($row[$column] ?? ''));

                if ($typed === '') {
                    continue;
                }

                if (isset($taxCodes[$type . ' ' . $typed])) {
                    $taxes[$key] = $taxCodes[$type . ' ' . $typed];
                } else {
                    $this->skip('tax code that is not on the Tax Codes page (the trucker was still imported)');
                }
            }

            $account = $this->glAccount($this->whole($row['gl_account_number'] ?? ''), $value('gl_account_description'));

            $this->save('truckers', ['code' => $code], $taxes + $account + [
                'company_name' => $name,
                'address' => $value('address'),
                'bos_code' => $this->whole($row['bos_code'] ?? ''),
                'contact_name' => $value('contact_person_name'),
                'contact_email' => filter_var($this->text($row['contact_person_email'] ?? ''), FILTER_VALIDATE_EMAIL) ?: null,
            ]);
            $count++;
        }

        $this->info('Truckers: ' . $count);
    }

    private function drivers(string $file): void
    {
        $truckers = DB::table('truckers')->pluck('id', 'code');
        $count = 0;

        foreach (Xlsx::rows($file, 'truck_user') as $row) {
            $code = mb_strtoupper($this->text($row['uid'] ?? ''));
            $name = $this->text($row['name'] ?? '');
            $truckerId = $truckers[mb_strtoupper($this->text($row['trucker_id'] ?? ''))] ?? null;

            if ($code === '' || $name === '' || $truckerId === null) {
                $this->skip('driver with no code, name or known trucker');

                continue;
            }

            $this->save('drivers', ['code' => $code], [
                'trucker_id' => $truckerId,
                'name' => $name,
                'role' => str_starts_with(mb_strtoupper($this->text($row['role'] ?? '')), 'DRIVER') ? 'Driver' : 'Crew',
                'mobile' => $this->whole($row['mobile_number'] ?? ''),
                'email' => filter_var($this->text($row['email'] ?? ''), FILTER_VALIDATE_EMAIL) ?: null,
            ]);
            $count++;
        }

        $this->info('Drivers and crew: ' . $count);
    }

    private function trucks(string $file): void
    {
        $truckers = DB::table('truckers')->pluck('id', 'code');
        $drivers = DB::table('drivers')->pluck('id', 'code');
        $count = 0;

        foreach (Xlsx::rows($file, 'truck_list') as $row) {
            $plate = mb_strtoupper($this->text($row['truck_plate_number'] ?? ''));
            $truckerId = $truckers[mb_strtoupper($this->text($row['trucker_id'] ?? ''))] ?? null;
            $type = mb_strtoupper($this->text($row['truck_model'] ?? ''));

            if ($plate === '' || $truckerId === null || $type === '') {
                $this->skip('truck with no plate, type or known trucker');

                continue;
            }

            $this->save('trucks', ['plate_number' => $plate], [
                'trucker_id' => $truckerId,
                'truck_type_id' => $this->truckTypeId($type),
                'capacity_pcs' => (int) (float) ($row['truck_capacity_pcs/box'] ?? 0) ?: null,
                'capacity_box' => (int) (float) ($row['truck_capacity_box'] ?? 0) ?: null,
                'driver_id' => $drivers[mb_strtoupper($this->text($row['driver_id'] ?? ''))] ?? null,
            ]);
            $count++;
        }

        $this->info('Trucks: ' . $count);
    }

    private function rates(string $file): void
    {
        $depots = DB::table('depots')->pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [mb_strtoupper($name) => $id]);
        $count = 0;

        foreach (Xlsx::rows($file, 'rates') as $row) {
            $depotId = $depots[mb_strtoupper($this->text($row['start_point'] ?? ''))] ?? null;
            $amount = (float) ($row['rates'] ?? 0);
            $effective = $this->date($row['effective'] ?? '');
            $type = mb_strtoupper($this->text($row['vehicle_type'] ?? ''));

            if ($depotId === null || $amount <= 0 || $effective === null || $type === '') {
                $this->skip('rate with no known depot, truck type, price or start date');

                continue;
            }

            $this->save('rates', [
                'depot_id' => $depotId,
                'truck_type_id' => $this->truckTypeId($type),
                'location' => $this->text($row['location'] ?? '') ?: null,
                'province' => $this->text($row['province'] ?? '') ?: null,
                'city' => $this->text($row['city'] ?? '') ?: null,
                'effective_date' => $effective,
            ], ['amount' => $amount]);
            $count++;
        }

        $this->info('Rates: ' . $count);
    }

    // Thousands of rows: the existing ones are read once, new ones inserted in chunks.
    private function stores(string $file): void
    {
        $existing = DB::table('stores')->pluck('id', 'code');
        $new = [];
        $seen = [];
        $now = now();
        $count = 0;

        foreach (Xlsx::rows($file, 'customers') as $row) {
            $code = trim((string) $this->whole($row['customer_number'] ?? ''), " -"); // a lone dash means none
            $name = $this->text($row['bos_customer_name'] ?? '') ?: $this->text($row['customer_name'] ?? '');

            if ($code === '' || $name === '') {
                $this->skip('store with no customer number or name');

                continue;
            }

            if (isset($seen[$code])) {
                $this->skip('store listed twice (the first one is kept)');

                continue;
            }

            $seen[$code] = true;
            $count++;

            $values = [
                'name' => mb_substr($name, 0, 200),
                'address' => mb_substr($this->text($row['ship_to_address'] ?? ''), 0, 500) ?: null,
                'city' => mb_substr($this->text($row['city'] ?? ''), 0, 100) ?: null,
                'province' => mb_substr($this->text($row['province'] ?? ''), 0, 100) ?: null,
                'location' => mb_substr($this->text($row['bos_location'] ?? ''), 0, 100) ?: null,
                'sale_type' => mb_substr($this->text($row['sale_type'] ?? ''), 0, 30) ?: null,
                'updated_at' => $now,
            ];

            if (isset($existing[$code])) {
                DB::table('stores')->where('id', $existing[$code])->update($values);
            } else {
                $new[] = ['code' => $code, 'created_at' => $now] + $values;
            }
        }

        foreach (array_chunk($new, 200) as $chunk) {
            DB::table('stores')->insert($chunk);
        }

        $this->info('Stores: ' . $count);
    }

    // The trucker's GL account: one the list does not have is added, a deleted one brought back. No
    // number in the sheet keeps what the trucker has.
    private function glAccount(?string $number, ?string $name): array
    {
        if ($number === null) {
            return [];
        }

        $number = mb_substr($number, 0, 30);
        $account = DB::table('gl_accounts')->where('account_number', $number)->first(['id', 'deleted_at']);

        if (! $account || $account->deleted_at !== null) {
            $this->save('gl_accounts', ['account_number' => $number], ($account ? [] : ['name' => mb_substr($name ?? $number, 0, 150)]) + ['deleted_at' => null]);
        }

        return ['gl_account_id' => (int) DB::table('gl_accounts')->where('account_number', $number)->value('id')];
    }

    // The sheets name a truck type: one the list does not have is added, a deleted one brought back.
    private function truckTypeId(string $name): int
    {
        $name = mb_substr($name, 0, 30);

        if (isset($this->truckTypes[$name])) {
            return $this->truckTypes[$name];
        }

        $type = DB::table('truck_types')->where('name', $name)->first(['id', 'deleted_at']);

        if (! $type || $type->deleted_at !== null) {
            $this->info('Truck type added: ' . $name);
            $this->save('truck_types', ['name' => $name], ['deleted_at' => null]);
        }

        return $this->truckTypes[$name] = (int) DB::table('truck_types')->where('name', $name)->value('id');
    }

    // Insert, or update the row that matches $match.
    private function save(string $table, array $match, array $values): void
    {
        $query = DB::table($table);

        foreach ($match as $column => $value) {
            if ($value === null) {
                $query->whereNull($column);
            } elseif ($column === 'effective_date') {
                $query->whereDate($column, $value);
            } else {
                $query->where($column, $value);
            }
        }

        $row = $query->first($table === 'rates' ? ['id', 'amount'] : ['id']);

        if ($row) {
            DB::table($table)->where('id', $row->id)->update($values + ['updated_at' => now()]);

            if ($table === 'rates') {
                RateHistory::record([$row->id => $row->amount], [$row->id => $values['amount']]);
            }
        } else {
            DB::table($table)->insert($match + $values + ['created_at' => now(), 'updated_at' => now()]);
        }
    }

    // The sheets carry stray tabs and double spaces.
    private function text(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', $value));
    }

    // A code Excel stored as a number: "3008642.0" and "5.600101E7" are 3008642 and 56001010.
    private function whole(string $value): ?string
    {
        $value = $this->text($value);

        if ($value !== '' && preg_match('/^\d+(\.\d+)?(E\+?\d+)?$/i', $value) && (str_contains($value, '.') || stripos($value, 'E') !== false)) {
            return sprintf('%.0f', (float) $value);
        }

        return $value === '' ? null : $value;
    }

    // An Excel day number (45931) or a written date.
    private function date(string $value): ?string
    {
        if (is_numeric($value) && (float) $value > 30000) {
            return Carbon::create(1899, 12, 30)->addDays((int) (float) $value)->toDateString();
        }

        $time = $value === '' ? false : strtotime($value);

        return $time === false ? null : date('Y-m-d', $time);
    }

    private function skip(string $reason): void
    {
        $this->skipped[$reason] = ($this->skipped[$reason] ?? 0) + 1;
    }
}
