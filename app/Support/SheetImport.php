<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

// Importing a price list from Excel (Master Data -> Rates, Salary matrix -> Import): a template (blank, or
// filled with what is there now), a check that says what would happen, then all or nothing.
//
// Both lists are: depot, truck type, where to, money, the day it starts. A row is the SAME record as a
// stored one when everything but the money matches (places compared by placeKey): its money is then
// changed. Anything else is a new record, so a new start date leaves the old one in place. Nothing is
// ever deleted. A subclass says what its columns are.
abstract class SheetImport extends ExcelImport
{
    public const NOTE = 'Trips already made keep their amounts.';

    private const MAX_AMOUNT = 99999999;

    // The data sheet's name and the table.
    protected const SHEET = '';

    protected const TABLE = '';

    // What "to change" counts, when it is not the record.
    protected const CHANGE_NOUN = ['', ''];

    protected const DEPOT_HEADING = 'Depot';

    // column => [heading, required, width]
    protected const PLACES = [];

    // column => [heading, lowest value, short name in the review ('' = none)]
    protected const AMOUNTS = [];

    // A place as the app compares it when it prices a trip.
    abstract protected static function placeKey(?string $value): string;

    // The lines of the Instructions sheet; line 1 is the title, "Good to know" a heading.
    abstract protected static function instructions(): array;

    protected static function sheetName(): string
    {
        return static::SHEET;
    }

    protected static function changeNoun(): array
    {
        return static::CHANGE_NOUN;
    }

    // The place of a row as the review names it.
    abstract protected static function placeLabel(array $text): string;

    // What store() adds to every new record, besides the file's columns.
    protected static function newValues(): array
    {
        return [];
    }

    // Called inside store()'s transaction before the amounts change: [id => [column => money]].
    protected static function beforeUpdates(array $updates): void
    {
    }

    // Which stored records the downloaded file holds: null = all of them.
    protected static function downloadIds(): ?array
    {
        return null;
    }

    // Why a NEW record may not be added, or null.
    protected static function refuseNew(array $text): ?string
    {
        return null;
    }

    // key => heading, in the order of the template.
    private static function columns(): array
    {
        return ['depot' => static::DEPOT_HEADING, 'truck_type' => 'Truck type']
            + array_map(fn (array $place) => $place[0], static::PLACES)
            + array_map(fn (array $amount) => $amount[0], static::AMOUNTS)
            + ['effective_date' => 'Starts on'];
    }

    /* -------- Template -------- */

    // `$current`: fill the data sheet with the records as they are now.
    public static function template(bool $current = false): Spreadsheet
    {
        $depots = DB::table('depots')->whereNull('deleted_at')->orderBy('name')->pluck('name', 'id')->all();
        $types = DB::table('truck_types')->whereNull('deleted_at')->orderBy('name')->pluck('name', 'id')->all();

        $book = self::book(static::instructions());
        $sheet = $book->createSheet();
        $sheet->setTitle(static::SHEET);
        $letters = [];
        $position = 1;

        foreach (self::columns() as $key => $heading) {
            $letter = Coordinate::stringFromColumnIndex($position++);
            $letters[$key] = $letter;
            $optional = isset(static::PLACES[$key]) && ! static::PLACES[$key][1];
            $sheet->setCellValue($letter . '1', $heading . ($optional ? '' : ' *'));
            $sheet->getColumnDimension($letter)->setWidth(match (true) {
                $key === 'depot' => 22,
                isset(static::PLACES[$key]) => static::PLACES[$key][2],
                isset(static::AMOUNTS[$key]) => 20,
                default => 16,
            });
        }

        $date = $letters['effective_date'];

        // On the whole column, so the cells typed later look right too; the header is styled after.
        foreach (array_keys(static::AMOUNTS) as $key) {
            $sheet->getStyle($letters[$key] . ':' . $letters[$key])->getNumberFormat()->setFormatCode('#,##0.00');
        }

        $sheet->getStyle($date . ':' . $date)->getNumberFormat()->setFormatCode('mm/dd/yyyy');
        self::header($sheet, 'A1:' . $date . '1');
        $sheet->freezePane('A2');

        $last = self::MAX_ROWS + 1;

        if ($current) {
            $row = 2;

            foreach (self::currentRows($depots, $types) as $line) {
                foreach ($line as $index => $value) {
                    self::put($sheet, Coordinate::stringFromColumnIndex($index + 1) . $row, $value);
                }

                $row++;
            }

            $last = max($last, $row);
        }

        $sources = self::lists($book, ['A' => ['Depots', $depots], 'B' => ['Truck types', $types]]);
        $range = fn (string $key) => $letters[$key] . '2:' . $letters[$key] . $last;

        self::validation($sheet, $range('depot'), DataValidation::TYPE_LIST, $sources['A'], null, 'Pick a depot from the list (add new ones under Master Data first).');
        self::validation($sheet, $range('truck_type'), DataValidation::TYPE_LIST, $sources['B'], null, 'Pick a truck type from the list (add new ones under Master Data first).');

        foreach (static::AMOUNTS as $key => [$heading, $lowest]) {
            self::validation($sheet, $range($key), DataValidation::TYPE_DECIMAL, (string) $lowest, (string) self::MAX_AMOUNT, $heading . ' must be ' . $lowest . ' or more.');
        }

        self::validation($sheet, $range('effective_date'), DataValidation::TYPE_DATE, (string) ExcelDate::PHPToExcel('2000-01-01'), (string) ExcelDate::PHPToExcel('2100-12-31'), 'Type a date like 01/31/2026 (month, day, year).');

        $book->setActiveSheetIndex(0);

        return $book;
    }

