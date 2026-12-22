<?php

namespace App\Support;

// What the driver and helpers of an internal trip are paid: the matrix amounts kept on the trip. The
// crew amount is for the whole crew: two helpers share it, and a trip without a helper pays none.
// Allowances are paid in cash outside the app, and a refused backload is charged on an incident report.
class CrewPay
{
    // "Ana / Ben", "Ana, Ben" and "Ana and Ben" are two helpers; "N/A" and "-" are none.
    public static function helpers(?string $text): array
    {
        $text = trim((string) $text);

        if (in_array(mb_strtolower($text), ['', '-', 'n/a', 'na', 'none'], true)) {
            return [];
        }

        return array_values(array_filter(array_map('trim', preg_split('~[/,&+;]|\band\b~iu', $text))));
    }

    // ['driver', 'crew', 'total', 'helpers' => [['name', 'amount']]], or null when no pay was found.
    public static function amounts(object $trip): ?array
    {
        if ($trip->driver_pay === null) {
            return null;
        }

        $names = self::helpers($trip->helper);
        $driver = round((float) $trip->driver_pay, 2);
        $crew = $names === [] ? 0.0 : round((float) $trip->crew_pay, 2);

        $shares = [];
        $left = $crew;

        foreach ($names as $index => $name) {
            // The last one takes what rounding left, so the shares add up to the crew amount.
            $share = $index === count($names) - 1 ? round($left, 2) : round($crew / count($names), 2);
            $shares[] = ['name' => $name, 'amount' => $share];
            $left -= $share;
        }

        return ['driver' => $driver, 'crew' => $crew, 'total' => round($driver + $crew, 2), 'helpers' => $shares];
    }
}
