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

        return Inertia::render('App/Dashboards/Performance', [
            'filters' => $filters,
            'options' => $options->for($dealerContext->id()),
            'metrics' => $metrics->build($dealerContext->id(), $range, $filters),
        ]);
    }
}
