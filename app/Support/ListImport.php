<?php

namespace App\Support;

use App\Models\Masterlist;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

// Importing a Master Data list of records from Excel (Truckers, Internal truckers, Trucks, Drivers and
// crew -> Import). The columns, their rules and their dropdowns are the list's own, from
// config/masterlists.php: the file is another way into the Add / Edit form.
//
// A row is matched by the list's unique field (code, plate number): a record already there is changed,
// any other row is a new one. An EMPTY cell keeps what the record has, only what differs is checked (so
// a downloaded file always goes back), and nothing is ever deleted or brought back. Which of the two
// trucker pages a company is on is the page it is imported from: a file never moves one.
abstract class ListImport extends ExcelImport
{
    public const NOTE = 'An empty cell keeps what is there.';

    // The list, a key of config('masterlists.types').
    protected const TYPE = '';

    // Lookups that also have a code, which tells two records of one name apart.
    private const CODED = ['truckers', 'drivers'];

    public static function tips(): array
    {
        $key = static::fields()[self::keyColumn()]['label'];

        return [
            'One row is one ' . static::NOUN[0] . '. A ' . $key . ' that is already there changes it; any other adds a new one.',
            'An empty cell keeps what is there. Nothing is deleted.',
        ];
    }

    protected static function sheetName(): string
    {
        return static::definition()['title'];
    }

    private static function definition(): array
    {
        return Masterlist::definition(static::TYPE);
    }

    // The fields the file carries: all but the one that splits two pages over one table.
    private static function fields(): array
    {
        $fields = static::definition()['fields'];
        unset($fields[static::definition()['split'][0] ?? '']);

        return $fields;
    }

    private static function keyColumn(): string
    {
        return array_key_first(array_filter(static::fields(), fn (array $field) => $field['unique'] ?? false));
    }

    private static function required(array $field): bool
    {
        return str_contains($field['rules'], 'required');
    }

    private static function upper(string $column): bool
    {
        return in_array($column, ['plate_number', 'code', ...(static::definition()['upper'] ?? [])], true);
    }

    // The records each dropdown field points at:
    // column => ['labels' => [id => label], 'named' => [lower label => ids], 'coded' => [lower code => id], 'trucker' => [id => id]].
    private static function lookups(): array
    {
        $lookups = [];

        foreach (static::fields() as $column => $field) {
            if (! isset($field['from'])) {
                continue;
            }

            [$table, $label] = $field['from'];
            $columns = ['id', $label];
            $coded = in_array($table, self::CODED, true);

            if ($coded) {
                $columns[] = 'code';
            }

            if ($table === 'drivers') {
                $columns[] = 'trucker_id';
            }

            $lookup = ['labels' => [], 'named' => [], 'coded' => [], 'trucker' => []];

            foreach (DB::table($table)->whereNull('deleted_at')->where($field['where'] ?? [])->orderBy($label)->get($columns) as $row) {
                $lookup['labels'][(int) $row->id] = (string) $row->{$label};
                $lookup['named'][mb_strtolower(self::text((string) $row->{$label}))][] = (int) $row->id;

                if ($coded) {
                    $lookup['coded'][mb_strtolower(trim((string) $row->code))] = (int) $row->id;
                }

                if ($table === 'drivers') {
                    $lookup['trucker'][(int) $row->id] = (int) $row->trucker_id;
                }
            }

            $lookups[$column] = $lookup;
        }

        return $lookups;
    }

    /* -------- Template -------- */

