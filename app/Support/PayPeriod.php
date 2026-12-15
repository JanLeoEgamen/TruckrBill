<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Carbon;

// The pay periods of our own drivers and helpers: a week, two weeks or a month of delivery days,
// starting where System Configuration says. A period only groups trips on the Crew Pay page;
// nothing is stored on a trip, so changing it moves no pay.
class PayPeriod
{
    // The period (a key of Setting::PAY_PERIODS) that holds a date: [from, to] as Y-m-d.
    public static function range(string $period, Carbon $date): array
    {
        $from = $date->copy()->startOfDay();

        if ($period === 'monthly') {
            $day = Setting::payMonthDay();

            // The day is 28 at most, so every month has it.
            if ($from->day < $day) {
                $from->subMonthNoOverflow();
            }

            $from->day($day);
            $to = $from->copy()->addMonthNoOverflow()->subDay();
        } else {
            $length = $period === 'biweekly' ? 14 : 7;
            $back = $period === 'biweekly'
                // Counted from a day a period is known to start on; also for dates before it.
                ? (int) round(Carbon::parse(Setting::payAnchor())->startOfDay()->diffInDays($from, false))
                : $from->dayOfWeekIso - Setting::payWeekday();

            $from->subDays((($back % $length) + $length) % $length);
            $to = $from->copy()->addDays($length - 1);
        }

        return [$from->toDateString(), $to->toDateString()];
    }

    // The latest period that is over: the one before today's.
    public static function lastEnded(string $period): array
    {
        [$current] = self::range($period, today());

        return self::range($period, Carbon::parse($current)->subDay());
    }
}
