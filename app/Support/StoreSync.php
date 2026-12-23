<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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
        // Stop files can be asked per counter type and per mother account (System Configuration → Stop files).
        // Written as the store's pick lists spell them (see `counterType()` / `yesNo()`).
        'counter_type' => ['counter_type', 20],
        'is_mother_account' => ['is_mother_account', 20], // read as written ("false"), stored as Yes / No
    ];

    // How many stores of each kind the preview lists by name; the rest are only counted.
    public const SAMPLE = 100;

    // The store fields a person may pick to sync (Sync window), in the order they are listed.
    public static function fields(): array
    {
        return array_keys(self::COLUMNS);
    }

    // The store columns whose source column the list may not have (yet): a view without them is still synced, those two
    // are then just left as they are.
    private const OPTIONAL = ['counter_type', 'is_mother_account'];

    // The customer list: store code => its rows (a number can be listed more than once), each as
    // store column => value, null where the list has nothing.
    public static function customers(): array
    {
        $present = array_map('mb_strtolower', Schema::connection('items')->getColumnListing(self::VIEW));
        $sources = [];

        foreach (self::COLUMNS as $column => [$source]) {
            // An optional column the list does not have yet is skipped, not an error.
            if (! in_array($column, self::OPTIONAL, true) || in_array(mb_strtolower($source), $present, true)) {
                $sources[] = $source;
            }
        }

        $rows = DB::connection('items')->table(self::VIEW)
            ->select(['customer_number', ...$sources])
            ->cursor();

        $customers = [];

        foreach ($rows as $row) {
            $code = mb_strtoupper(trim((string) $row->customer_number));

            if ($code === '' || $code === '-' || mb_strlen($code) > 30) {
                continue;
            }

            $values = [];

            foreach (self::COLUMNS as $column => [$source, $length]) {
                $value = trim(preg_replace('/\s+/u', ' ', (string) ($row->{$source} ?? '')) ?? '');

                // A lone dash is how the list writes "none".
                $values[$column] = $value === '' || $value === '-' ? null : trim(mb_substr($value, 0, $length));
            }

            $values['counter_type'] = self::counterType($values['counter_type']);
            $values['is_mother_account'] = self::yesNo($values['is_mother_account']);

            // The list writes both "Consignment" and "CONSIGNMENT": one spelling, one filter choice.
            if ($values['sale_type'] !== null) {
                $values['sale_type'] = mb_convert_case($values['sale_type'], MB_CASE_TITLE);
            }

            $customers[$code][] = $values;
        }

        return $customers;
    }

    // What may be done with a field: overwrite it when the list differs, only fill it where the store has nothing, or leave it.
    public const MODES = ['update', 'fill', 'skip'];

    // Which stores: the ones we have and the new ones, only the ones we have (our list stays as it is), only the new ones.
    public const SCOPES = ['all', 'existing', 'new'];

    // Bring the stores in line with `$customers`. `$apply` false = only say what would happen.
    // `$modes` = store column => 'update' | 'fill' (a column not named, or 'skip', is never touched; null = every column is
    // updated). `$scope` = which stores (SCOPES). `$only` = store codes to limit the sync to (null = every store).
    // A new store always comes with its name (a store cannot be without one) and with every column that is not skipped.
    // Returns counts: ['added', 'updated', 'deleted' (left deleted), 'unlisted' (not in the list)], and what the preview lists.
    public static function run(array $customers, bool $apply, ?array $modes = null, string $scope = 'all', ?array $only = null): array
    {
        $modes = $modes === null
            ? array_fill_keys(self::fields(), 'update')
            : array_filter(array_intersect_key($modes, array_flip(self::fields())), fn ($mode) => in_array($mode, ['update', 'fill'], true));
        $fields = array_keys($modes);
        $only = $only === null ? null : array_flip($only);

        return DB::transaction(function () use ($customers, $apply, $modes, $fields, $scope, $only) {
            $stores = DB::table('stores')->lockForUpdate()->get()
                ->keyBy(fn (object $store) => mb_strtoupper(trim($store->code)));

            $now = now();
            $adds = $writes = [];
            $deleted = $listed = 0;
            // For the preview: how many stores each field changes on, and the first few changes and new stores in full.
            $byField = $changed = $newStores = [];

            foreach ($customers as $code => $rows) {
                $code = (string) $code; // a numeric array key comes back as an int

                if ($only !== null && ! isset($only[$code])) {
                    continue;
                }

                $store = $stores->get($code);

                if ($store && $store->deleted_at !== null) {
                    $deleted++;

                    continue;
                }

                $row = self::pick($rows, $store);

                if (! $store) {
                    // A store cannot be without a name.
                    if ($scope !== 'existing' && $row['name'] !== null) {
                        $values = array_intersect_key($row, array_flip([...$fields, 'name']));
                        $adds[] = ['code' => $code] + $values + ['created_at' => $now, 'updated_at' => $now];

                        if (count($newStores) < self::SAMPLE) {
                            $newStores[] = ['code' => $code, 'name' => $values['name'], 'values' => array_diff_key(array_filter($values, fn (?string $value) => $value !== null), ['name' => 1])];
                        }
                    }

                    continue;
                }

                $listed++;

                if ($scope === 'new') {
                    continue;
                }

                $changes = [];

                foreach ($modes as $column => $mode) {
                    $value = $row[$column];
                    $current = (string) $store->{$column};

                    // A blank in the list never erases. "Fill" also never replaces what the store has.
                    if ($value !== null && $value !== $current && ($mode === 'update' || trim($current) === '')) {
                        $changes[$column] = $value;
                    }
                }

                if ($changes !== []) {
                    $writes[] = array_merge((array) $store, $changes, ['updated_at' => $now]);

                    foreach (array_keys($changes) as $column) {
                        $byField[$column] = ($byField[$column] ?? 0) + 1;
                    }

                    if (count($changed) < self::SAMPLE) {
                        $changed[] = [
                            'code' => $store->code, 'name' => $store->name,
                            'edits' => array_map(fn (string $column) => ['field' => $column, 'from' => $store->{$column}, 'to' => $changes[$column]], array_keys($changes)),
                        ];
                    }
                }
            }

            if ($apply && $writes !== []) {
                foreach (array_chunk($writes, 200) as $chunk) {
                    DB::table('stores')->upsert($chunk, ['id'], [...$fields, 'updated_at']);
                }
            }

            if ($apply) {
                foreach (array_chunk($adds, 200) as $chunk) {
                    DB::table('stores')->insert($chunk);
                }
            }

            return [
                'added' => count($adds),
                'updated' => count($writes),
                'deleted' => $deleted,
                // Said only for a whole-list sync: with a few codes picked, "the others are not in the list" means nothing.
                'unlisted' => $only === null ? $stores->whereNull('deleted_at')->count() - $listed : 0,
                // The codes the person typed that the customer list does not have.
                'missing' => $only === null ? 0 : count(array_filter(array_keys($only), fn ($code) => ! isset($customers[$code]))),
                // What the preview shows beyond the counts (the fields in the order they are listed).
                'by_field' => array_filter(array_map(fn (string $field) => $byField[$field] ?? 0, array_combine($fields, $fields))),
                'changed' => $changed,
                'new' => $newStores,
            ];
        });
    }

    // Store codes typed one per line or separated by commas / spaces: upper case, no repeats, as the stores keep them.
    // A word too long to be a code is dropped. Empty when nothing usable was typed.
    public static function parseCodes(string $text): array
    {
        $codes = array_map(fn (string $code) => mb_strtoupper(trim($code)), preg_split('/[\s,;]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: []);

        return array_slice(array_values(array_unique(array_filter($codes, fn (string $code) => mb_strlen($code) <= 30))), 0, self::MAX_CODES);
    }

    // The most store codes one sync takes.
    public const MAX_CODES = 2000;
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

        if ($result['missing']) {
            $sentences[] = $stores($result['missing']) . ' you listed ' . ($result['missing'] === 1 ? 'is' : 'are') . ' not in the customer list.';
        }

        if ($result['deleted']) {
            $sentences[] = $stores($result['deleted']) . ' deleted here, left deleted.';
        }

        return implode(' ', $sentences);
    }

    // "Forecounter" / "Autocounter" however the list spells it ("FORE COUNTER", "auto-counter"); anything else is nothing.
    public static function counterType(?string $value): ?string
    {
        $text = mb_strtolower(preg_replace('/[^a-z]/i', '', (string) $value) ?? '');

        return match (true) {
            str_starts_with($text, 'fore') => 'Forecounter',
            str_starts_with($text, 'auto') => 'Autocounter',
            default => null,
        };
    }

    // "Yes" / "No" from 1 / 0, Y / N, true / false, yes / no; anything else is nothing (so the store keeps what it has).
    public static function yesNo(?string $value): ?string
    {
        return match (mb_strtolower(trim((string) $value))) {
            '1', 'y', 'yes', 'true', 't' => 'Yes',
            '0', 'n', 'no', 'false', 'f' => 'No',
            default => null,
        };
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
