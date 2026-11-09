<?php

namespace App\Analytics;

use App\Models\Dealer;
use App\Models\User;
use App\Models\VehicleType;
use App\Vehicles\VehicleStatus;
use App\Vehicles\VehicleWorkshopCosts;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class DealerPerformanceMetrics
{
    public function personal(User $user, DateRange $range): ?array
    {
        if ($user->operationalRole() === 'technician') {
            $dealer = Dealer::query()->findOrFail($user->dealer_id);
            if (! in_array(strtolower((string) $dealer->tech_profile_data), ['on', '1', 'yes', 'true'], true)) {
                return null;
            }
            $rows = $this->serviceRows($user->dealer_id, $range, ['technician_id' => $user->id]);
            $metrics = $this->attendance($user->dealer_id, $range, $rows, $user->id, onlySelectedJobs: false)->first();

            return ['role' => 'technician', 'range' => $range->data(), 'metrics' => collect($metrics ?? [])->except(['id', 'name'])->all()];
        }
        if (! in_array($user->operationalRole(), ['salesperson', 'sales executive', 'sales manager'], true)) {
            return null;
        }
        $rows = $this->salesRows($user->dealer_id, $range, ['salesperson_id' => $user->id]);
        $sales = $this->sales($user->dealer_id, $rows);
        $sales['total_profit'] = round($rows->sum(fn ($row) => (float) ($row->actual_net_profit ?? $row->net_profit ?? 0)), 2);

        return ['role' => 'sales', 'range' => $range->data(), 'metrics' => collect($sales)->only(['total_profit', 'total_units', 'revenue_net', 'average_actual_profit', 'average_retail_profit', 'average_days_in_stock', 'finance_penetration', 'finance_subsidy_per_deal', 'profit_including_subsidy'])->all()];
    }

    public function __construct(
        private readonly TargetProgress $targets,
        private readonly WarrantyExposure $warrantyExposure,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function build(int $dealerId, DateRange $range, array $filters = []): array
    {
        ['sales' => $sales, 'service' => $service, 'actuals' => $targetActuals] = $this->period($dealerId, $range, $filters);
        $sales['warranty_exposure'] = $this->warrantyExposure->forDealer($dealerId);
        $stock = $this->stock($dealerId, $filters);
        $targetActuals['stock_value'] = $stock['total_cost_net'];

        return [
            'range' => $range->data(),
            'dealership' => [
                'total_revenue' => round($sales['revenue_net'] + $service['total_revenue'], 2),
                'average_retail_profit' => $sales['average_retail_profit'],
                'total_units_sold' => $sales['total_units'],
            ],
            'sales' => $sales,
            'service' => $service,
            'stock' => $stock,
            'targets' => $this->targets->for($dealerId, $range, $filters, $targetActuals),
        ];
    }

    /** @param array<string, mixed> $filters
     * @return array<string, int|float>
     */
    public function periodActuals(int $dealerId, DateRange $range, array $filters = []): array
    {
        return $this->period($dealerId, $range, $filters, includeCurrentSnapshot: false)['actuals'];
    }

    private function period(int $dealerId, DateRange $range, array $filters, bool $includeCurrentSnapshot = true): array
    {
        $salesRows = $this->salesRows($dealerId, $range, $filters);
        $serviceRows = $this->serviceRows($dealerId, $range, $filters);
        $counterParts = $this->counterPartSales($dealerId, $range);
        $sales = $this->sales($dealerId, $salesRows);
        $service = $this->service($dealerId, $range, $serviceRows, $counterParts, $filters, $includeCurrentSnapshot);
        $sales['internal_warranty_income'] = round((float) DB::table('applied_costs as ac')->leftJoin('costs as c', 'c.id', '=', 'ac.cost_id')
            ->where('ac.dealer_id', $dealerId)->where('ac.status', 'active')->whereIn('ac.vehicle_id', $salesRows->pluck('vehicle_id'))
            ->where(fn ($query) => $query->where('ac.is_internal_warranty_snapshot', true)->orWhere('c.is_internal_warranty', true))->sum('ac.amount'), 2);
        $sales['internal_warranty_cost'] = round((float) $serviceRows->where('billing_category', 'Internal Warranty')->sum('net_total'), 2);
        $sales['internal_warranty_burn_rate'] = $sales['internal_warranty_income'] > 0 ? round($sales['internal_warranty_cost'] / $sales['internal_warranty_income'] * 100, 1) : 0.0;
        $targetActuals = [
            'units_sold' => $sales['total_units'],
            'avg_profit' => $sales['average_actual_profit'],
            'sales_revenue' => $sales['revenue_net'],
            'finance_subsidy_per_unit' => $sales['finance_subsidy_per_deal'],
            'average_days_in_stock' => $sales['average_days_in_stock'],
            'finance_penetration' => $sales['finance_penetration'],
            'average_retail_profit' => $sales['average_retail_profit'],
            'hours_sold' => $service['hours_sold'],
            'labour_rate' => $service['recovery_rate'],
            'parts_per_hour' => $service['parts_per_hour'],
            'efficiency' => $service['efficiency'],
            'productivity' => $service['productivity'],
            'utilisation' => $service['utilisation'],
            'capacity_utilisation' => $service['capacity_utilisation'],
            'counter_part_sales' => $service['counter_part_sales'],
        ];

        return ['sales' => $sales, 'service' => $service, 'actuals' => $targetActuals];
    }

    private function salesRows(int $dealerId, DateRange $range, array $filters): Collection
    {
        return DB::table('sales as s')
            ->join('vehicles as v', 'v.id', '=', 's.vehicle_id')
            ->leftJoin('vehicle_extras as ve', 've.id', '=', 'v.id')
            ->leftJoin('vehicle_types as vt', 'vt.id', '=', 'v.type_id')
            ->leftJoin('users as u', 'u.id', '=', 's.salesperson_id')
            ->leftJoin('sale_financials as sf', 'sf.sale_id', '=', 's.id')
            ->where('s.dealer_id', $dealerId)
            ->where('s.status', 'sold')
            ->whereBetween('s.date', [$range->startUtc(), $range->endUtc()])
            ->when($filters['salesperson_id'] ?? null, fn ($query, $value) => $query->where('s.salesperson_id', $value))
            ->when($filters['vehicle_type_id'] ?? null, fn ($query, $value) => $query->where('v.type_id', $value))
            ->when($filters['fuel'] ?? null, fn ($query, $value) => $query->where('ve.fuel', $value))
            ->select([
                's.id', 's.salesperson_id', 's.salesperson_name', 's.retail_price', 's.net_invoice',
                's.net_profit', 's.finance_subsidy', 's.days', 's.date',
                'v.id as vehicle_id', 'v.registration', 'v.make_name', 'v.model_name', 'v.trim',
                'v.type_id as vehicle_type_id', 'vt.name as vehicle_type', 've.fuel', 'u.name as salesperson',
                'sf.invoice_net', 'sf.actual_net_profit', 'sf.profit_including_finance_subsidy',
                'sf.reconditioning_cost_net', 'sf.aftersales_cost_net', 'sf.parts_cost_net',
            ])->get();
    }

    private function sales(int $dealerId, Collection $rows): array
    {
        $settings = Dealer::query()->find($dealerId)?->dashboard_settings ?? [];
        $retailCategoryIds = collect($settings['retailCategories'] ?? [])->map(fn (mixed $id): int => (int) $id);
        if ($retailCategoryIds->isEmpty()) {
            $retailCategoryIds = VehicleType::query()->where('dealer_id', $dealerId)->where('status', 'active')
                ->where('include_retail_average_calc', true)->pluck('id');
        }
        $excludedCostIds = collect($settings['retailCostIds'] ?? [])->map(fn (mixed $id): int => (int) $id)->filter();
        $includeSubsidy = ! array_key_exists('retailFinanceSubsidy', $settings)
            || (bool) $settings['retailFinanceSubsidy'];
        $excludedCostsByVehicle = $excludedCostIds->isEmpty() || $rows->isEmpty()
            ? collect()
            : DB::table('applied_costs')
                ->where('dealer_id', $dealerId)
                ->where('status', 'active')
                ->whereIn('vehicle_id', $rows->pluck('vehicle_id'))
                ->whereIn('cost_id', $excludedCostIds)
                ->selectRaw('vehicle_id, SUM(amount) amount')
                ->groupBy('vehicle_id')
                ->pluck('amount', 'vehicle_id');
        $preSaleCosts = $rows->isEmpty()
            ? collect()
            : DB::table('applied_costs as ac')
                ->join('sales as applied_sale', 'applied_sale.vehicle_id', '=', 'ac.vehicle_id')
                ->where('ac.dealer_id', $dealerId)
                ->where('ac.status', 'active')
                ->whereIn('applied_sale.id', $rows->pluck('id'))
                ->whereColumn('ac.date_applied', '<=', 'applied_sale.date')
                ->whereIn('ac.cost_category_key_snapshot', ['reconditioning', 'service_aftersales'])
                ->groupBy('applied_sale.id')
                ->selectRaw("applied_sale.id sale_id,
                    SUM(CASE WHEN ac.cost_category_key_snapshot = 'reconditioning' THEN ac.amount ELSE 0 END) reconditioning,
                    SUM(CASE WHEN ac.cost_category_key_snapshot = 'service_aftersales' THEN ac.amount ELSE 0 END) aftersales")
                ->get()
                ->keyBy('sale_id');
        $retailRows = $rows->filter(fn (object $row): bool => $retailCategoryIds->contains((int) $row->vehicle_type_id));
        $reconditioningIds = collect($settings['reconditioningCategories'] ?? [])->map(fn ($id) => (int) $id);
        $reconditioningRows = $reconditioningIds->isEmpty() ? $retailRows
            : $retailRows->filter(fn ($row) => $reconditioningIds->contains((int) $row->vehicle_type_id));
        $financeRows = $rows->filter(fn (object $row): bool => (float) ($row->finance_subsidy ?? 0) > 0);
        $financeRetailRows = $retailRows->filter(fn (object $row): bool => (float) ($row->finance_subsidy ?? 0) > 0);
        $profit = fn (object $row): float => (float) ($row->actual_net_profit ?? $row->net_profit ?? 0);
        $revenue = fn (object $row): float => (float) ($row->invoice_net ?? $row->net_invoice ?? $row->retail_price ?? 0);
        $retailProfit = function (object $row) use ($profit, $includeSubsidy, $excludedCostsByVehicle): float {
            return $profit($row)
                + ($includeSubsidy ? (float) ($row->finance_subsidy ?? 0) : 0)
                + (float) ($excludedCostsByVehicle[$row->vehicle_id] ?? 0);
        };
        $salespeople = $retailRows->groupBy(fn (object $row): string => (string) ($row->salesperson_id ?: 0))
            ->map(function (Collection $group) use ($retailProfit, $revenue): array {
                $first = $group->first();

                return [
                    'id' => (int) ($first->salesperson_id ?? 0),
                    'name' => $first->salesperson ?: $first->salesperson_name ?: 'Unassigned',
                    'units' => $group->count(),
                    'revenue' => round($group->sum($revenue), 2),
                    'average_profit' => round((float) $group->average($retailProfit), 2),
                ];
            })->sortByDesc('units')->values()->take(10);
        $saleData = fn (object $row): array => [
            'id' => (int) $row->id,
            'salesperson' => $row->salesperson ?: $row->salesperson_name ?: 'Unassigned',
            'registration' => $row->registration ?: '-',
            'vehicle' => trim("{$row->make_name} {$row->model_name} {$row->trim}"),
            'retail_price' => round((float) $row->retail_price, 2),
            'actual_net_profit' => round($profit($row), 2),
            'url' => route('app.vehicle-sales.show', $row->id),
        ];

        return [
            'revenue_net' => round($rows->sum($revenue), 2),
            'total_units' => $rows->count(),
            'retail_units' => $retailRows->count(),
            'average_actual_profit' => round((float) $rows->average($profit), 2),
            'average_retail_profit' => round((float) $retailRows->average($retailProfit), 2),
            'average_days_in_stock' => round((float) $rows->average(fn (object $row): float => (float) ($row->days ?? 0)), 1),
            'finance_subsidy_per_deal' => round($financeRows->isEmpty()
                ? 0
                : (float) $financeRows->average(fn (object $row): float => (float) ($row->finance_subsidy ?? 0)), 2),
            'finance_penetration' => round($retailRows->isEmpty()
                ? 0
                : ($financeRetailRows->count() / $retailRows->count()) * 100, 1),
            'average_reconditioning_cost' => round((float) $reconditioningRows->average(fn (object $row): float => (float) ($preSaleCosts[$row->id]->reconditioning ?? 0)
                + (float) ($preSaleCosts[$row->id]->aftersales ?? 0)
                + (float) ($row->parts_cost_net ?? 0)), 2),
            'profit_including_subsidy' => round($rows->sum(fn (object $row): float => (float) ($row->profit_including_finance_subsidy ?? ($profit($row) + (float) $row->finance_subsidy))), 2),
            'categories' => $this->distribution($rows, 'vehicle_type', 'Uncategorised'),
            'fuel_types' => $this->distribution($rows, 'fuel', 'Not recorded'),
            'salespeople' => $salespeople,
            'best_sales' => $rows->sortByDesc($profit)->take(10)->map($saleData)->values(),
            'worst_sales' => $rows->sortBy($profit)->take(10)->map($saleData)->values(),
        ];
    }

    private function serviceRows(int $dealerId, DateRange $range, array $filters): Collection
    {
        $lineTotals = DB::table('job_cards_lines')
            ->leftJoin('costs as line_cost', function ($join): void {
                $join->on('line_cost.id', '=', 'job_cards_lines.item_id')
                    ->where('job_cards_lines.item_type', '=', 'cost');
            })
            ->selectRaw("job_card_id,
                SUM(CASE WHEN item_type = 'cost' THEN COALESCE(net_amount_snapshot, total, 0) ELSE 0 END) labour_net,
                SUM(CASE WHEN item_type = 'part' THEN COALESCE(net_amount_snapshot, total, 0) ELSE 0 END) parts_net,
                SUM(CASE WHEN item_type = 'cost' THEN qty ELSE 0 END) hours_sold,
                SUM(CASE WHEN item_type = 'cost' AND line_cost.category_key = 'service_aftersales' THEN COALESCE(net_amount_snapshot, total, 0) ELSE 0 END) aftersales_labour,
                SUM(CASE WHEN item_type = 'cost' AND line_cost.category_key = 'service_aftersales' THEN qty ELSE 0 END) aftersales_hours,
                SUM(CASE WHEN code = 'Reconditioning' THEN COALESCE(net_amount_snapshot, total, 0) ELSE 0 END) reconditioning_net,
                SUM(COALESCE(net_amount_snapshot, total, 0)) net_total,
                SUM(COALESCE(vat_amount_snapshot, COALESCE(total, 0) * COALESCE(vat, 0) / 100)) vat_total")
            ->groupBy('job_card_id');

        return DB::table('job_cards as j')
            ->leftJoinSub($lineTotals, 'lt', 'lt.job_card_id', '=', 'j.id')
            ->leftJoin('job_cards_extras as je', 'je.id', '=', 'j.id')
            ->leftJoin('users as u', 'u.id', '=', 'je.technician_id')
            ->leftJoin('job_card_work_categories as wc', 'wc.id', '=', 'j.job_card_work_category_id')
            ->leftJoin('job_card_work_categories as cwc', fn ($join) => $join->on('cwc.id', '=', 'j.closed_work_category_id')->where('cwc.dealer_id', $dealerId))
            ->leftJoin('job_card_pipelines as p', 'p.id', '=', 'j.job_card_pipeline_id')
            ->where('j.dealer_id', $dealerId)
            ->where('j.status', 'closed')->where('j.archived', false)
            ->whereBetween('j.date', [$range->startUtc(), $range->endUtc()])
            ->when($filters['technician_id'] ?? null, fn ($query, $value) => $query->where('je.technician_id', $value))
            ->when($filters['work_category_id'] ?? null, fn ($query, $value) => $query->where('j.job_card_work_category_id', $value))
            ->when($filters['pipeline_id'] ?? null, fn ($query, $value) => $query->where('j.job_card_pipeline_id', $value))
            ->select([
                'j.id', 'j.number', 'j.date', 'j.vehicle_id', 'j.registration',
                'j.job_card_work_category_id', 'wc.name as work_category', 'wc.status as work_category_status', 'p.name as pipeline',
                'cwc.name as closed_category', DB::raw('COALESCE(wc.billing_category, wc.name) billing_category'),
                'je.technician_id', 'u.name as technician',
                DB::raw('COALESCE(lt.labour_net, 0) labour_net'),
                DB::raw('COALESCE(lt.parts_net, 0) parts_net'),
                DB::raw('COALESCE(lt.hours_sold, 0) hours_sold'),
                DB::raw('COALESCE(lt.aftersales_labour, 0) aftersales_labour'),
                DB::raw('COALESCE(lt.aftersales_hours, 0) aftersales_hours'),
                DB::raw('COALESCE(lt.reconditioning_net, 0) reconditioning_net'),
                DB::raw('COALESCE(j.closure_net_total, lt.net_total, j.total, 0) net_total'),
                DB::raw('COALESCE(j.closure_vat_total, lt.vat_total, 0) vat_total'),
            ])->get();
    }

    private function service(int $dealerId, DateRange $range, Collection $rows, array $counterParts, array $filters, bool $includeCurrentSnapshot): array
    {
        $external = $rows->reject(fn (object $row): bool => in_array($row->billing_category, ['Internal Work', 'Internal Warranty'], true));
        $internalWarranty = $rows->where('billing_category', 'Internal Warranty');
        $labour = (float) $external->sum('labour_net');
        $parts = (float) $external->sum('parts_net');
        $hoursSold = (float) $external->sum('hours_sold');
        $attendance = $this->attendance($dealerId, $range, $rows, $filters['technician_id'] ?? null);
        $clocked = (float) $attendance->sum('hours_clocked');
        $available = (float) $attendance->sum('hours_available');
        $holiday = (float) $attendance->sum('holiday_hours');
        $future = $includeCurrentSnapshot ? $this->futureServiceRevenue($dealerId) : ['count' => 0, 'net' => 0.0];

        return [
            'total_revenue' => round($labour + $parts + $counterParts['net'], 2),
            'labour_sales' => round($labour, 2),
            'job_card_part_sales' => round($parts, 2),
            'counter_part_sales' => round($counterParts['net'], 2),
            'counter_part_invoices' => $counterParts['count'],
            'counter_part_margin' => $counterParts['margin'],
            'closed_job_cards' => $external->count(),
            'active_job_cards' => $future['count'],
            'future_earnings' => $future['net'],
            'hours_sold' => round($hoursSold, 2),
            'hours_per_job' => round($external->isEmpty() ? 0 : $hoursSold / $external->count(), 2),
            'parts_per_hour' => round($hoursSold > 0 ? $parts / $hoursSold : 0, 2),
            'parts_per_job' => round($external->isEmpty() ? 0 : $parts / $external->count(), 2),
            'recovery_rate' => round($hoursSold > 0 ? $labour / $hoursSold : 0, 2),
            'efficiency' => round($available > 0 ? ($hoursSold / $available) * 100 : 0, 1),
            'productivity' => round($clocked > 0 ? ($hoursSold / $clocked) * 100 : 0, 1),
            'utilisation' => round($available > 0 ? ($clocked / $available) * 100 : 0, 1),
            'capacity_utilisation' => round(($available - $holiday) > 0 ? ($hoursSold / ($available - $holiday)) * 100 : 0, 1),
            'internal_warranty_labour' => round((float) $internalWarranty->sum('labour_net'), 2),
            'internal_warranty_burn_rate' => 0.0,
            'closed_pipeline' => $this->closedPipeline($rows),
            'technicians' => $attendance->sortByDesc('hours_sold')->values()->take(10),
        ];
    }

    private function closedPipeline(Collection $rows): array
    {
        $closed = $rows->filter(fn (object $row): bool => (float) $row->net_total > 0);
        $totalHours = (float) $closed->sum('aftersales_hours');
        $totals = [
            'jobs' => $closed->count(),
            'hours' => round($totalHours, 1),
            'labour' => round((float) $closed->sum('aftersales_labour'), 2),
            'parts' => round((float) $closed->sum('parts_net'), 2),
            'reconditioning' => round((float) $closed->sum('reconditioning_net'), 2),
        ];
        $breakdown = $closed->groupBy(fn (object $row): string => $row->closed_category ?: ($row->work_category_status === 'active' && $row->work_category ? $row->work_category : 'Other'))
            ->map(function (Collection $group, string $name) use ($totalHours): array {
                $hours = (float) $group->sum('aftersales_hours');

                return [
                    'name' => $name,
                    'jobs' => $group->count(),
                    'hours' => round($hours, 1),
                    'hours_percent' => round($totalHours > 0 ? $hours / $totalHours * 100 : 0, 1),
                    'labour' => round((float) $group->sum('aftersales_labour'), 2),
                    'parts' => round((float) $group->sum('parts_net'), 2),
                    'reconditioning' => round((float) $group->sum('reconditioning_net'), 2),
                ];
            })->sortByDesc('hours')->values()->all();

        return ['rows' => $breakdown, 'totals' => $totals];
    }

    private function attendance(int $dealerId, DateRange $range, Collection $jobRows, ?int $technicianId, bool $onlySelectedJobs = true): Collection
    {
        $users = DB::table('users')->where('dealer_id', $dealerId)->where('status', 'active')
            ->where(function ($query): void {
                $query->whereRaw("LOWER(TRIM(COALESCE(type, ''))) = ?", ['technician'])
                    ->orWhereRaw("LOWER(TRIM(COALESCE(permissions, ''))) = ?", ['technician']);
            })
            ->when($technicianId, fn ($query) => $query->where('id', $technicianId))
            ->orderBy('name')->get(['id', 'name']);
        $clocked = DB::table('schedule_time_logs')->whereIn('user_id', $users->pluck('id'))
            ->whereIn('job_card_id', $onlySelectedJobs ? $jobRows->pluck('id') : DB::table('job_cards')->where('dealer_id', $dealerId)->select('id'))
            ->when(! $onlySelectedJobs, fn ($query) => $query->whereBetween('start', [$range->startUtc(), $range->endUtc()]))
            ->whereNotNull('end')
            ->get()->groupBy('user_id')->map(fn (Collection $logs): float => round($logs->sum(fn (object $log): float => max(0, Carbon::parse($log->start)->diffInMinutes(Carbon::parse($log->end), false)) / 60), 2));
        $capacity = DB::table('target_hours')->where('dealer_id', $dealerId)
            ->whereIn('user_id', $users->pluck('id'))
            ->where('end', '>=', $range->startUtc())->where('start', '<=', $range->endUtc())
            ->get()->groupBy('user_id');

        return $users->map(function (object $user) use ($jobRows, $clocked, $capacity, $range): array {
            $assigned = $jobRows->where('technician_id', $user->id);
            $hours = $capacity->get($user->id, collect());
            $duration = function (object $entry) use ($range): float {
                $start = Carbon::parse($entry->start)->max($range->startUtc());
                $end = Carbon::parse($entry->end)->min($range->endUtc());

                return $end->gt($start) ? $start->diffInMinutes($end) / 60 : 0;
            };
            $available = (float) $hours->where('type', 'Available')->sum($duration);
            $holiday = (float) $hours->where('type', 'Holiday')->sum($duration);
            $unavailable = (float) $hours->where('type', 'Unavailable')->sum($duration);
            $sold = (float) $assigned->sum('hours_sold');
            $clockedHours = (float) ($clocked[$user->id] ?? 0);

            return [
                'id' => (int) $user->id,
                'name' => $user->name,
                'job_cards' => $assigned->count(),
                'hours_sold' => round($sold, 2),
                'hours_clocked' => round($clockedHours, 2),
                'hours_available' => round($available, 2),
                'holiday_hours' => round($holiday, 2),
                'unavailable_hours' => round($unavailable, 2),
                'capacity_utilisation' => round($available - $holiday > 0 ? $sold / ($available - $holiday) * 100 : 0, 1),
                'utilisation' => round($available > 0 ? $clockedHours / $available * 100 : 0, 1),
                'parts_per_hour' => round($sold > 0 ? $assigned->sum('parts_net') / $sold : 0, 2),
                'lost_opportunity' => round($sold > 0 ? $unavailable * ($assigned->sum('parts_net') + $assigned->sum('labour_net')) / $sold : 0, 2),
                'labour_sales' => round((float) $assigned->sum('labour_net'), 2),
                'parts_sales' => round((float) $assigned->sum('parts_net'), 2),
                'productivity' => round($clockedHours > 0 ? ($sold / $clockedHours) * 100 : 0, 1),
            ];
        });
    }

    private function counterPartSales(int $dealerId, DateRange $range): array
    {
        $row = DB::table('parts_sales as s')->join('parts_sales_lines as l', 'l.part_sale_id', '=', 's.id')
            ->leftJoin('parts as p', fn ($join) => $join->on('p.id', '=', 'l.part_id')->where('p.dealer_id', $dealerId)->where('p.status', 'active'))
            ->leftJoin('parts_extras as pe', 'pe.id', '=', 'p.id')
            ->where('s.dealer_id', $dealerId)->where('s.status', 'posted')->whereIn('s.document_type', ['invoice', 'credit_note'])
            ->whereBetween('s.document_date', [$range->from->toDateString(), $range->to->toDateString()])
            ->selectRaw("SUM(CASE WHEN s.document_type = 'credit_note' THEN -ABS(COALESCE(l.legacy_net_amount, l.net_amount)) ELSE COALESCE(l.legacy_net_amount, l.net_amount) END) net,
                SUM(COALESCE(pe.cost_price, 0) * CASE WHEN s.document_type = 'credit_note' THEN -ABS(l.quantity) ELSE l.quantity END) cost,
                COUNT(DISTINCT CASE WHEN s.document_type = 'invoice' THEN s.id END) invoice_count")->first();
        $net = (float) $row->net;
        $cost = (float) $row->cost;

        return ['net' => round($net, 2), 'margin' => round($net > 0 ? ($net - $cost) / $net * 100 : 0, 1),
            'count' => (int) $row->invoice_count];
    }

    private function futureServiceRevenue(int $dealerId): array
    {
        $row = DB::table('job_cards as j')->join('job_cards_lines as l', 'l.job_card_id', '=', 'j.id')
            ->where('j.dealer_id', $dealerId)->where('j.archived', false)->whereIn('j.status', ['active', 'awaiting approval'])
            ->selectRaw('COUNT(DISTINCT j.id) count, SUM(COALESCE(l.net_amount_snapshot, l.total, 0)) net')
            ->first();

        return ['count' => (int) ($row->count ?? 0), 'net' => round((float) ($row->net ?? 0), 2)];
    }

    private function stock(int $dealerId, array $filters = []): array
    {
        $costs = DB::table('applied_costs as ac')->leftJoin('costs as c', 'c.id', '=', 'ac.cost_id')
            ->where('ac.dealer_id', $dealerId)->where('ac.status', 'active')
            ->where(fn ($query) => $query->whereNull('ac.is_internal_warranty_snapshot')->orWhere('ac.is_internal_warranty_snapshot', false))
            ->where(fn ($query) => $query->whereNull('c.is_internal_warranty')->orWhere('c.is_internal_warranty', false))
            ->selectRaw("vehicle_id,
                SUM(CASE WHEN ac.cost_category_key_snapshot IN ('reconditioning', 'administration', 'service_aftersales', 'warranty') THEN ac.amount ELSE 0 END) amount,
                SUM(CASE WHEN ac.cost_category_key_snapshot IN ('reconditioning', 'administration', 'service_aftersales', 'warranty') THEN ac.amount + ac.vat ELSE 0 END) gross,
                SUM(ac.amount + ac.vat) equity_cost")
            ->groupBy('vehicle_id');
        $rows = DB::table('vehicles as v')->leftJoin('vehicle_extras as ve', 've.id', '=', 'v.id')
            ->leftJoinSub($costs, 'ac', 'ac.vehicle_id', '=', 'v.id')
            ->leftJoin('vehicle_types as vt', 'vt.id', '=', 'v.type_id')
            ->where('v.dealer_id', $dealerId)->whereIn('v.status', VehicleStatus::activeValues())
            ->where('v.archive', false)
            ->when($filters['vehicle_type_id'] ?? null, fn ($query, $id) => $query->where('v.type_id', $id))
            ->when($filters['fuel'] ?? null, fn ($query, $fuel) => $query->where('ve.fuel', $fuel))
            ->select([
                'v.id', 'v.status', 'v.registration', 'v.make_name', 'v.model_name', 'v.date_bought',
                'v.purchase_price', 'v.vat', 've.advertise', 've.price_check', 've.last_check',
                've.stocking_balance', 'vt.include_current_stock_calc', DB::raw('COALESCE(ac.amount, 0) applied_costs'),
                DB::raw('COALESCE(ac.gross, 0) applied_gross'), DB::raw('COALESCE(ac.equity_cost, 0) equity_cost'),
            ])->get();
        $now = now(config('h2o.display_timezone'))->startOfDay();
        $cost = fn (object $row): float => max(0, (float) $row->purchase_price - (float) $row->vat) + (float) $row->applied_costs;
        $parts = app(VehicleWorkshopCosts::class)->totals($dealerId, $rows->pluck('id')->map(fn ($id) => (int) $id)->all());
        $included = $rows->filter(fn ($row) => $row->include_current_stock_calc === null || (bool) $row->include_current_stock_calc);
        $totalCost = (float) $included->sum(fn ($row) => $cost($row) + (float) ($parts[$row->id]->net ?? 0));
        $totalGross = (float) $included->sum(fn ($row) => (float) $row->purchase_price + (float) $row->applied_gross + (float) ($parts[$row->id]->gross ?? 0));
        $equityCost = (float) $rows->where('status', 'stock')->sum(fn ($row) => (float) $row->purchase_price + (float) $row->equity_cost);
        $stockingBalance = (float) $rows->where('status', 'stock')->sum(fn (object $row): float => (float) ($row->stocking_balance ?? 0));
        $flagged = $rows->filter(fn (object $row): bool => in_array($row->price_check, ['red', 'orange'], true))
            ->map(fn (object $row): array => [
                'id' => (int) $row->id,
                'status' => $row->price_check,
                'registration' => $row->registration ?: '-',
                'vehicle' => trim("{$row->make_name} {$row->model_name}"),
                'days_since_check' => $row->last_check ? Carbon::parse($row->last_check)->diffInDays($now) : null,
                'url' => route('app.vehicles.show', $row->id),
            ])->sortByDesc('days_since_check')->values();
        $awaiting = $rows->whereIn('status', ['awaiting invoice', 'awaiting approval']);
        $equity = $equityCost - $stockingBalance;

        return [
            'units' => $rows->count(),
            'in_stock' => $rows->where('status', 'stock')->count(),
            'awaiting_invoice' => $awaiting->count(),
            'awaiting_invoice_turnover' => round((float) $awaiting->sum(fn (object $row): float => max(0, (float) $row->purchase_price - (float) $row->vat)), 2),
            'advertised' => $rows->where('advertise', 'yes')->count(),
            'total_cost_net' => round($totalCost, 2),
            'total_cost_gross' => round($totalGross, 2),
            'stocking_balance' => round($stockingBalance, 2),
            'equity' => round($equity, 2),
            'equity_percent' => round($equityCost > 0 ? ($equity / $equityCost) * 100 : 0, 1),
            'average_days' => round((float) $rows->average(fn (object $row): float => $row->date_bought ? Carbon::parse($row->date_bought)->diffInDays($now) : 0), 1),
            'price_check_red' => $rows->where('price_check', 'red')->count(),
            'price_check_orange' => $rows->where('price_check', 'orange')->count(),
            'needs_pricing' => $rows->filter(fn (object $row): bool => (float) $row->purchase_price <= 0)->count(),
            'flagged_vehicles' => $flagged->take(20),
        ];
    }

    private function distribution(Collection $rows, string $property, string $fallback): Collection
    {
        return $rows->countBy(fn (object $row): string => trim((string) ($row->{$property} ?? '')) ?: $fallback)
            ->sortDesc()->map(fn (int $count, string $label): array => ['label' => $label, 'value' => $count])
            ->values();
    }
}
