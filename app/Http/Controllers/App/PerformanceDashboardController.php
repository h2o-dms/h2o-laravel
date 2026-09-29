<?php

namespace App\Http\Controllers\App;

use App\Analytics\DashboardOptions;
use App\Analytics\DateRange;
use App\Analytics\DealerPerformanceMetrics;
use App\Http\Controllers\Controller;
use App\Http\Requests\Analytics\AnalyticsFilterRequest;
use App\Models\Report;
use App\Tenancy\DealerContext;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class PerformanceDashboardController extends Controller
{
    public function __invoke(
        AnalyticsFilterRequest $request,
        DealerContext $dealerContext,
        DealerPerformanceMetrics $metrics,
        DashboardOptions $options,
    ): Response {
        Gate::authorize('viewProfitAndLoss', Report::class);
        $filters = $request->filters();
        $range = DateRange::make($filters['from'] ?? null, $filters['to'] ?? null);
        $comparisonRange = match ($filters['compare'] ?? 'target') {
            'previous_period' => $range->previousPeriod(),
            'previous_year' => $range->previousYear(),
            default => null,
        };

        return Inertia::render('App/Dashboards/Performance', [
            'filters' => $filters,
            'options' => $options->for($dealerContext->id()),
            'metrics' => $metrics->build($dealerContext->id(), $range, $filters),
            'comparison' => $comparisonRange === null ? null : [
                'range' => $comparisonRange->data(),
                'actuals' => $metrics->periodActuals($dealerContext->id(), $comparisonRange, $filters),
            ],
        ]);
    }
}