    // The live records as rows of the template. Two that are one record (only the spelling differs) come
    // out once, the one trips are priced from (the newest), or the file could not be sent back.
    private static function currentRows(array $depots, array $types): array
    {
        $query = DB::table(static::TABLE)->whereNull('deleted_at')->orderBy('depot_id')->orderBy('truck_type_id');
        $only = static::downloadIds();

        if ($only !== null) {
            $query->whereIntegerInRaw('id', $only);
        }

        foreach (array_keys(static::PLACES) as $column) {
            $query->orderBy($column);
        }

        $lines = [];

        foreach ($query->orderBy('effective_date')->orderBy('id')->get() as $record) {
            if (! isset($depots[$record->depot_id], $types[$record->truck_type_id])) {
                continue;
            }

            $date = substr((string) $record->effective_date, 0, 10);
            $line = [$depots[$record->depot_id], $types[$record->truck_type_id]];

            foreach (array_keys(static::PLACES) as $column) {
                $line[] = $record->{$column};
            }

            foreach (array_keys(static::AMOUNTS) as $column) {
                $line[] = (float) $record->{$column};
            }

            $line[] = (float) ExcelDate::PHPToExcel($date);
            $lines[self::storedKey($record)] = $line;
        }

        return array_values($lines);
    }

    /* -------- Reading -------- */

