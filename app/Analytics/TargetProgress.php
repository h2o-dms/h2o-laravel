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
            $userId = $metric->type() === 'sales'
                ? ($filters['salesperson_id'] ?? null)
                : ($filters['technician_id'] ?? null);
            $splitId = $metric->type() === 'sales'
                ? ($filters['vehicle_type_id'] ?? 0)
                : ($filters['work_category_id'] ?? 0);
            $query = Target::query()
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
                ->where('user_id', $userId ?: null)
                ->where('split_id', (int) $splitId);
            $values = $query->pluck('value')->map(fn (mixed $value): float => (float) $value);
            $target = $metric->calculation() === 'mean'
                ? ($values->isEmpty() ? 0.0 : (float) $values->average())
                : (float) $values->sum();
            $actual = (float) ($actuals[$metric->metricKey()] ?? 0);

            $result[$metric->metricKey()] = [
                'actual' => round($actual, 2),
                'target' => round($target, 2),
                'progress' => $target > 0 ? round(($actual / $target) * 100, 1) : null,
                'unit' => $metric->unit(),
            ];
        }

        return $result;
    }

    /** @return Collection<int, object{year:int,month:int}> */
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
