<?php

namespace App\Http\Controllers\App;

use App\Analytics\DateRange;
use App\Analytics\DealerPerformanceMetrics;
use App\Http\Controllers\Controller;
use App\Http\Requests\Analytics\AnalyticsFilterRequest;
use App\Models\JobCard;
use App\Models\Lead;
use App\Models\Part;
use App\Models\Sale;
use App\Models\ScheduleEntry;
use App\Tenancy\DealerContext;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(
        AnalyticsFilterRequest $request,
        DealerContext $dealerContext,
        DealerPerformanceMetrics $metrics,
    ): Response {
        $filters = $request->filters();
        $range = DateRange::make($filters['from'] ?? null, $filters['to'] ?? null);
        $dealerId = $dealerContext->id();
        $performance = $metrics->build($dealerId, $range, $filters);

        return Inertia::render('App/Dashboard', [
            'range' => $range->data(),
            'summary' => [
                'current_stock' => $performance['stock']['units'],
                'awaiting_invoice' => $performance['stock']['awaiting_invoice'],
                'active_job_cards' => JobCard::query()->forDealer($dealerId)
                    ->whereIn('status', ['active', 'awaiting approval'])->count(),
                'open_leads' => Lead::query()->forDealer($dealerId)->where('status', 'open')->count(),
                'units_sold' => $performance['sales']['total_units'],
                'sales_revenue' => $performance['sales']['revenue_net'],
                'service_revenue' => $performance['service']['total_revenue'],
                'parts_out_of_stock' => Part::query()->forDealer($dealerId)->where('status', 'active')
                    ->where('stock', '<=', 0)->count(),
            ],
            'recent_sales' => Sale::query()->forDealer($dealerId)->where('status', 'sold')
                ->with(['vehicle:id,registration,make_name,model_name', 'salesperson:id,name'])
                ->latest('date')->limit(8)->get()->map(fn (Sale $sale): array => [
                    'id' => (int) $sale->getKey(),
                    'date' => $sale->date?->setTimezone(config('h2o.display_timezone'))->toDateString(),
                    'registration' => $sale->vehicle?->registration ?: '-',
                    'vehicle' => trim(($sale->vehicle?->make_name ?? '').' '.($sale->vehicle?->model_name ?? '')),
                    'salesperson' => $sale->salesperson?->name ?: $sale->salesperson_name ?: 'Unassigned',
                    'amount' => (float) $sale->retail_price,
                    'url' => route('app.vehicle-sales.show', $sale),
                ]),
            'upcoming_appointments' => ScheduleEntry::query()->forDealer($dealerId)
                ->where('status', 'active')->where('start', '>=', now('UTC'))
                ->with(['jobCard:id,number,registration,contact_name', 'user:id,name'])
                ->orderBy('start')->limit(8)->get()->map(fn (ScheduleEntry $entry): array => [
                    'id' => (int) $entry->getKey(),
                    'start' => $entry->start?->setTimezone(config('h2o.display_timezone'))->toIso8601String(),
                    'job_number' => (int) ($entry->jobCard?->number ?? 0),
                    'registration' => $entry->jobCard?->registration ?: '-',
                    'customer' => $entry->jobCard?->contact_name ?: '-',
                    'technician' => $entry->user?->name ?: 'Unassigned',
                    'url' => $entry->jobCard ? route('app.job-cards.show', $entry->jobCard) : null,
                ]),
        ]);
    }
}
