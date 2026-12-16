<?php

namespace Tests\Unit;

use App\Support\FlexibleDate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FlexibleDateTest extends TestCase
{
    public static function readable(): array
    {
        return [
            'the template' => ['05/20/2026', '2026-05-20'],
            'no leading zeros' => ['5/20/2026', '2026-05-20'],
            'two digit year' => ['5/20/26', '2026-05-20'],
            'dashes' => ['05-20-2026', '2026-05-20'],
            'dots' => ['5.20.2026', '2026-05-20'],
            'iso' => ['2026-05-20', '2026-05-20'],
            'year first with slashes' => ['2026/5/20', '2026-05-20'],
            'month name first' => ['May 20, 2026', '2026-05-20'],
            'month name last' => ['20 May 2026', '2026-05-20'],
            'short month and year' => ['20-May-26', '2026-05-20'],
            'a time after it' => ['5/20/2026 6:00 AM', '2026-05-20'],
            'an iso time' => ['2026-05-20T06:00:00', '2026-05-20'],
            'a day past 12 first can only be day first' => ['20/5/2026', '2026-05-20'],
            'spaces' => ['  5/20/2026 ', '2026-05-20'],
            'leap day' => ['02/29/2028', '2028-02-29'],
        ];
    }

    #[DataProvider('readable')]
    public function test_it_reads_the_dates_people_type(string $typed, string $expected): void
    {
        $this->assertSame($expected, FlexibleDate::parse($typed));
    }

    public static function unreadable(): array
    {
        return [['13/45/2026'], ['2/30/2026'], ['02/29/2027'], ['soon'], [''], ['5/20'], ['Foo 20, 2026'], ['2026-13-01']];
    }

    #[DataProvider('unreadable')]
    public function test_it_refuses_what_is_not_a_date_and_never_rolls_into_the_next_month(string $typed): void
    {
        $this->assertNull(FlexibleDate::parse($typed));
    }

    public function test_the_preview_shows_the_date_it_understood(): void
    {
        $this->assertSame('Wed, May 20, 2026', FlexibleDate::show('2026-05-20'));
        $this->assertSame('—', FlexibleDate::show(null));
    }
}
