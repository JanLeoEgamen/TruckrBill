<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

// Master data -> Stores -> Sync: the stores follow the company customer list (view `customers_dbase`
// of the `items` connection, read only). A customer is a store by its number (stores.code). A new
// number is added, a known one is updated. A value the list leaves blank NEVER erases what the store
// already has, and no store is removed: one the list does not have stays as it is, and a deleted one
// stays deleted.
class StoreSync
{
    public const VIEW = 'customers_dbase';

    // store column => [column of the view, the most characters the store column holds]
    private const COLUMNS = [
        'name' => ['bos_customer_name', 200],
        'address' => ['ship_to_address', 500],
        'city' => ['city', 100],
        'province' => ['province', 100],
        'location' => ['bos_location', 100],
        'sale_type' => ['distribution_channel', 30],
    ];

    // The customer list: store code => its rows (a number can be listed more than once), each as
    // store column => value, null where the list has nothing.
    public static function customers(): array
    {
        $rows = DB::connection('items')->table(self::VIEW)
            ->select(['customer_number', ...array_column(self::COLUMNS, 0)])
            ->cursor();

        $customers = [];

        foreach ($rows as $row) {
            $code = mb_strtoupper(trim((string) $row->customer_number));

            if ($code === '' || $code === '-' || mb_strlen($code) > 30) {
                continue;
            }

            $values = [];

            foreach (self::COLUMNS as $column => [$source, $length]) {
                $value = trim(preg_replace('/\s+/u', ' ', (string) $row->{$source}) ?? '');

                // A lone dash is how the list writes "none".
                $values[$column] = $value === '' || $value === '-' ? null : trim(mb_substr($value, 0, $length));
            }

            // The list writes both "Consignment" and "CONSIGNMENT": one spelling, one filter choice.
            if ($values['sale_type'] !== null) {
                $values['sale_type'] = mb_convert_case($values['sale_type'], MB_CASE_TITLE);
            }

            $customers[$code][] = $values;
        }

        return $customers;
    }

    // Bring the stores in line with `$customers`. `$apply` false = only say what would happen.
    // Returns counts: ['added', 'updated', 'deleted' (left deleted), 'unlisted' (not in the list)].
    public static function run(array $customers, bool $apply): array
    {
        return DB::transaction(function () use ($customers, $apply) {
            $stores = DB::table('stores')->lockForUpdate()->get()
                ->keyBy(fn (object $store) => mb_strtoupper(trim($store->code)));

            $now = now();
            $adds = $writes = [];
            $deleted = $listed = 0;

            foreach ($customers as $code => $rows) {
                $code = (string) $code; // a numeric array key comes back as an int
                $store = $stores->get($code);

                if ($store && $store->deleted_at !== null) {
                    $deleted++;

                    continue;
                }

                $row = self::pick($rows, $store);

                if (! $store) {
                    // A store cannot be without a name.
                    if ($row['name'] !== null) {
                        $adds[] = ['code' => $code] + $row + ['created_at' => $now, 'updated_at' => $now];
                    }

                    continue;
                }

                $listed++;
                $changes = array_filter($row, fn (?string $value, string $column) => $value !== null && $value !== (string) $store->{$column}, ARRAY_FILTER_USE_BOTH);

                if ($changes !== []) {
                    $writes[] = array_merge((array) $store, $changes, ['updated_at' => $now]);
                }
            }

            if ($apply) {
                foreach (array_chunk($writes, 200) as $chunk) {
                    DB::table('stores')->upsert($chunk, ['id'], [...array_keys(self::COLUMNS), 'updated_at']);
                }

                foreach (array_chunk($adds, 200) as $chunk) {
                    DB::table('stores')->insert($chunk);
                }
            }

            return [
                'added' => count($adds),
                'updated' => count($writes),
                'deleted' => $deleted,
                'unlisted' => $stores->whereNull('deleted_at')->count() - $listed,
            ];
        });
    }

    // The sentences the person reads before confirming (`$done` false) and after.
    public static function summary(array $result, bool $done): string
    {
        $stores = fn (int $count) => number_format($count) . ($count === 1 ? ' store' : ' stores');
        $sentences = [];

        if ($result['added']) {
            $sentences[] = $stores($result['added']) . ($done ? ' added.' : ' to add.');
        }

        if ($result['updated']) {
            $sentences[] = $stores($result['updated']) . ($done ? ' updated.' : ' to update.');
        }

        if (! $result['added'] && ! $result['updated']) {
            $sentences[] = 'The stores are already up to date.';
        }

        if ($result['unlisted']) {
            $sentences[] = $stores($result['unlisted']) . ' not in the customer list, left as ' . ($result['unlisted'] === 1 ? 'it is.' : 'they are.');
        }

        if ($result['deleted']) {
            $sentences[] = $stores($result['deleted']) . ' deleted here, left deleted.';
        }

        return implode(' ', $sentences);
    }

    // Which row speaks for a number listed more than once: one with the name the store already has,
    // else the one with the most filled in. Ties go by the text, so every run picks the same row.
    private static function pick(array $rows, ?object $store): array
    {
        if (count($rows) === 1) {
            return $rows[0];
        }

        if ($store) {
            $name = mb_strtolower($store->name);
            $rows = array_values(array_filter($rows, fn (array $row) => mb_strtolower((string) $row['name']) === $name)) ?: $rows;
        }

        usort($rows, fn (array $a, array $b) => [count(array_filter($b)), implode('|', $a)] <=> [count(array_filter($a)), implode('|', $b)]);

        return $rows[0];
    }
}
