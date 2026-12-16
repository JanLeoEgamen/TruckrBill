<?php

namespace App\Support;

// A date as people really type it in Excel or a CSV, read as month first (the way the team writes it):
// 05/20/2026, 5/20/26, 05-20-2026, 5.20.2026, 2026-05-20, May 20, 2026, 20 May 2026, 20-May-26.
// A time after it is ignored (Excel adds one when it saves a date and time). A day past 12 in the first
// place (20/5/2026) can only be day first, so it is read that way instead of being refused.
// An impossible day (2/30) is never rolled into the next month: it is null, so the person is told.
class FlexibleDate
{
    // What the pages tell people to type, and the one example every hint shares.
    public const HINT = 'mm/dd/yyyy';

    public static function example(): string
    {
        return '05/20/2026';
    }

    private const MONTHS = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];

    // The date as Y-m-d, or null when it is none.
    public static function parse(?string $value): ?string
    {
        $text = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', (string) $value) ?? '');
        // "5/20/2026 6:00 AM", "2026-05-20T06:00:00": the time is not wanted here.
        $text = trim(preg_replace('/[ T]\d{1,2}:\d{2}(:\d{2})?(\.\d+)?\s*([AP]M)?Z?$/i', '', $text) ?? $text);

        if ($text === '') {
            return null;
        }

        if (preg_match('#^(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})$#', $text, $part)) {
            return self::make($part[1], $part[2], $part[3]);
        }

        if (preg_match('#^(\d{1,2})[-/.](\d{1,2})[-/.](\d{2}|\d{4})$#', $text, $part)) {
            [, $first, $second, $year] = $part;

            // 20/5/2026 cannot be month 20.
            return (int) $first > 12 && (int) $second <= 12
                ? self::make($year, $second, $first)
                : self::make($year, $first, $second);
        }

        // 20 May 2026, 20-May-26, 20May2026
        if (preg_match('#^(\d{1,2})[\s./-]*([A-Za-z]{3,9})\.?[\s,./-]*(\d{2}|\d{4})$#', $text, $part)) {
            return self::make($part[3], self::month($part[2]), $part[1]);
        }

        // May 20, 2026 and May 20 2026
        if (preg_match('#^([A-Za-z]{3,9})\.?[\s./-]*(\d{1,2})(?:st|nd|rd|th)?[\s,./-]+(\d{2}|\d{4})$#', $text, $part)) {
            return self::make($part[3], self::month($part[1]), $part[2]);
        }

        return null;
    }

    // "Wed, May 20, 2026" for a Y-m-d: what a preview shows so a wrong reading of the file is seen at once.
    public static function show(?string $date): string
    {
        return $date === null ? '—' : date('D, M j, Y', strtotime($date));
    }

    private static function month(string $name): ?int
    {
        return self::MONTHS[strtolower(substr($name, 0, 3))] ?? null;
    }

    private static function make(string|int $year, string|int|null $month, string|int $day): ?string
    {
        if ($month === null) {
            return null;
        }

        $year = (int) $year;
        // 26 means 2026: nobody schedules a delivery in 1926.
        $year = $year < 100 ? 2000 + $year : $year;

        if (! checkdate((int) $month, (int) $day, $year)) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }
}