    // `$current`: fill the data sheet with the list as it is now.
    public static function template(bool $current = false): Spreadsheet
    {
        $fields = static::fields();
        $lookups = self::lookups();

        $book = self::book(static::instructions());
        $sheet = $book->createSheet();
        $sheet->setTitle(static::sheetName());
        $letters = [];
        $position = 1;

        foreach ($fields as $column => $field) {
            $letter = Coordinate::stringFromColumnIndex($position++);
            $letters[$column] = $letter;
            $sheet->setCellValue($letter . '1', $field['label'] . (self::required($field) ? ' *' : ''));
            $sheet->getColumnDimension($letter)->setWidth($column === 'address' ? 40 : 26);

            // Text stays text: a mobile number typed as 0917... keeps its zero.
            if ($field['type'] !== 'number') {
                $sheet->getStyle($letter . ':' . $letter)->getNumberFormat()->setFormatCode('@');
            }
        }

        self::header($sheet, 'A1:' . end($letters) . '1');
        $sheet->freezePane('A2');

        $last = self::MAX_ROWS + 1;

        if ($current) {
            $row = 2;

            foreach (Masterlist::getAll(static::TYPE) as $record) {
                foreach ($fields as $column => $field) {
                    $value = $record->{$column};

                    if (isset($field['from'])) {
                        $value = $lookups[$column]['labels'][(int) $value] ?? null;
                    }

                    self::put($sheet, $letters[$column] . $row, $value === null ? null : ($field['type'] === 'number' ? (float) $value : (string) $value));
                }

                $row++;
            }

            $last = max($last, $row);
        }

        $dropdowns = [];
        $names = [];

        foreach ($fields as $column => $field) {
            if (isset($field['from']) || isset($field['options'])) {
                $letter = Coordinate::stringFromColumnIndex(count($dropdowns) + 1);
                $dropdowns[$letter] = [$field['label'], isset($field['from']) ? array_unique($lookups[$column]['labels']) : $field['options']];
                $names[$column] = $letter;
            }
        }

        $sources = self::lists($book, $dropdowns);

        foreach ($fields as $column => $field) {
            $range = $letters[$column] . '2:' . $letters[$column] . $last;

            if (isset($names[$column])) {
                // A code may be typed instead of a name, so those lists only advise.
                $coded = in_array($field['from'][0] ?? '', self::CODED, true);
                $message = 'Pick from the list' . ($coded ? ', or type the code.' : '.');
                self::validation($sheet, $range, DataValidation::TYPE_LIST, $sources[$names[$column]], null, $message, ! $coded);
            } elseif ($field['type'] === 'number') {
                self::validation($sheet, $range, DataValidation::TYPE_WHOLE, '0', '100000000', $field['label'] . ' must be a whole number.');
            }
        }

        $book->setActiveSheetIndex(0);

        return $book;
    }

    private static function instructions(): array
    {
        $key = static::fields()[self::keyColumn()]['label'];

        return [
            'How to import ' . static::NOUN[1],
            '1. Open the "' . static::sheetName() . '" sheet. One row is one ' . static::NOUN[0] . '. Columns marked * are needed for a new one.',
            '2. Columns with a dropdown take a record that is already in the app. Add truckers first, then drivers and crew, then trucks.',
            '3. Save as .xlsx. In the app press Import, choose the file, Check file, Confirm import.',
            '',
            'Good to know',
            'A row with a ' . $key . ' that is already there changes that ' . static::NOUN[0] . '. An empty cell keeps what it has.',
            'An import never deletes anything. A deleted ' . $key . ' cannot be imported again.',
            'If any row has a problem nothing is imported, and you are told which rows to fix. Type plain values, not formulas.',
        ];
    }

    /* -------- Reading -------- */

