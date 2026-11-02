<?php

namespace App\Analytics;

use App\Models\Target;
use App\Targets\TargetMetric;
use Illuminate\Support\Collection;

final class TargetProgress
{
    /**
     * @param  array<string, mixed>  $filters
     * @param  array<string, float|int>  $actuals
     * @return array<string, array{actual:float,target:float,progress:float|null,unit:string}>
     */
    public function for(int $dealerId, DateRange $range, array $filters, array $actuals): array
    {
        $months = $this->months($range);
        $result = [];

        foreach (TargetMetric::cases() as $metric) {
            [$scope, $userId, $splitId] = $this->dimensions($metric, $filters);
            $values = $metric->hasScope($scope)
                ? Target::query()
                    ->where('dealer_id', $dealerId)
                    ->where('field_id', $metric->value)
                    ->whereIn('year', $months->pluck('year')->unique())
                    ->where(function ($query) use ($months): void {
                        foreach ($months->groupBy('year') as $year => $yearMonths) {
                            $query->orWhere(fn ($query) => $query
                                ->where('year', $year)
                                ->whereIn('month', $yearMonths->pluck('month')));
                        }
                    })
                    ->where('user_id', $userId)
                    ->where('split_id', $splitId)
                    ->pluck('value')->map(fn (mixed $value): float => (float) $value)
                : collect();
            if ($metric === TargetMetric::StockValue) {
                $values = $values->filter(fn ($value) => $value != 0);
            }
            $target = $metric->calculation() === 'mean'
                ? ($values->isEmpty() ? 0.0 : (float) $values->average())
                : (float) $values->sum();
            $actual = (float) ($actuals[$metric->metricKey()] ?? 0);
            $progress = $target > 0
                ? ($metric->flipsProgress() && $actual > 0 ? ($target / $actual) * 100 : ($actual / $target) * 100)
                : null;

            $result[$metric->metricKey()] = [
                'actual' => round($actual, 2),
                'target' => round($target, 2),
                'progress' => $progress === null ? null : round($progress, 1),
                'unit' => $metric->unit(),
            ];
        }

        return $result;
    }

    private function dimensions(TargetMetric $metric, array $filters): array
    {
        if ($metric->type() === 'stock') {
            $splitId = (int) ($filters['vehicle_type_id'] ?? 0);

            return [empty($filters['fuel']) ? ($splitId ? 'category' : 'dealer') : 'unsupported', null, $splitId];
        }
        if ($metric->type() === 'sales') {
            $userId = (int) ($filters['salesperson_id'] ?? 0) ?: null;
            $splitId = (int) ($filters['vehicle_type_id'] ?? 0);

            return [match (true) {
                $userId !== null && $splitId > 0 => 'salesperson-category',
                $userId !== null => 'salesperson',
                $splitId > 0 => 'category',
                default => 'dealer',
            }, $userId, $splitId];
        }

        $userId = (int) ($filters['technician_id'] ?? 0) ?: null;
        $splitId = (int) ($filters['work_category_id'] ?? 0);

        return [match (true) {
            $userId !== null && $splitId > 0 => 'technician-pipeline',
            $userId !== null => 'technician',
            $splitId > 0 => 'pipeline',
            default => 'dealer',
        }, $userId, $splitId];
    }

    private function months(DateRange $range): Collection
    {
        $cursor = $range->from->startOfMonth();
        $end = $range->to->startOfMonth();
        $months = collect();

        while ($cursor->lte($end)) {
            $months->push((object) ['year' => $cursor->year, 'month' => $cursor->month]);
            $cursor = $cursor->addMonth();
        }

        return $months;
    }
}
