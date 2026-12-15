<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

// What every "Import from Excel" shares (the Import button of a Master Data list): a workbook of three
// sheets (Instructions, the data, Lists for the dropdowns), reading an uploaded one safely, and the
// sentence that says what it would do. SheetImport (price lists) and ListImport (master records) say
// what a row is; both judge every row first and save all or nothing.
abstract class ExcelImport
{
    public const MAX_ROWS = 5000;

    // Problems and changes listed back to the person; the rest is counted.
    public const MAX_REPORTED = 25;

    public const MAX_LISTED = 100;

    protected const SHEET_LISTS = 'Lists';

    // [singular, plural] of a record.
    public const NOUN = ['', ''];

    // The line under the review of the import window.
    public const NOTE = '';

    // The first two tips of the import window.
    abstract public static function tips(): array;

    abstract public static function template(bool $current = false): Spreadsheet;

    abstract public static function judge(array $grid): array;

    abstract public static function store(array $grid): array;

    // The data sheet's name.
    abstract protected static function sheetName(): string;

    // What the "to change" sentence counts.
    protected static function changeNoun(): array
    {
        return static::NOUN;
    }

    /* -------- Writing -------- */

    // A new workbook with the Instructions sheet written: line 1 is the title, "Good to know" a heading.
    protected static function book(array $lines): Spreadsheet
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Instructions');

        foreach ($lines as $index => $line) {
            self::put($sheet, 'A' . ($index + 1), $line);

            if ($line === 'Good to know') {
                $sheet->getStyle('A' . ($index + 1))->getFont()->setBold(true);
            }
        }

        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getColumnDimension('A')->setWidth(120);
        $sheet->getStyle('A2:A' . count($lines))->getAlignment()->setWrapText(true);

