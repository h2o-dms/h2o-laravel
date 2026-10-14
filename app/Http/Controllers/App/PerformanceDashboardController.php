<?php

namespace App\Http\Controllers\App;

use App\Analytics\DashboardOptions;
use App\Analytics\DateRange;
use App\Analytics\DealerPerformanceMetrics;
use App\Http\Controllers\Controller;
use App\Http\Requests\Analytics\AnalyticsFilterRequest;
use App\Models\Cost;
use App\Models\Dealer;
use App\Models\Report;
use App\Models\VehicleType;
use App\Tenancy\DealerContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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
            'settings_url' => route('app.dashboard.settings'),
            'filters' => $filters,
            'options' => $options->for($dealerContext->id()),
            'metrics' => $metrics->build($dealerContext->id(), $range, $filters),
            'comparison' => $comparisonRange === null ? null : [
                'range' => $comparisonRange->data(),
                'actuals' => $metrics->periodActuals($dealerContext->id(), $comparisonRange, $filters),
            ],
        ]);
    }

    public function settings(Request $request, DealerContext $context): Response
    {
        Gate::authorize('viewProfitAndLoss', Report::class);
        $types = VehicleType::query()->forDealer($context->id())->where('status', '!=', 'deleted')->orderBy('name')->get(['id', 'name', 'type', 'status', 'include_retail_average_calc']);
        $settings = Dealer::query()->findOrFail($context->id())->dashboard_settings ?? [];
        $retail = array_map('intval', $settings['retailCategories'] ?? []);
        if (! $retail) {
            $retail = $types->where('status', 'active')->where('include_retail_average_calc', true)->pluck('id')->all();
        }

        return Inertia::render('App/Dashboards/Settings', [
            'settings' => ['retailCategories' => $retail, 'retailCostIds' => array_map('intval', $settings['retailCostIds'] ?? []),
                'retailFinanceSubsidy' => (bool) ($settings['retailFinanceSubsidy'] ?? true),
                'reconditioningCategories' => array_map('intval', $settings['reconditioningCategories'] ?? []) ?: $retail],
            'categories' => $types->map(fn ($type) => ['id' => $type->id, 'label' => trim((string) $type->name) ?: ucfirst((string) $type->type) ?: 'Category #'.$type->id]),
            'costs' => Cost::query()->forDealer($context->id())->where('status', '!=', 'deleted')->orderBy('category')->orderBy('name')->get(['id', 'name', 'category'])
                ->map(fn ($cost) => ['id' => $cost->id, 'label' => trim($cost->category.' · '.$cost->name, ' ·')]),
        ]);
    }

    public function saveSettings(Request $request, DealerContext $context)
    {
        Gate::authorize('viewProfitAndLoss', Report::class);
        $category = Rule::exists('vehicle_types', 'id')->where(fn ($q) => $q->where('dealer_id', $context->id())->where('status', '!=', 'deleted'));
        $data = $request->validate([
            'retailCategories' => ['present', 'array'], 'retailCategories.*' => ['integer', 'distinct', $category],
            'retailCostIds' => ['present', 'array'], 'retailCostIds.*' => ['integer', 'distinct', Rule::exists('costs', 'id')->where(fn ($q) => $q->where('dealer_id', $context->id())->where('status', '!=', 'deleted'))],
            'retailFinanceSubsidy' => ['required', 'boolean'], 'reconditioningCategories' => ['present', 'array'],
            'reconditioningCategories.*' => ['integer', 'distinct', $category],
        ]);
        $retail = array_map('intval', $data['retailCategories']);
        if (! $retail) {
            $retail = VehicleType::query()->forDealer($context->id())->where('status', 'active')->where('include_retail_average_calc', true)->pluck('id')->all();
        }
        if (array_diff($data['reconditioningCategories'], $retail)) {
            throw ValidationException::withMessages(['reconditioningCategories' => 'Select reconditioning categories from the retail categories.']);
        }
        DB::transaction(function () use ($context, $data): void {
            $dealer = Dealer::query()->lockForUpdate()->findOrFail($context->id());
            $dealer->update(['dashboard_settings' => array_replace($dealer->dashboard_settings ?? [], $data)]);
        });

        return back()->with('status', 'Dashboard settings saved.');
    }
}