    // What the file would do: ['new' => rows to add, 'updates' => [id => [column => money]], 'unchanged' => n,
    // 'details' => [[record, change]], 'errors' => [...]]. With any error nothing may be stored.
    // `$lock`: inside store()'s transaction, so two imports cannot both add the same record.
    public static function judge(array $grid, bool $lock = false): array
    {
        $headings = self::columns();
        $columns = self::locate(array_shift($grid) ?? [], $headings);
        $missing = array_diff_key($headings, $columns);

        if ($missing !== []) {
            return self::failed('Column ' . implode(', ', $missing) . ' is missing on the ' . static::SHEET . ' sheet. Download the template again and keep its headings in row 1.');
        }

        $depots = self::ids('depots');
        $types = self::ids('truck_types');

        // Ordered by id: of two records that are one, the newest wins, as it does when a trip is priced.
        $stored = [];

        foreach (DB::table(static::TABLE)->whereNull('deleted_at')->orderBy('id')->when($lock, fn ($query) => $query->lockForUpdate())->get() as $record) {
            $stored[self::storedKey($record)] = $record;
        }

        $new = [];
        $updates = [];
        $unchanged = 0;
        $details = [];
        $errors = [];
        $seen = []; // record key => [sheet row, money]

        foreach ($grid as $index => $cells) {
            $number = $index + 2;
            $raw = [];

            foreach (array_keys($headings) as $key) {
                $raw[$key] = $cells[$columns[$key]] ?? null;
            }

            $text = array_map(fn ($value) => self::text($value), $raw);

            if (implode('', $text) === '') {
                continue;
            }

            if (array_filter($text, fn (string $value) => str_starts_with($value, '=')) !== []) {
                $errors[] = 'Row ' . $number . ': a cell holds a formula; type the value instead.';

                continue;
            }

            $problems = [];
            $depot = $depots[mb_strtolower($text['depot'])] ?? null;
            $type = $types[mb_strtolower($text['truck_type'])] ?? null;

            if ($depot === null) {
                $problems[] = $text['depot'] === '' ? static::DEPOT_HEADING . ' is required.' : '"' . $text['depot'] . '" is not a depot.';
            }

            if ($type === null) {
                $problems[] = $text['truck_type'] === '' ? 'Truck type is required.' : '"' . $text['truck_type'] . '" is not a truck type.';
            }

            foreach (static::PLACES as $place => [$heading, $required]) {
                if ($required && static::placeKey($text[$place]) === '') {
                    $problems[] = $heading . ' is required.';
                } elseif (mb_strlen($text[$place]) > 100) {
                    $problems[] = $heading . ' may have 100 characters.';
                }
            }

            $money = [];

            foreach (static::AMOUNTS as $column => [$heading, $lowest]) {
                $typed = str_replace([',', '₱', ' '], '', $text[$column]);
                $value = preg_match('/^\d+(\.\d+)?$/', $typed) ? round((float) $typed, 2) : null;

                if ($value === null || $value < $lowest || $value > self::MAX_AMOUNT) {
                    $problems[] = $heading . ' must be a number, ' . $lowest . ' or more.';
                }

                $money[$column] = $value;
            }

            $date = self::date($raw['effective_date']);

            if ($date === null) {
                $problems[] = 'Starts on must be a date, month first like 01/31/2026.';
            }

            if ($problems) {
                $errors[] = 'Row ' . $number . ': ' . implode(' ', $problems);

                continue;
            }

            $key = self::key($depot[0], $type[0], $text, $date);

            if (isset($seen[$key])) {
                // The same line twice is harmless; two prices for one record is not.
                if ($seen[$key][1] !== $money) {
                    $errors[] = 'Row ' . $number . ': row ' . $seen[$key][0] . ' is the same ' . static::NOUN[0] . ' with ' . (count($money) > 1 ? 'other amounts.' : 'another price.');
                }

                continue;
            }

            $seen[$key] = [$number, $money];
            $label = implode(' · ', array_filter([$depot[1], $type[1], static::placeLabel($text), 'from ' . $date], 'strlen'));
            $record = $stored[$key] ?? null;

            if ($record) {
                $changes = [];

                foreach ($money as $column => $value) {
                    if (number_format((float) $record->{$column}, 2, '.', '') !== number_format($value, 2, '.', '')) {
                        $changes[] = trim(static::AMOUNTS[$column][2] . ' ' . number_format((float) $record->{$column}, 2) . ' → ' . number_format($value, 2));
                    }
                }

                if ($changes === []) {
                    $unchanged++;

                    continue;
                }

                $updates[(int) $record->id] = $money;
                $details[] = [$label, implode(', ', $changes)];

                continue;
            }

            // Only asked of a new record: one already stored may go back as it is.
            if ($refusal = static::refuseNew($text)) {
                $errors[] = 'Row ' . $number . ': ' . $refusal;

                continue;
            }

            $places = [];

            foreach (array_keys(static::PLACES) as $place) {
                $places[$place] = $text[$place] === '' ? null : $text[$place];
            }

            $new[] = ['depot_id' => $depot[0], 'truck_type_id' => $type[0]] + $places + $money + ['effective_date' => $date];

            $parts = [];

            foreach ($money as $column => $value) {
                $parts[] = trim(static::AMOUNTS[$column][2] . ' ' . number_format($value, 2));
            }

            $details[] = [$label, 'new, ' . implode(', ', $parts)];
        }

        return self::result($new, $updates, $unchanged, $details, $errors);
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

            $now = now();
            $added = static::newValues() + ['created_at' => $now, 'updated_at' => $now];

            foreach (array_chunk($result['new'], 500) as $chunk) {
                DB::table(static::TABLE)->insert(array_map(fn (array $record) => $record + $added, $chunk));
            }

            static::beforeUpdates($result['updates']);

            // One UPDATE per distinct set of amounts (they repeat a lot), not one per record.
            $same = [];

            foreach ($result['updates'] as $id => $money) {
                $group = implode('|', $money);
                $same[$group]['money'] = $money;
                $same[$group]['ids'][] = $id;
            }

            foreach ($same as $group) {
                DB::table(static::TABLE)->whereIn('id', $group['ids'])->update($group['money'] + ['updated_at' => $now]);
            }

            return $result;
        });
    }

    /* -------- Keys -------- */

    private static function key(int|string $depot, int|string $type, array $places, string $date): string
    {
        $parts = [(int) $depot, (int) $type];

        foreach (array_keys(static::PLACES) as $place) {
            $parts[] = static::placeKey($places[$place] ?? null);
        }

        $parts[] = $date;

        return implode('|', $parts);
    }

    private static function storedKey(object $record): string
    {
        return self::key($record->depot_id, $record->truck_type_id, (array) $record, substr((string) $record->effective_date, 0, 10));
    }

    // lower case name => [id, name as it is stored].
    private static function ids(string $table): array
    {
        $ids = [];

        foreach (DB::table($table)->whereNull('deleted_at')->get(['id', 'name']) as $row) {
            $ids[mb_strtolower(trim($row->name))] = [(int) $row->id, $row->name];
        }

        return $ids;
    }
}