    // What the file would do: ['new' => records to add, 'updates' => [id => [column => value]], 'unchanged' => n,
    // 'details' => [[record, change]], 'errors' => [...]]. With any error nothing may be stored.
    // `$lock`: inside store()'s transaction, so two imports cannot both add the same record.
    public static function judge(array $grid, bool $lock = false): array
    {
        $definition = static::definition();
        $fields = static::fields();
        $key = self::keyColumn();
        $columns = self::locate(array_shift($grid) ?? [], array_map(fn (array $field) => $field['label'], $fields));

        if (! isset($columns[$key])) {
            return self::failed('Column ' . $fields[$key]['label'] . ' is missing on the ' . static::sheetName() . ' sheet. Download the template again and keep its headings in row 1.');
        }

        // Deleted records too: they still hold their code or plate.
        $stored = [];

        foreach (DB::table($definition['table'])->when($lock, fn ($query) => $query->lockForUpdate())->get() as $record) {
            $stored[mb_strtoupper(self::text((string) $record->{$key}))] = $record;
        }

        $lookups = self::lookups();
        $new = [];
        $updates = [];
        $unchanged = 0;
        $details = [];
        $errors = [];
        $seen = []; // upper case key => [sheet row, its cells]

        foreach ($grid as $index => $cells) {
            $number = $index + 2;
            $text = [];

            foreach (array_keys($fields) as $column) {
                $text[$column] = isset($columns[$column]) ? self::text($cells[$columns[$column]] ?? null) : '';
            }

            if (implode('', $text) === '') {
                continue;
            }

            if (array_filter($text, fn (string $value) => str_starts_with($value, '=')) !== []) {
                $errors[] = 'Row ' . $number . ': a cell holds a formula; type the value instead.';

                continue;
            }

            $id = mb_strtoupper($text[$key]);

            if ($id === '') {
                $errors[] = 'Row ' . $number . ': ' . $fields[$key]['label'] . ' is required.';

                continue;
            }

            if (isset($seen[$id])) {
                if ($seen[$id][1] !== $text) {
                    $errors[] = 'Row ' . $number . ': row ' . $seen[$id][0] . ' is the same ' . static::NOUN[0] . ', filled in differently.';
                }

                continue;
            }

            $seen[$id] = [$number, $text];
            $record = $stored[$id] ?? null;

            if ($record && $record->deleted_at !== null) {
                $errors[] = 'Row ' . $number . ': ' . $id . ' was deleted, so it cannot be imported again.';

                continue;
            }

            if ($record && ! self::listed($record)) {
                $errors[] = 'Row ' . $number . ': ' . $id . ' is on the other truckers page. Change it there.';

                continue;
            }

            [$values, $changes, $problems] = self::judgeRow($text, $record, $lookups);

            if ($problems) {
                $errors[] = 'Row ' . $number . ': ' . implode(' ', $problems);

                continue;
            }

            $name = $text['company_name'] ?? $text['name'] ?? '';
            $label = implode(' · ', array_filter([$id, $name ?: (string) ($record->company_name ?? $record->name ?? '')], 'strlen'));

            if (! $record) {
                $new[] = $values;
                $details[] = [$label, 'new'];
            } elseif ($values === []) {
                $unchanged++;
            } else {
                $updates[(int) $record->id] = $values;
                $details[] = [$label, implode(', ', $changes)];
            }
        }

        return self::result($new, $updates, $unchanged, $details, $errors);
    }

    // Is the record on this list's page (two pages can share a table)?
    private static function listed(object $record): bool
    {
        $split = static::definition()['split'] ?? null;

        if (! $split) {
            return true;
        }

        [$column, $value, $only] = $split;

        return ($record->{$column} === $value) === $only;
    }