        return $book;
    }

    protected static function header(Worksheet $sheet, string $range): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '374151']],
        ]);
    }

    // Text is written as TEXT, so a value starting with "=" is never run as a formula.
    protected static function put(Worksheet $sheet, string $coordinate, mixed $value): void
    {
        if ($value === null) {
            return;
        }

        if (is_int($value) || is_float($value)) {
            $sheet->setCellValue($coordinate, $value);

            return;
        }

        $sheet->setCellValueExplicit($coordinate, (string) $value, DataType::TYPE_STRING);
    }

    // `$second` is the upper limit of a number or date; a list refuses anything else unless `$strict` is false.
    protected static function validation(Worksheet $sheet, string $range, string $type, string $first, ?string $second, string $message, bool $strict = true): void
    {
        $rule = (new DataValidation())
            ->setType($type)
            ->setErrorStyle($strict ? DataValidation::STYLE_STOP : DataValidation::STYLE_INFORMATION)
            ->setAllowBlank(true)
            ->setShowErrorMessage(true)
            ->setErrorTitle('Check this cell')
            ->setError($message)
            ->setFormula1($first);

        if ($type === DataValidation::TYPE_LIST) {
            $rule->setShowDropDown(true);
        } else {
            $rule->setOperator(DataValidation::OPERATOR_BETWEEN)->setFormula2($second);
        }

        $sheet->setDataValidation($range, $rule);
    }

    // The Lists sheet: column letter => [heading, values]. Returns letter => the formula of a dropdown over it.
    protected static function lists(Spreadsheet $book, array $columns): array
    {
        $lists = $book->createSheet();
        $lists->setTitle(self::SHEET_LISTS);
        $sources = [];

        foreach ($columns as $letter => [$heading, $values]) {
            $lists->setCellValue($letter . '1', $heading);
            $lists->getColumnDimension($letter)->setWidth(28);

            foreach (array_values($values) as $index => $value) {
                self::put($lists, $letter . ($index + 2), (string) $value);
            }

            $sources[$letter] = "'" . self::SHEET_LISTS . "'!\$" . $letter . "\$2:\$" . $letter . "\$" . (max(1, count($values)) + 1);
        }

        if ($columns !== []) {
            self::header($lists, 'A1:' . array_key_last($columns) . '1');
        }

        return $sources;
    }

    /* -------- Reading -------- */

    // The uploaded file's cells (row 1 = the headings), or why it cannot be read: [grid, error].
    public static function read(string $path): array
    {
        try {
            $reader = new XlsxReader();
            $reader->setReadDataOnly(true);
            $reader->setReadEmptyCells(false);

            if (! $reader->canRead($path)) {
                return [[], 'This is not an Excel (.xlsx) file. Download the template and fill it in.'];
            }

            // Formulas are never calculated: a cell holding one is refused.
            $sheet = $reader->load($path)->getSheetByName(static::sheetName());

            if (! $sheet) {
                return [[], 'The file has no "' . static::sheetName() . '" sheet. Download the template again and keep its sheets.'];
            }

            $lastRow = $sheet->getHighestDataRow();
            $lastColumn = $sheet->getHighestDataColumn();

            if ($lastRow - 1 > self::MAX_ROWS) {
                return [[], 'The file has more than ' . number_format(self::MAX_ROWS) . ' rows. Split it into smaller files.'];
            }

            if (strlen($lastColumn) > 1) {
                return [[], 'The file has too many columns. Download the template and use it as it is.'];
            }

            return [$sheet->rangeToArray('A1:' . $lastColumn . $lastRow, null, false, false, false), null];
        } catch (Throwable $exception) {
            Log::warning('Import: the file could not be read.', ['sheet' => static::sheetName(), 'error' => $exception->getMessage()]);

            return [[], 'The file could not be read. Save it as an Excel workbook (.xlsx), or download the template again.'];
        }
    }

    // Which sheet column holds which field, from the headings (key => heading): their order does not matter.
    protected static function locate(array $cells, array $headings): array
    {
        $plain = fn (string $heading) => preg_replace('/[^a-z]/', '', strtolower($heading));
        $byHeading = array_flip(array_map($plain, $headings));
        $columns = [];

        foreach ($cells as $position => $cell) {
            $key = $byHeading[$plain(self::text($cell))] ?? null;

            if ($key !== null) {
                $columns[$key] ??= $position;
            }
        }

        return $columns;
    }

    // A cell as trimmed text, single spaced; spreadsheets love non-breaking ones.
    protected static function text(mixed $value): string
    {
        if (is_float($value) && floor($value) === $value && abs($value) < 1e15) {
            return (string) (int) $value;
        }

        $text = is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';

        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text) ?? $text);
    }

    // A date cell is a number when Excel recognised it, else "2026-01-31" or "1/31/2026".
    protected static function date(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            return $value > 30000 && $value < 100000 ? ExcelDate::excelToDateTimeObject($value)->format('Y-m-d') : null;
        }

        $text = self::text($value);

        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $text, $part)) {
            [, $year, $month, $day] = $part;
        } elseif (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $text, $part)) {
            [, $month, $day, $year] = $part;
        } else {
            return null;
        }

        return checkdate((int) $month, (int) $day, (int) $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
    }

    /* -------- Answering -------- */

    // What judge() returns, with the long lists cut: nothing to save when a row has a problem.
    protected static function result(array $new, array $updates, int $unchanged, array $details, array $errors): array
    {
        if (count($errors) > self::MAX_REPORTED) {
            $more = count($errors) - self::MAX_REPORTED;
            $errors = array_slice($errors, 0, self::MAX_REPORTED);
            $errors[] = 'and ' . $more . ' more row' . ($more === 1 ? '' : 's') . ' with problems.';
        }

        if ($errors) {
            return self::failed(...$errors);
        }

        if ($new === [] && $updates === [] && $unchanged === 0) {
            return self::failed('The file has no ' . static::NOUN[1] . '. Fill in the ' . static::sheetName() . ' sheet from row 2.');
        }

        if (count($details) > self::MAX_LISTED) {
            $more = count($details) - self::MAX_LISTED;
            $details = array_slice($details, 0, self::MAX_LISTED);
            $details[] = ['and ' . $more . ' more', ''];
        }

        return compact('new', 'updates', 'unchanged', 'details', 'errors');
    }

    protected static function failed(string ...$messages): array
    {
        return ['new' => [], 'updates' => [], 'unchanged' => 0, 'details' => [], 'errors' => array_values($messages)];
    }

    // The sentence the person reads: `$done` false = what a check found, true = what was saved.
    public static function summary(array $result, bool $done): string
    {
        $count = fn (int $number, array $noun) => number_format($number) . ' ' . $noun[$number === 1 ? 0 : 1];
        $adds = count($result['new']);
        $changes = count($result['updates']);
        $sentences = [];

        if ($adds + $changes === 0) {
            $sentences[] = 'Nothing to import.';
        }

        if ($adds > 0) {
            $sentences[] = $count($adds, static::NOUN) . ($done ? ' added.' : ' to add.');
        }

        if ($changes > 0) {
            $sentences[] = $done ? $count($changes, static::NOUN) . ' changed.' : $count($changes, static::changeNoun()) . ' to change.';
        }

        if ($result['unchanged'] > 0) {
            $sentences[] = $count($result['unchanged'], static::NOUN) . ' unchanged.';
        }

        return implode(' ', $sentences);
    }
}
