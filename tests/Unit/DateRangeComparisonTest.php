<?php

namespace Tests\Unit;

use App\Analytics\DateRange;
use Tests\TestCase;

final class DateRangeComparisonTest extends TestCase
{
    public function test_previous_period_has_the_same_inclusive_number_of_days(): void
    {
        $range = DateRange::make('2026-03-10', '2026-03-16');

        self::assertSame('2026-03-03', $range->previousPeriod()->data()['from']);
        self::assertSame('2026-03-09', $range->previousPeriod()->data()['to']);
    }

    public function test_previous_year_clamps_leap_day(): void
    {
        $range = DateRange::make('2024-02-29', '2024-03-05');

        self::assertSame('2023-02-28', $range->previousYear()->data()['from']);
        self::assertSame('2023-03-05', $range->previousYear()->data()['to']);
    }
}