    // One row against its record (null = a new one): [values to store, the changes in words, problems].
    // For a new record the values are every column; else only the ones that differ.
    private static function judgeRow(array $text, ?object $record, array $lookups): array
    {
        $values = [];
        $changes = [];
        $problems = [];
        $typed = []; // plain fields still to be checked by their rules
        $rules = [];
        $names = [];

        foreach (static::fields() as $column => $field) {
            $value = $text[$column];
            $label = $field['label'];

            if (self::upper($column)) {
                $value = mb_strtoupper($value);
            }

            if ($value === '') {
                if (! $record) {
                    $values[$column] = null;

                    if (self::required($field)) {
                        $problems[] = $label . ' is required.';
                    }
                }

                continue;
            }

            $old = $record ? $record->{$column} : null;

            if (isset($field['from'])) {
                $trucker = (int) ($values['trucker_id'] ?? $record->trucker_id ?? 0);
                [$id, $problem] = self::resolve($lookups[$column], $value, (int) $old, $trucker);

                if ($problem) {
                    $problems[] = $label . ': ' . $problem;
                } elseif (! $record || $id !== (int) $old) {
                    $values[$column] = $id;
                    $changes[] = $label . ': ' . ($lookups[$column]['labels'][(int) $old] ?? '—') . ' → ' . $lookups[$column]['labels'][$id];
                }

                continue;
            }

            if (isset($field['options'])) {
                $option = array_values(array_filter($field['options'], fn (string $option) => mb_strtolower($option) === mb_strtolower($value)))[0] ?? null;

                if ($option === null) {
                    $problems[] = $label . ' must be ' . implode(' or ', $field['options']) . '.';

                    continue;
                }

                $value = $option;
            }

            // What the record already has is not checked again, whatever today's rules say of it.
            $same = self::text($old === null ? null : (string) $old);

            if ($record && $value === (self::upper($column) ? mb_strtoupper($same) : $same)) {
                continue;
            }

            $values[$column] = $typed[$column] = $value;
            $rules[$column] = explode('|', $field['rules']);
            $names[$column] = $label;
            $changes[] = $label . ': ' . ($same === '' ? '—' : $same) . ' → ' . $value;
        }

        if ($typed !== []) {
            $problems = array_merge($problems, Validator::make($typed, $rules, [], $names)->errors()->all());
        }

        // A new record takes what its page gives by default (which trucker page it is on).
        if (! $record) {
            foreach (array_diff_key(static::definition()['fields'], static::fields()) as $column => $field) {
                $values[$column] = $field['default'] ?? null;
            }
        }

        return [$values, $changes, $problems];
    }

    // The id a cell means: [id, null] or [null, why not]. `$current` is kept while the cell still names it.
    private static function resolve(array $lookup, string $typed, int $current, int $truckerId): array
    {
        $wanted = mb_strtolower($typed);
        $ids = $lookup['named'][$wanted] ?? [];

        if (in_array($current, $ids, true)) {
            return [$current, null];
        }

        if (isset($lookup['coded'][$wanted])) {
            return [$lookup['coded'][$wanted], null];
        }

        // Two drivers of one name: the one of the truck's company.
        if (count($ids) > 1 && $lookup['trucker'] !== []) {
            $own = array_values(array_filter($ids, fn (int $id) => $lookup['trucker'][$id] === $truckerId));
            $ids = count($own) === 1 ? $own : $ids;
        }

        if (count($ids) === 1) {
            return [$ids[0], null];
        }

        return [null, $ids === [] ? '"' . $typed . '" is not on the list.' : 'more than one is "' . $typed . '"; type the code instead.'];
    }

    /* -------- Storing -------- */

    // Judge the file again inside one transaction and save it. Returns the judgement; with errors
    // nothing was saved.
    public static function store(array $grid): array
    {
        return DB::transaction(function () use ($grid) {
            $result = static::judge($grid, true);

            if ($result['errors']) {
                return $result;
            }

            $table = static::definition()['table'];
            $now = now();

            foreach (array_chunk($result['new'], 500) as $chunk) {
                DB::table($table)->insert(array_map(fn (array $record) => $record + ['created_at' => $now, 'updated_at' => $now], $chunk));
            }

            // One statement for all the changed records: each whole row, with its changes on top.
            if ($result['updates']) {
                $rows = DB::table($table)->whereIn('id', array_keys($result['updates']))->get()
                    ->map(fn (object $row) => array_merge((array) $row, $result['updates'][$row->id], ['updated_at' => $now]))
                    ->all();

                foreach (array_chunk($rows, 500) as $chunk) {
                    DB::table($table)->upsert($chunk, ['id'], [...array_keys(static::fields()), 'updated_at']);
                }
            }

            return $result;
        });
    }
}
