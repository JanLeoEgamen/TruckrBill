<?php

namespace App\Support;

use App\Models\RateHistory;
use Illuminate\Support\Facades\DB;

// Master Data -> Rates -> Import (App\Support\SheetImport). A rate is depot, truck type, area, province,
// city and start date; places are compared as RateFinder compares them.
class RateImport extends SheetImport
{
    protected const SHEET = 'Rates';

    protected const TABLE = 'rates';

    public const NOUN = ['rate', 'rates'];

    protected const CHANGE_NOUN = ['price', 'prices'];

    protected const PLACES = [
        'location' => ['Area', false, 22],
        'province' => ['Province', false, 22],
        'city' => ['City', false, 26],
    ];

    protected const AMOUNTS = ['amount' => ['Price per trip', 1, '']];

    public static function tips(): array
    {
        return [
            'One row is one price. Pick the depot and truck type from the dropdowns.',
            'A new price from a date: type the price and that date in "Starts on". The old price stays.',
        ];
    }

    // As the Rates page: one row per place, at the price in effect. A new date typed over it is appended.
    protected static function downloadIds(): ?array
    {
        return RateHistory::currentIds();
    }

    protected static function newValues(): array
    {
        return ['created_by' => auth()->id()];
    }

    protected static function beforeUpdates(array $updates): void
    {
        $old = DB::table(self::TABLE)->whereIn('id', array_keys($updates))->pluck('amount', 'id')->all();

        RateHistory::record($old, array_map(fn (array $money) => $money['amount'], $updates));
    }

    protected static function placeKey(?string $value): string
    {
        return RateFinder::key($value);
    }

    protected static function placeLabel(array $text): string
    {
        return implode(', ', array_filter([$text['city'], $text['province']], 'strlen')) ?: $text['location'];
    }

    // A rate no delivery could ever use: a city is only matched with its province.
    protected static function refuseNew(array $text): ?string
    {
        if (RateFinder::key($text['province']) !== '' || ($text['city'] === '' && RateFinder::key($text['location']) !== '')) {
            return null;
        }

        return $text['city'] !== '' ? 'a City needs its Province.' : 'fill in the Province or the Area, or no delivery would use this price.';
    }

    protected static function instructions(): array
    {
        return [
            'How to import rates',
            '1. Open the "Rates" sheet. One row is one price: a depot, a truck type, a place and the date it starts.',
            '2. Depot and Truck type are dropdowns. Fill in Price per trip and Starts on (month first, like 01/31/2026).',
            '3. Fill in the place: Province and City for a city price, Province alone for the whole province. Area is used when neither matches a store.',
            '4. Save as .xlsx. In the app press Import, choose the file, Check file, Confirm import.',
            '',
            'Good to know',
            'The downloaded current rates have one row per place, at the price in effect today. Earlier and upcoming prices are in the app, under History.',
            'A price change: type the new price AND the date it starts over the row (or add a row). The old price stays for earlier deliveries. Trips that already have a rate keep it.',
            'A row with the same depot, truck type, area, province, city and date as a rate already there changes that rate\'s price.',
            'An import never deletes a rate. Changing only the price, with the date left as it is, replaces the price of that date (History shows the change).',
            'If any row has a problem nothing is imported, and you are told which rows to fix. Type plain values, not formulas.',
        ];
    }
}
