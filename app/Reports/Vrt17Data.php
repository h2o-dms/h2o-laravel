<?php

namespace App\Reports;

use App\Analytics\DateRange;
use App\Models\Report;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

final class Vrt17Data
{
    public function forReport(Report $report, ?string $from, ?string $to): array
    {
        abort_unless($report->section === ReportSection::StockNumber->value, 404);
        $result = app(ReportRunner::class)->export($report, $from, $to, true, maxRows: 5000);
        if ($result['truncated'] || $result['unmapped_rules']) {
            throw ValidationException::withMessages(['report' => 'Review unmapped filters or narrow the period before generating VRT17.']);
        }
        $range = DateRange::make($result['range']['from'], $result['range']['to']);
        $groups = ['Opening Stock' => [], 'Received Stock' => [], 'Delivered Stock' => [], 'Closing Stock' => []];
        foreach ($result['rows'] as $row) {
            if (empty($row['date_purchased'])) {
                continue;
            }
            $bought = CarbonImmutable::parse($row['date_purchased'], 'UTC');
            $sold = ! empty($row['sale_date']) && in_array($row['_sale_status'] ?? '', ['sold', 'credited'], true)
                ? CarbonImmutable::parse($row['sale_date'], 'UTC') : null;
            $exit = $sold && $sold->lte($range->endUtc());
            $purchased = $bought->betweenIncluded($range->startUtc(), $range->endUtc());
            $delivered = $exit && $sold->gte($range->startUtc());
            $row['closing_stock_status'] = $purchased ? ($delivered ? 'Purchased & Sold During this Period' : 'Purchased During this Period')
                : ($delivered ? 'Sold during this period' : 'Unsold during the period');
            $row = array_intersect_key($row, array_flip(['recordid', 'closing_stock_status', 'stock_number', 'make', 'model', 'chassis', 'registration', 'original_registration', 'supplier', 'date_purchased']));
            if ($bought->lt($range->startUtc()) && (! $exit || $sold->gte($range->startUtc()))) {
                $groups['Opening Stock'][] = $row;
            }
            if ($purchased) {
                $groups['Received Stock'][] = $row;
            }
            if ($delivered) {
                $groups['Delivered Stock'][] = $row;
            }
            if (! $exit) {
                $groups['Closing Stock'][] = $row;
            }
        }

        return ['range' => $result['range'], 'groups' => $groups, 'counts' => array_map('count', $groups)];
    }

    public static function headers(): array
    {
        return ['Closing Stock Status', 'Stock No.', 'Make', 'Model', 'Chassis', 'Vehicle Registration', 'Original Registration', 'Supplier', 'Date Purchased'];
    }

    public static function row(array $row): array
    {
        return [$row['closing_stock_status'], $row['stock_number'], $row['make'], $row['model'], $row['chassis'], $row['registration'],
            $row['original_registration'] ?? '', $row['supplier'], ! empty($row['date_purchased']) ? CarbonImmutable::parse($row['date_purchased'])->timezone(config('h2o.display_timezone'))->format('d/m/Y') : ''];
    }
}
