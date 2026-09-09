<?php

namespace Tests\Unit;

use App\Analytics\DateRange;
use App\Reports\ReportRules;
use Tests\TestCase;

class ReportRulesTest extends TestCase
{
    public function test_values_flatten_legacy_and_current_multi_select_shapes(): void
    {
        $rules = new ReportRules([
            ['title' => 'Vehicle Status', 'value' => ['stock', ['awaiting invoice', 'stock']]],
            ['field' => 'vehicle_status', 'value' => 'archived'],
        ]);

        self::assertSame(
            ['stock', 'awaiting invoice', 'archived'],
            $rules->values('Vehicle Status'),
        );
        self::assertSame(
            ['stock', 'awaiting invoice', 'archived'],
            $rules->values('vehicle_status'),
        );
    }

    public function test_date_range_reads_paired_legacy_rules(): void
    {
        $rules = new ReportRules([
            ['title' => 'Sold Date', 'option' => '>=', 'value' => '2026-01-01'],
            ['title' => 'Sold Date', 'option' => '<=', 'value' => '2026-03-31'],
        ]);

        $range = $rules->dateRange('Sold Date');

        self::assertSame('2026-01-01', $range->from->toDateString());
        self::assertSame('2026-03-31', $range->to->toDateString());
    }

    public function test_screen_dates_override_saved_dates_independently(): void
    {
        $rules = new ReportRules([
            ['field' => 'sale_date', 'operator' => '>=', 'value' => '2025-01-01'],
            ['field' => 'sale_date', 'operator' => '<=', 'value' => '2025-12-31'],
        ]);

        $range = $rules->dateRange(
            'sale_date',
            from: '2026-02-01',
            fallback: DateRange::make('2024-01-01', '2024-12-31'),
        );

        self::assertSame('2026-02-01', $range->from->toDateString());
        self::assertSame('2025-12-31', $range->to->toDateString());
    }
}
