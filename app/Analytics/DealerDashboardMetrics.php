<?php

namespace App\Analytics;

use App\Models\Dealer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class DealerDashboardMetrics
{
    public function build(int $dealerId, DateRange $range): array
    {
        $types = DB::table('vehicle_types')->where('dealer_id', $dealerId)->where('status', 'active')->orderBy('name')->get()->keyBy('id');
        $sales = DB::table('sales as s')->join('vehicles as v', 'v.id', '=', 's.vehicle_id')
            ->leftJoin('sale_financials as sf', 'sf.sale_id', '=', 's.id')
            ->where('s.dealer_id', $dealerId)->where('v.dealer_id', $dealerId)->where('s.status', 'sold')->where('s.demo', false)
            ->whereBetween('s.date', [$range->startUtc(), $range->endUtc()])
            ->select('s.*', 'v.type_id', 'v.type as vehicle_type', 'v.status as vehicle_status')
            ->selectRaw('COALESCE(sf.actual_net_profit, s.net_profit, 0) actual_profit, COALESCE(sf.invoice_net, s.net_invoice, s.retail_price - s.vat, 0) revenue_net')->get();
        $sold = $this->soldStock($sales, $types, new RetailSalesSettings($dealerId));
        $jobs = $this->jobRows($dealerId, $range);
        $positive = $jobs->filter(fn ($job) => (float) $job->total > 0);
        $hours = (float) $positive->sum('hours');
        $labour = (float) $positive->sum('labour');
        $recovery = $this->ratio($labour, $hours);
        $capacity = DB::table('target_hours')->where('dealer_id', $dealerId)
            ->whereBetween('start', [$range->startUtc(), $range->endUtc()])->get();
        $availability = $capacity->filter(fn ($row) => strtolower((string) $row->type) === 'available');
        $available = (float) $availability->sum(fn ($row) => $this->duration($row));
        $staffWithAvailableHours = $availability->filter(fn ($row) => $this->duration($row) > 0)->pluck('user_id');
        $holiday = (float) $capacity->whereIn('user_id', $staffWithAvailableHours)
            ->filter(fn ($row) => strtolower((string) ($row->description ?: $row->type)) === 'holiday')->sum(fn ($row) => $this->duration($row));
        $logs = DB::table('schedule_time_logs as l')->join('job_cards as j', 'j.id', '=', 'l.job_card_id')
            ->where('j.dealer_id', $dealerId)->whereIn('j.id', $positive->pluck('id'))
            ->whereNotNull('l.end')->get(['l.job_card_id', 'l.user_id', 'l.start', 'l.end']);
        $clocked = (float) $logs->sum(fn ($row) => $this->duration($row));
        $service = [
            'reconditioning_internal' => (float) $positive->filter(fn ($job) => ! $job->contact_id)->sum('reconditioning'),
            'reconditioning_retail' => (float) $positive->filter(fn ($job) => (bool) $job->contact_id)->sum('reconditioning'),
            'labour_sales' => $labour,
            'hours_sold' => $hours,
            'recovery_rate' => $recovery,
            'closed_job_cards' => $positive->count(),
            'hours_per_job' => $this->ratio($hours, $positive->count()),
            'active_job_cards' => DB::table('job_cards')->where('dealer_id', $dealerId)->where('status', 'active')->where('total', '>', 0)
                ->whereBetween('date', [$range->startUtc(), $range->endUtc()])->count(),
            'efficiency' => $this->ratio($hours, $available, 100),
            'productivity' => $this->ratio($hours, $clocked, 100),
            'utilisation' => $this->ratio($clocked, $available, 100),
            'capacity_utilisation' => $this->ratio($hours, $available - $holiday, 100),
        ];
        $technicians = $this->technicians($dealerId, $jobs, $positive, $capacity, $logs, $recovery, $service);

        return [
            'current_stock' => $this->currentStock($dealerId, $types, $range),
            'sold_stock' => $sold,
            'job_cards' => $this->rounded($service),
            'closed_pipeline' => $this->pipelines($dealerId, $positive, $hours, $capacity, $logs),
            'parts' => $this->parts($dealerId, $range, $jobs),
            'technicians' => $technicians,
            'salespeople' => $this->salespeople($dealerId, $sales, $sold),
        ];
    }

    private function currentStock(int $dealerId, Collection $types, DateRange $range): array
    {
        $now = CarbonImmutable::now($range->timezone);
        $historical = $range->to->isBefore($now);
        $cutoff = $historical ? $range->endUtc() : $now->utc();
        $stockStatuses = ['stock', 'booked', 'awaiting invoice', 'awaiting approval'];
        $vehicles = DB::table('vehicles as v')->leftJoin('vehicle_extras as e', 'e.id', '=', 'v.id')
            ->where('v.dealer_id', $dealerId);
        if ($historical) {
            $sales = DB::table('sales')->where('dealer_id', $dealerId)->whereIn('status', ['sold', 'credited'])
                ->selectRaw('vehicle_id, MIN(date) sold_at')->groupBy('vehicle_id');
            $vehicles->leftJoinSub($sales, 'stock_sales', 'stock_sales.vehicle_id', '=', 'v.id')
                ->whereIn('v.status', [...$stockStatuses, 'sold'])
                ->where('v.date_bought', '<=', $cutoff)
                ->where(fn ($query) => $query->where('stock_sales.sold_at', '>', $cutoff)
                    ->orWhere(fn ($query) => $query->whereNull('stock_sales.sold_at')->whereIn('v.status', $stockStatuses)));
        } else {
            $vehicles->whereIn('v.status', $stockStatuses);
        }

        $rows = $vehicles->get(['v.id', 'v.type_id', 'v.status', 'v.date_bought', 'v.purchase_price', 'v.vat', 'e.advertise']);
        $costs = DB::table('applied_costs as a')->join('costs as c', 'c.id', '=', 'a.cost_id')
            ->where('a.dealer_id', $dealerId)->where('c.dealer_id', $dealerId)->where('a.status', 'active')
            ->where(fn ($query) => $query->whereNull('a.is_internal_warranty_snapshot')->orWhere('a.is_internal_warranty_snapshot', false))
            ->whereIn('a.vehicle_id', $rows->pluck('id'))
            ->when($historical, fn ($query) => $query->where('a.date_applied', '<=', $cutoff))
            ->whereIn('c.category_key', ['reconditioning', 'administration', 'warranty', 'service_aftersales'])
            ->selectRaw('a.vehicle_id, SUM(a.amount) amount')->groupBy('a.vehicle_id')->pluck('amount', 'vehicle_id');
        $parts = DB::table('job_cards as j')->join('job_cards_lines as l', 'l.job_card_id', '=', 'j.id')
            ->where('j.dealer_id', $dealerId)->where('j.status', 'closed')->where('j.archived', false)->whereIn('j.vehicle_id', $rows->pluck('id'))
            ->where(fn ($query) => $query->whereNull('j.warranty_partner_id')->orWhere('j.warranty_partner_id', 0))
            ->when($historical, fn ($query) => $query->where(DB::raw('COALESCE(j.closure_document_date, j.date)'), '<=', $cutoff))
            ->where('l.item_type', 'part')->where('l.item_id', '>', 0)
            ->selectRaw('j.vehicle_id, SUM(COALESCE(l.net_amount_snapshot, l.total, 0)) amount')
            ->groupBy('j.vehicle_id')->pluck('amount', 'vehicle_id');
        $today = $cutoff->setTimezone($range->timezone)->startOfDay();
        $dated = $rows->filter(fn ($row) => $row->date_bought && CarbonImmutable::parse($row->date_bought, 'UTC')->lte($cutoff));
        $days = fn ($row) => CarbonImmutable::parse($row->date_bought, 'UTC')->setTimezone($range->timezone)->startOfDay()->diffInDays($today, true);
        $stockByType = $rows->groupBy('type_id');
        $datedByType = $dated->groupBy('type_id');
        $value = $rows->sum(fn ($row) => (float) $row->purchase_price - (float) $row->vat + (float) ($costs[$row->id] ?? 0) + (float) ($parts[$row->id] ?? 0));

        return [
            'average_days' => (int) round((float) $dated->avg($days)),
            'units' => $rows->count(),
            'awaiting_invoice' => $rows->where('status', 'awaiting invoice')->count(),
            'value_net' => round($value, 2),
            'advertised' => $rows->filter(fn ($row) => strtolower((string) $row->advertise) === 'yes')->count(),
            'categories' => $types->map(fn ($type) => [
                'id' => (int) $type->id, 'name' => $type->name,
                'units' => ($stockByType[$type->id] ?? collect())->count(),
                'average_days' => round((float) ($datedByType[$type->id] ?? collect())->avg($days), 1),
            ])->values()->all(),
        ];
    }

    private function soldStock(Collection $sales, Collection $types, RetailSalesSettings $settings): array
    {
        $counted = $sales->where('vehicle_status', 'sold');
        $dated = $counted->filter(fn ($sale) => (float) $sale->days > 0);
        $soldByType = $counted->groupBy('type_id');
        $datedByType = $dated->groupBy('type_id');
        $retail = $sales->whereIn('type_id', $settings->categoryIds);
        $excludedCosts = $settings->excludedCosts()->whereIn('vehicle_id', $retail->pluck('vehicle_id'))->pluck('amount', 'vehicle_id');

        return [
            'units' => $counted->count(),
            'actual_net_profit' => round((float) $sales->sum('actual_profit'), 2),
            'revenue_net' => round((float) $sales->sum('revenue_net'), 2),
            'average_days' => round((float) $dated->avg('days'), 1),
            'finance_penetration' => $this->ratio($retail->where('finance_subsidy', '>', 0)->count(), $retail->count(), 100),
            'finance_subsidy' => round((float) $sales->sum('finance_subsidy'), 2),
            'retail_average_profit' => round((float) $retail->avg(fn ($sale) => (float) $sale->actual_profit
                + ($settings->includeSubsidy ? (float) $sale->finance_subsidy : 0) + (float) ($excludedCosts[$sale->vehicle_id] ?? 0)), 2),
            'categories' => $types->map(fn ($type) => [
                'id' => (int) $type->id, 'name' => $type->name,
                'average_profit' => round((float) ($soldByType[$type->id] ?? collect())->avg('actual_profit'), 2),
                'units' => ($soldByType[$type->id] ?? collect())->count(),
                'average_days' => round((float) ($datedByType[$type->id] ?? collect())->avg('days'), 1),
            ])->values()->all(),
        ];
    }

    private function jobRows(int $dealerId, DateRange $range): Collection
    {
        $lines = DB::table('job_cards_lines as l')->join('job_cards as owner', 'owner.id', '=', 'l.job_card_id')
            ->leftJoin('costs as c', fn ($join) => $join->on('c.id', '=', 'l.item_id')->where('l.item_type', 'cost')->where('c.dealer_id', $dealerId))
            ->where('owner.dealer_id', $dealerId)->where('owner.status', 'closed')
            ->whereBetween('owner.date', [$range->startUtc(), $range->endUtc()])
            ->selectRaw("l.job_card_id,
                SUM(CASE WHEN l.item_type = 'cost' AND c.category_key = 'service_aftersales' THEN l.qty ELSE 0 END) hours,
                SUM(CASE WHEN l.item_type = 'cost' AND c.category_key = 'service_aftersales' THEN COALESCE(l.net_amount_snapshot, l.total, 0) ELSE 0 END) labour,
                SUM(CASE WHEN l.item_type = 'cost' AND l.item_id > 0 AND l.code = 'Reconditioning' THEN COALESCE(l.net_amount_snapshot, l.total, 0) ELSE 0 END) reconditioning,
                SUM(CASE WHEN l.item_type = 'cost' AND l.code = 'Reconditioning' THEN COALESCE(l.net_amount_snapshot, l.total, 0) ELSE 0 END) pipeline_reconditioning,
                SUM(CASE WHEN l.item_type = 'part' AND l.item_id > 0 THEN COALESCE(l.net_amount_snapshot, l.total, 0) ELSE 0 END) linked_parts,
                SUM(CASE WHEN l.item_type = 'part' THEN COALESCE(l.net_amount_snapshot, l.total, 0) ELSE 0 END) parts")
            ->groupBy('l.job_card_id');

        return DB::table('job_cards as j')->leftJoinSub($lines, 'l', 'l.job_card_id', '=', 'j.id')
            ->leftJoin('job_cards_extras as e', 'e.id', '=', 'j.id')
            ->leftJoin('job_card_work_categories as wc', fn ($join) => $join->on('wc.id', '=', 'j.job_card_work_category_id')
                ->where(fn ($query) => $query->whereNull('wc.dealer_id')->orWhere('wc.dealer_id', 0)->orWhere('wc.dealer_id', $dealerId)))
            ->leftJoin('job_card_work_categories as closed', fn ($join) => $join->on('closed.id', '=', 'j.closed_work_category_id')
                ->where(fn ($query) => $query->whereNull('closed.dealer_id')->orWhere('closed.dealer_id', 0)->orWhere('closed.dealer_id', $dealerId)))
            ->where('j.dealer_id', $dealerId)->where('j.status', 'closed')->where('j.archived', false)->whereBetween('j.date', [$range->startUtc(), $range->endUtc()])
            ->select('j.id', 'j.contact_id', 'j.total', DB::raw('COALESCE(e.technician_id, 0) technician_id'))
            ->selectRaw("COALESCE(l.hours, 0) hours, COALESCE(l.labour, 0) labour, COALESCE(l.reconditioning, 0) reconditioning, COALESCE(l.parts, 0) parts,
                COALESCE(l.linked_parts, 0) linked_parts, COALESCE(l.pipeline_reconditioning, 0) pipeline_reconditioning,
                COALESCE(CASE WHEN closed.status = 'active' OR closed.dealer_id = {$dealerId} THEN closed.name END, CASE WHEN wc.status = 'active' THEN wc.name END, 'Other') category")
            ->get();
    }

    private function technicians(int $dealerId, Collection $jobs, Collection $positive, Collection $capacity, Collection $logs, float $recovery, array $service): array
    {
        $users = DB::table('users')->where('dealer_id', $dealerId)
            ->whereRaw("LOWER(TRIM(COALESCE(NULLIF(type, ''), permissions, ''))) = 'technician'")->orderBy('name')->get(['id', 'name']);
        $users->push((object) ['id' => 0, 'name' => 'Parts Only']);
        $rows = $users->map(function ($user) use ($jobs, $positive, $capacity, $logs, $recovery): array {
            $entries = $capacity->where('user_id', $user->id);
            $byType = fn (string $type): float => (float) $entries->filter(fn ($entry) => strtolower((string) (($entry->description ?? null) ?: $entry->type)) === $type)->sum(fn ($entry) => $this->duration($entry));
            $available = $byType('available');
            $holiday = $byType('holiday');
            $unavailable = $byType('unavailable');
            $assigned = $positive->filter(fn ($job) => $job->technician_id !== null && (int) $job->technician_id === (int) $user->id);
            $sold = (float) $assigned->sum('hours');
            $clocked = (float) $logs->where('user_id', $user->id)->sum(fn ($entry) => $this->duration($entry));
            $parts = (float) $assigned->sum('linked_parts');
            $partsPerHour = $this->ratio($parts, $sold);

            return $this->rounded([
                'id' => (int) $user->id, 'name' => $user->name,
                'workshop_hours' => $available, 'holiday_hours' => $holiday, 'unavailable_hours' => $unavailable,
                'hours_available' => $available - $holiday - $unavailable,
                'job_cards' => $jobs->filter(fn ($job) => $job->technician_id !== null && (int) $job->technician_id === (int) $user->id)->count(),
                'hours_clocked' => $clocked, 'hours_sold' => $sold, 'parts_sales' => $parts, 'parts_per_hour' => $partsPerHour,
                'efficiency' => $this->ratio($sold, $available, 100), 'utilisation' => $this->ratio($clocked, $available, 100),
                'productivity' => $this->ratio($sold, $clocked, 100),
                'lost_opportunity' => $unavailable * ($partsPerHour + $recovery),
                'capacity_utilisation' => $this->ratio($sold, $available - $holiday, 100),
            ]);
        })->filter(fn ($row) => $row['id'] === 0 || $row['workshop_hours'] > 0 || $row['hours_clocked'] > 0)->sortByDesc('workshop_hours')->values();
        $totals = [];
        foreach (['workshop_hours', 'holiday_hours', 'unavailable_hours', 'hours_available', 'job_cards', 'hours_clocked', 'hours_sold', 'parts_sales', 'lost_opportunity'] as $field) {
            $totals[$field] = $rows->sum($field);
        }
        $totals['capacity_utilisation'] = $this->ratio($totals['hours_sold'], $totals['workshop_hours'] - $totals['holiday_hours'], 100);
        $totals['parts_per_hour'] = $this->ratio($totals['parts_sales'], $totals['hours_sold']);
        foreach (['efficiency', 'utilisation', 'productivity'] as $field) {
            $totals[$field] = $service[$field];
        }

        return ['rows' => $rows->all(), 'totals' => $this->rounded($totals)];
    }

    private function pipelines(int $dealerId, Collection $jobs, float $totalHours, Collection $capacity, Collection $logs): array
    {
        $dealerUsers = DB::table('users')->where('dealer_id', $dealerId)->whereIn('id', $jobs->pluck('technician_id'))->whereRaw("LOWER(TRIM(COALESCE(NULLIF(type, ''), permissions, ''))) = 'technician'")->pluck('id')->push(0);
        $soldByTechnician = $jobs->groupBy('technician_id')->map->sum('hours');
        $capacityByTechnician = $capacity->groupBy('user_id')->map(fn ($entries) => $entries
            ->groupBy(fn ($entry) => strtolower((string) ($entry->description ?: $entry->type)))
            ->map(fn ($group) => $group->sum(fn ($entry) => $this->duration($entry))));
        $clockedByJob = $logs->groupBy('job_card_id')->map(fn ($group) => $group->sum(fn ($entry) => $this->duration($entry)));
        $rows = $jobs->groupBy('category')->map(function ($group, $name) use ($dealerUsers, $totalHours, $soldByTechnician, $capacityByTechnician, $clockedByJob): array {
            $assigned = $group->whereIn('technician_id', $dealerUsers);
            $sold = (float) $assigned->sum('hours');
            $available = $holiday = 0.0;
            foreach ($assigned->groupBy('technician_id') as $technicianId => $technicianJobs) {
                $total = $soldByTechnician[$technicianId];
                $share = $total > 0 ? $technicianJobs->sum('hours') / $total : 0;
                $available += $share * ($capacityByTechnician[$technicianId]['available'] ?? 0);
                $holiday += $share * ($capacityByTechnician[$technicianId]['holiday'] ?? 0);
            }

            return [
                'name' => $name, 'jobs' => $group->count(), 'hours' => $sold,
                'hours_percent' => $this->ratio($sold, $totalHours, 100),
                'labour' => (float) $assigned->sum('labour'), 'parts' => (float) $group->sum('linked_parts'),
                'reconditioning' => (float) $group->sum('pipeline_reconditioning'),
                'available' => $available, 'holiday' => $holiday,
                'clocked' => (float) $group->sum(fn ($job) => $clockedByJob[$job->id] ?? 0),
            ];
        })->values();
        $totals = [];
        foreach (['jobs', 'hours', 'hours_percent', 'labour', 'parts', 'reconditioning', 'available', 'holiday', 'clocked'] as $field) {
            $totals[$field] = $rows->sum($field);
        }
        $withRates = fn (array $row): array => $this->rounded($row + [
            'efficiency' => $this->ratio($row['hours'], $row['available'], 100),
            'utilisation' => $this->ratio($row['clocked'], $row['available'], 100),
            'productivity' => $this->ratio($row['hours'], $row['clocked'], 100),
            'capacity_utilisation' => $this->ratio($row['hours'], $row['available'] - $row['holiday'], 100),
        ]);

        return ['rows' => $rows->map($withRates)->all(), 'totals' => $withRates($totals)];
    }

    private function parts(int $dealerId, DateRange $range, Collection $jobs): array
    {
        $parts = DB::table('parts as p')->leftJoin('parts_extras as e', 'e.id', '=', 'p.id')
            ->where('p.dealer_id', $dealerId)->where('p.status', 'active')->get(['p.id', 'p.stock', 'p.last_bought', 'e.cost_price', 'e.price'])->keyBy('id');
        $jobLines = DB::table('job_cards_lines')->whereIn('job_card_id', $jobs->pluck('id'))->where('item_type', 'part')->where('item_id', '>', 0)
            ->get(['item_id as part_id', 'qty as quantity', DB::raw('COALESCE(net_amount_snapshot, total, 0) amount')]);
        $counter = DB::table('parts_sales as s')->join('parts_sales_lines as l', 'l.part_sale_id', '=', 's.id')
            ->where('s.dealer_id', $dealerId)->where('s.status', 'posted')->whereIn('s.document_type', ['invoice', 'credit_note'])
            ->whereBetween('s.document_date', [$range->from->toDateString(), $range->to->toDateString()])
            ->get(['l.part_id', DB::raw("(CASE WHEN s.document_type = 'credit_note' THEN -ABS(l.quantity) ELSE l.quantity END) quantity"),
                DB::raw("(CASE WHEN s.document_type = 'credit_note' THEN -ABS(COALESCE(l.net_amount, l.legacy_net_amount, 0)) ELSE COALESCE(l.net_amount, l.legacy_net_amount, 0) END) amount")]);
        $margin = function (Collection $lines) use ($parts): float {
            $lines = $lines->filter(fn ($line) => $parts->has($line->part_id));
            $price = $lines->sum('amount');
            $cost = $lines->sum(fn ($line) => (float) ($parts->get($line->part_id)?->cost_price ?? 0) * (float) $line->quantity);

            return $this->ratio($price - $cost, $price, 100);
        };
        $settings = Dealer::query()->findOrFail($dealerId)->parts_depreciation ?? [];
        $today = CarbonImmutable::now($range->timezone)->startOfDay();
        $stock = $parts->where('stock', '>', 0);
        $value = (float) $stock->sum(fn ($part) => (float) $part->cost_price * (float) $part->stock);
        $depreciated = (float) $stock->sum(function ($part) use ($settings, $today): float {
            if (! $part->last_bought) {
                return 0;
            }
            $days = CarbonImmutable::parse($part->last_bought, 'UTC')->setTimezone($today->timezone)->startOfDay()->diffInDays($today, true);
            $rate = 100;
            for ($period = 1; $period <= 4; $period++) {
                if ($days < (int) ($settings['Days Period '.$period] ?? 0)) {
                    $rate = (float) ($settings['Percentage Period '.$period] ?? 0);
                    break;
                }
            }

            return (float) $part->cost_price * (float) $part->stock * (1 - $rate / 100);
        });
        $jobSales = (float) $jobs->sum('parts');
        $counterSales = (float) $counter->sum('amount');

        return $this->rounded([
            'total_sales' => $jobSales + $counterSales,
            'job_card_sales' => $jobSales,
            'retail_job_card_sales' => (float) $jobs->filter(fn ($job) => (bool) $job->contact_id)->sum('parts'),
            'internal_job_card_sales' => (float) $jobs->filter(fn ($job) => ! $job->contact_id)->sum('parts'),
            'counter_sales' => $counterSales, 'per_job_card' => $this->ratio($jobSales, $jobs->count()),
            'job_card_margin' => $margin($jobLines), 'counter_margin' => $margin($counter),
            'stock_value' => $value, 'depreciated_value' => $depreciated, 'accumulated_depreciation' => $value - $depreciated,
        ]);
    }

    private function salespeople(int $dealerId, Collection $sales, array $sold): array
    {
        $users = DB::table('users')->where('dealer_id', $dealerId)
            ->whereIn(DB::raw("LOWER(TRIM(COALESCE(NULLIF(type, ''), permissions, '')))"), ['sales executive', 'sales manager', 'salesperson'])->orderBy('name')->get(['id', 'name']);
        $rows = $users->map(function ($user) use ($sales): array {
            $assigned = $sales->where('salesperson_id', $user->id);

            return [
                'id' => (int) $user->id, 'name' => $user->name, 'units' => $assigned->count(),
                'profit' => round((float) $assigned->sum('actual_profit'), 2),
                'average_profit' => round((float) $assigned->avg('actual_profit'), 2),
                'average_days' => round((float) $assigned->avg('days'), 1),
                'finance_penetration' => $this->ratio($assigned->where('finance_subsidy', '>', 0)->count(), $assigned->count(), 100),
            ];
        })->where('units', '>', 0)->values();
        $units = $rows->sum('units');
        $profit = $rows->sum('profit');

        return ['rows' => $rows->all(), 'totals' => [
            'units' => $units, 'profit' => round($profit, 2), 'average_profit' => $this->ratio($profit, $units),
            'average_days' => $sold['average_days'], 'finance_penetration' => $sold['finance_penetration'],
        ]];
    }

    private function duration(object $row): float
    {
        if (! $row->start || ! $row->end) {
            return 0;
        }

        return max(0, CarbonImmutable::parse($row->start, 'UTC')->diffInSeconds(CarbonImmutable::parse($row->end, 'UTC'))) / 3600;
    }

    private function ratio(float $numerator, float $denominator, int $scale = 1): float
    {
        return $denominator > 0 ? round($numerator / $denominator * $scale, 2) : 0;
    }

    private function rounded(array $values): array
    {
        return array_map(fn ($value) => is_float($value) ? round($value, 2) : $value, $values);
    }
}
