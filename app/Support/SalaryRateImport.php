<?php

namespace App\Support;

// Master Data -> Salary matrix -> Import (App\Support\SheetImport): one row per depot, truck type,
// destination and start date. The company's matrix spreadsheet, laid out in blocks, is a different thing:
// that one is loaded by `truckrbill:import-salary` (SalaryMatrix).
class SalaryRateImport extends SheetImport
{
    protected const SHEET = 'Salary matrix';

    protected const TABLE = 'salary_rates';

    public const NOUN = ['salary rate', 'salary rates'];

    protected const CHANGE_NOUN = ['salary rate', 'salary rates'];

    protected const DEPOT_HEADING = 'From (depot)';

    protected const PLACES = ['destination' => ['To', true, 34]];

    // 0 is a row that says free.
    protected const AMOUNTS = [
        'driver_pay' => ['Driver pay per trip', 0, 'Driver'],
        'crew_pay' => ['Crew pay per trip', 0, 'Crew'],
    ];

    public static function tips(): array
    {
        return [
            'One row is one destination: a store name, city, province or area. Pick the depot and truck type from the dropdowns.',
            'New amounts from a date: add a row with that date in "Starts on". The old amounts stay.',
        ];
    }

    protected static function placeKey(?string $value): string
    {
        return SalaryFinder::key($value);
    }

    protected static function placeLabel(array $text): string
    {
        return 'to ' . $text['destination'];
    }

    protected static function instructions(): array
    {
        return [
            'How to import the salary matrix',
            '1. Open the "Salary matrix" sheet. One row is what the driver and crew get for one trip: from a depot, by a truck type, to a destination.',
            '2. From (depot) and Truck type are dropdowns. To is a store name, city, province or area.',
            '3. Fill in Driver pay per trip, Crew pay per trip (0 if there is none) and Starts on (month first, like 01/31/2026).',
            '4. Save as .xlsx. In the app press Import, choose the file, Check file, Confirm import.',
            '',
            'Good to know',
            'New amounts from a date: add a row with that date in Starts on. The old amounts stay for earlier deliveries. Trips already made keep theirs.',
            'A row with the same depot, truck type, destination and date as one already there changes its amounts.',
            'An import never deletes anything. Changing a destination or date in a downloaded row adds a new one; delete the old one in the app.',
            'If any row has a problem nothing is imported, and you are told which rows to fix. Type plain values, not formulas.',
        ];
    }
}
