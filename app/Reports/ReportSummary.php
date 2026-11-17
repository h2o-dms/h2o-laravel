<?php

namespace App\Reports;

use App\Analytics\DateRange;
use App\Analytics\RetailSalesSettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use Illuminate\Support\Facades\DB;

final class ReportSummary
{
    public function build(ReportSection $section, int $dealerId, Builder|Enumerable $rows, DateRange $range, ReportRules $rules): array
    {
        return match ($section) {
            ReportSection::Stock => $this->stock($dealerId, $rows),
            ReportSection::SoldVehicles => $this->sales($dealerId, $rows),
            ReportSection::StockNumber => $this->stockNumbers($rows, $range),
            ReportSection::JobCards => $this->jobs($dealerId, $rows, $range, $rules),
            ReportSection::Parts => $this->parts($dealerId, $rows, $range, $rules),
            ReportSection::SalesDatabase, ReportSection::AfterSalesDatabase => [$this->item('contacts_selected', 'Contacts Selected', $rows instanceof Builder ? $this->query($rows)->count() : $rows->count())],
            ReportSection::Attendance => $this->attendance($dealerId, $rows, $range),
            ReportSection::Tax => $this->tax($rows),
            ReportSection::Contacts => [],
        };
    }

    private function stock(int $dealerId, Enumerable $rows): array
    {
        $types = DB::table('vehicle_types')->where('dealer_id', $dealerId)->get()->keyBy('id');
        $count = $days = $value = 0;
        foreach ($rows as $row) {
            $type = $types->get($row['_vehicle_type_id']);
            $count += (int) ($type?->include_vehicle_stock_calc ?? false);
            if ($type?->include_days_in_stock_calc) {
                $days += (float) $row['days_in_stock'];
            }
            if (! $type || $type->include_current_stock_calc) {
                foreach (['purchase_net', 'warranty_cost_net', 'administration_cost_net', 'aftersales_cost_net', 'reconditioning_cost_net', 'parts_cost_net'] as $key) {
                    $value += (float) $row[$key];
                }
            }
        }

        return [
            $this->item('vehicles_in_stock', 'Vehicles in Stock', $count),
            $this->item('days_in_stock', 'Days in Stock', $this->ratio($days, $count), 'number', 0),
            $this->item('stock_value', 'Stock Value', $value, 'money'),
        ];
    }

    private function sales(int $dealerId, Builder|Enumerable $rows): array
    {
        $types = DB::table('vehicle_types')->where('dealer_id', $dealerId)->get()->keyBy('id');
        $settings = new RetailSalesSettings($dealerId);
        if ($rows instanceof Builder) {
            $groups = $this->query($rows)->leftJoinSub($settings->excludedCosts(), 'retail_costs', 'retail_costs.vehicle_id', '=', 'report_rows.vehicle_id')
                ->selectRaw('vehicle_type_id, vehicle_type, COUNT(*) units, SUM(actual_net_profit) profit,
                    SUM(invoice_net) invoice_net, SUM(CASE WHEN finance_subsidy > 0 THEN 1 ELSE 0 END) financed,
                    SUM(finance_subsidy) subsidy, SUM(retail_costs.amount) excluded_costs')
                ->groupBy('vehicle_type_id', 'vehicle_type')->orderByRaw('MAX(sale_date) DESC, MAX(sale_id) DESC')->get();
        } else {
            $costs = $settings->excludedCosts()->whereIn('vehicle_id', $rows->pluck('vehicle_id')->all())->pluck('amount', 'vehicle_id');
            $groups = $rows->groupBy('_vehicle_type_id')->map(fn ($group) => (object) [
                'vehicle_type_id' => $group->first()['_vehicle_type_id'], 'vehicle_type' => $group->first()['vehicle_type'],
                'units' => $group->count(), 'profit' => $group->sum('actual_net_profit'),
                'invoice_net' => $group->sum('invoice_net'), 'financed' => $group->where('finance_subsidy', '>', 0)->count(),
                'subsidy' => $group->sum('finance_subsidy'), 'excluded_costs' => $group->sum(fn ($row) => (float) ($costs[$row['vehicle_id'] ?? 0] ?? 0)),
            ]);
        }
        $count = $profit = $invoice = $newUsed = $financed = $retailProfit = $retailCount = 0;
        $categories = [];
        foreach ($groups as $group) {
            $type = $types->get($group->vehicle_type_id);
            $typeName = strtolower((string) ($type?->type ?? ''));
            $profit += (float) $group->profit;
            $invoice += (float) $group->invoice_net;
            if ($type?->include_vehicle_stock_calc) {
                $count += (int) $group->units;
                $name = $group->vehicle_type ?: 'Unknown';
                $categories[$name] = ($categories[$name] ?? 0) + (int) $group->units;
            }
            if (in_array((int) $group->vehicle_type_id, $settings->categoryIds, true)) {
                $retailCount += (int) $group->units;
                $financed += (int) $group->financed;
                $retailProfit += (float) $group->profit + ($settings->includeSubsidy ? (float) $group->subsidy : 0) + (float) $group->excluded_costs;
            }
            if (in_array($typeName, ['new vehicle', 'new', 'used vehicle', 'used', 'used retail'], true)) {
                $newUsed += (int) $group->units;
            }
        }
        $cards = [$this->item('vehicles_sold', 'Vehicles Sold', $count)];
        foreach ($categories as $name => $units) {
            $cards[] = $this->item('vehicle_type_'.sha1($name), $name, $units);
        }
        $cards[] = [...$this->item('actual_net_profit', 'Actual Net Profit', $profit, 'money'), 'percentage' => round($this->ratio($profit, $invoice) * 100, 2)];
        $cards[] = $this->item('average_net_profit', 'Average Net Profit', $this->ratio($profit, $newUsed), 'money');
        $cards[] = $this->item('finance_penetration', 'Finance Penetration', $this->ratio($financed, $retailCount) * 100, 'percentage');
        $cards[] = $this->item('retail_average_net_profit', 'Retail Average Net Profit', $this->ratio($retailProfit, $retailCount), 'money');

        return $cards;
    }

    private function stockNumbers(Builder|Collection $rows, DateRange $range): array
    {
        $start = $range->startUtc();
        $end = $range->endUtc();
        if ($rows instanceof Builder) {
            $from = DB::getPdo()->quote($start->format('Y-m-d H:i:s'));
            $to = DB::getPdo()->quote($end->format('Y-m-d H:i:s.u'));
            $purchase = DB::connection()->getDriverName() === 'sqlite' ? 'datetime(date_purchased)' : 'date_purchased';
            $soldSql = "COALESCE(sale_date IS NOT NULL AND sale_date <= {$to} AND _sale_status IN ('sold', 'credited'), 0)";
            $totals = $this->query($rows)->selectRaw("SUM(CASE WHEN {$purchase} < {$from} AND (NOT ({$soldSql}) OR sale_date >= {$from}) THEN 1 ELSE 0 END) opening,
                SUM(CASE WHEN NOT ({$soldSql}) THEN 1 ELSE 0 END) closing,
                SUM(CASE WHEN NOT ({$soldSql}) AND _vehicle_status IN ('booked', 'awaiting invoice', 'awaiting approval') THEN 1 ELSE 0 END) awaiting,
                SUM(CASE WHEN {$soldSql} AND sale_date >= {$from} THEN 1 ELSE 0 END) sold,
                SUM(CASE WHEN {$purchase} BETWEEN {$from} AND {$to} THEN 1 ELSE 0 END) purchased")->first();
        } else {
            $bought = fn (array $row): bool => filled($row['date_purchased']) && Carbon::parse($row['date_purchased'])->betweenIncluded($start, $end);
            $sold = fn (array $row): bool => filled($row['sale_date']) && Carbon::parse($row['sale_date'])->lte($end) && in_array($row['_sale_status'] ?? '', ['sold', 'credited'], true);
            $opening = $rows->filter(fn (array $row): bool => filled($row['date_purchased']) && Carbon::parse($row['date_purchased'])->lt($start) && (! $sold($row) || Carbon::parse($row['sale_date'])->gte($start)));
            $closing = $rows->reject($sold);
            $totals = (object) ['opening' => $opening->count(), 'closing' => $closing->count(),
                'awaiting' => $closing->filter(fn (array $row): bool => in_array($row['_vehicle_status'] ?? '', ['booked', 'awaiting invoice', 'awaiting approval'], true))->count(),
                'sold' => $rows->filter(fn (array $row): bool => $sold($row) && Carbon::parse($row['sale_date'])->gte($start))->count(),
                'purchased' => $rows->filter($bought)->count()];
        }

        return [
            $this->item('opening_stock', 'Opening Stock', (int) $totals->opening),
            $this->item('closing_stock', 'Current & Closing Stock Units', (int) $totals->closing),
            $this->item('awaiting_invoice', 'Awaiting Invoice', (int) $totals->awaiting),
            $this->item('sold_stock', 'Sold Stock', (int) $totals->sold),
            $this->item('vehicles_purchased', 'Vehicles Purchased During This Period', (int) $totals->purchased),
        ];
    }

    private function jobs(int $dealerId, Builder|Collection $rows, DateRange $range, ReportRules $rules): array
    {
        $technicians = collect($rules->values('Technician'))->filter(fn (mixed $id): bool => is_numeric($id))->map(fn (mixed $id): int => (int) $id);
        $capacity = DB::table('target_hours')->where('dealer_id', $dealerId)->whereBetween('start', [$range->startUtc(), $range->endUtc()])
            ->when($technicians->isNotEmpty(), fn ($query) => $query->whereIn('user_id', $technicians))
            ->selectRaw('type, SUM('.ReportSql::hours('start', 'end', $range).') hours')->groupBy('type')->pluck('hours', 'type');
        $available = (float) $capacity->get('Available', 0);
        $holiday = (float) $capacity->get('Holiday', 0);
        $unavailable = (float) $capacity->get('Unavailable', 0);
        $ids = $rows instanceof Builder ? $this->query($rows)->select('record_id') : $rows->pluck('record_id');
        $clocked = DB::table('schedule_time_logs')->whereIn('job_card_id', $ids)->whereNotNull('end')
            ->whereBetween('start', [$range->startUtc(), $range->endUtc()])
            ->when($technicians->isNotEmpty(), fn ($query) => $query->whereIn('user_id', $technicians))->sum(DB::raw(ReportSql::hours('start', 'end', $range)));
        $categoryNames = ['Internal Work', 'Manufacturer Warranty', '3rd Party Warranty', 'Internal Warranty', 'Retail Work'];
        if ($rows instanceof Builder) {
            $aggregate = $this->query($rows)->selectRaw('COUNT(*) units, SUM(aftersales_hours) sold, SUM(parts_net) parts, SUM(aftersales_labour) labour');
            foreach ($categoryNames as $index => $name) {
                $aggregate->selectRaw("SUM(CASE WHEN work_category = ? THEN aftersales_hours ELSE 0 END) category_{$index}", [$name]);
            }
            $totals = $aggregate->first();
            $categories = collect($categoryNames)->mapWithKeys(fn ($name, $index) => [$name => $totals->{'category_'.$index}]);
        } else {
            $totals = (object) ['units' => $rows->count(), 'sold' => $rows->sum('aftersales_hours'), 'parts' => $rows->sum('parts_net'), 'labour' => $rows->sum('aftersales_labour')];
            $categories = $rows->groupBy('work_category')->map(fn ($group) => $group->sum('aftersales_hours'));
        }
        $sold = (float) $totals->sold;
        $parts = (float) $totals->parts;
        $cards = [
            $this->item('workshop_hours_open', 'Workshop Hours Open', $this->workshopOpen($dealerId, $range), 'hours'),
            $this->item('hours_available', 'Technician Hours Available', $available, 'hours'),
            $this->item('hours_clocked', 'Technician Hours Clocked', $clocked, 'hours'),
            $this->item('hours_sold', 'Hours Sold', $sold, 'hours'),
            $this->item('recovery_rate', 'Recovery Rate', $this->ratio((float) $totals->labour, $sold), 'money'),
            $this->item('unavailable', 'Unavailable', $unavailable, 'hours'),
            $this->item('holidays', 'Holidays', $holiday, 'hours'),
            $this->item('efficiency', 'Workshop Efficiency', $this->ratio($sold, $available) * 100, 'percentage', 0),
            $this->item('productivity', 'Workshop Productivity', $this->ratio($sold, (float) $clocked) * 100, 'percentage', 0),
            $this->item('utilisation', 'Workshop Utilisation', $this->ratio((float) $clocked, $available) * 100, 'percentage', 0),
        ];
        foreach ($categoryNames as $name) {
            $cards[] = $this->item('work_'.sha1($name), $name, $this->ratio((float) $categories->get($name, 0), $sold) * 100, 'percentage');
        }

        return [...$cards,
            $this->item('job_cards_closed', 'Jobcards Closed', (int) $totals->units),
            $this->item('parts_sold', 'Parts Sold', $parts, 'money'),
            $this->item('parts_per_job', 'Parts Sold per Jobcard', $this->ratio($parts, (int) $totals->units), 'money'),
            $this->item('parts_per_hour', 'Parts Sold per Hour', $this->ratio($parts, $sold), 'money'),
        ];
    }

    private function parts(int $dealerId, Builder|Collection $rows, DateRange $range, ReportRules $rules): array
    {
        if (collect($rules->values(['Status parts', 'parts_mode']))->contains(fn (mixed $mode): bool => strtolower((string) $mode) === 'current stock')) {
            if ($rows instanceof Builder) {
                $totals = $this->query($rows)->selectRaw('COUNT(*) units, SUM(CASE WHEN stock > 0 THEN stock * cost_price ELSE 0 END) value')->first();
                $value = (float) $totals->value;
                $count = (int) $totals->units;
                $settings = json_decode((string) DB::table('dealers')->where('id', $dealerId)->value('parts_depreciation'), true) ?: [];
                $depreciated = $this->query($rows)->select(['last_purchase', 'stock', 'cost_price'])->orderBy('part_id')->lazy(500)->sum(
                    fn (object $row): float => ReportSql::partDepreciation($settings, $row->last_purchase, (float) $row->stock, (float) $row->cost_price)[1],
                );
            } else {
                $value = (float) $rows->sum(fn (array $row): float => max(0, (float) $row['stock']) * (float) $row['cost_price']);
                $depreciated = (float) $rows->sum('depreciation_cost');
                $count = $rows->count();
            }

            return [
                $this->item('stock_value', 'Current Stock Value', $value, 'money'),
                $this->item('parts_in_stock', 'Parts in Stock', $count),
                $this->item('depreciated_value', 'Depreciated Parts Value', $depreciated, 'money'),
                $this->item('accumulated_depreciation', 'Accumulated Depreciation Value', $value - $depreciated, 'money'),
            ];
        }
        if ($rows instanceof Builder) {
            $totals = $this->query($rows)->selectRaw('SUM(retail_sold_value) retail, SUM(internal_sold_value) internal, SUM(counter_sold_value) counter,
                SUM((retail_sold_quantity + internal_sold_quantity) * cost_price) job_cost, SUM(counter_sold_quantity * cost_price) counter_cost')->first();
            $retail = (float) $totals->retail;
            $internal = (float) $totals->internal;
            $counter = (float) $totals->counter;
            $jobCost = (float) $totals->job_cost;
            $counterCost = (float) $totals->counter_cost;
        } else {
            $retail = (float) $rows->sum('retail_sold_value');
            $internal = (float) $rows->sum('internal_sold_value');
            $counter = (float) $rows->sum('counter_sold_value');
            $jobCost = (float) $rows->sum(fn (array $row): float => ((float) $row['retail_sold_quantity'] + (float) $row['internal_sold_quantity']) * (float) $row['cost_price']);
            $counterCost = (float) $rows->sum(fn (array $row): float => (float) $row['counter_sold_quantity'] * (float) $row['cost_price']);
        }
        $ids = $rows instanceof Builder ? $this->query($rows)->select('part_id') : $rows->pluck('part_id');
        $jobs = DB::table('job_cards as j')->join('job_cards_lines as l', 'l.job_card_id', '=', 'j.id')
            ->where('j.dealer_id', $dealerId)->where('j.status', 'closed')->where('j.archived', false)->where('l.item_type', 'part')->whereIn('l.item_id', $ids)
            ->whereBetween(DB::raw('COALESCE(j.closure_document_date, DATE(j.date))'), [$range->from->toDateString(), $range->to->toDateString()]);
        $modes = collect($rules->values(['Status parts', 'parts_mode']))->map(fn (mixed $value): string => strtolower((string) $value));
        if ($modes->isNotEmpty()) {
            $jobs->where(function ($query) use ($modes): void {
                $query->whereRaw('1 = 0');
                if ($modes->contains('job card sold parts - retail')) {
                    $query->orWhere('j.contact_id', '>', 0);
                }
                if ($modes->contains('job card sold parts - internal')) {
                    $query->orWhere(fn ($query) => $query->whereNull('j.contact_id')->orWhere('j.contact_id', 0));
                }
            });
        }
        $pipelines = collect($rules->values('Closed Pipeline'))->filter(fn (mixed $id): bool => is_numeric($id));
        $count = $jobs->when($pipelines->isNotEmpty(), fn ($query) => $query->whereIn('j.job_card_work_category_id', $pipelines))->distinct()->count('j.id');

        return [
            $this->item('total_part_sales', 'Total Part Sales', $retail + $internal + $counter, 'money'),
            $this->item('job_card_parts', 'Total Parts Sold on Job Cards', $retail + $internal, 'money'),
            $this->item('retail_parts', 'Job Card parts Sold - Retail', $retail, 'money'),
            $this->item('internal_parts', 'Job Card parts Sold - Internal', $internal, 'money'),
            $this->item('parts_per_job', 'Parts Sold per Job Card', $this->ratio($retail + $internal, $count), 'money'),
            $this->item('counter_parts', 'Parts Sold Over Counter', $counter, 'money'),
            $this->item('parts_profit', 'Parts Profit', $retail + $internal + $counter - $jobCost - $counterCost, 'money'),
            $this->item('job_card_margin', 'Job Card Parts Margin', $this->ratio($retail + $internal - $jobCost, $retail + $internal) * 100, 'percentage'),
            $this->item('counter_margin', 'Counter Parts Margin', $this->ratio($counter - $counterCost, $counter) * 100, 'percentage'),
        ];
    }

    private function attendance(int $dealerId, Builder|Collection $rows, DateRange $range): array
    {
        if ($rows instanceof Builder) {
            $fields = ['hours_attended', 'hours_clocked', 'hours_sold', 'holiday_hours', '_labour_net', 'idle_time', 'opportunity_lost'];
            $rows = collect([(array) $this->query($rows)->selectRaw(implode(', ', array_map(fn ($field) => "SUM({$field}) {$field}", $fields)))->first()]);
        }
        $attended = (float) $rows->sum('hours_attended');
        $clocked = (float) $rows->sum('hours_clocked');
        $sold = (float) $rows->sum('hours_sold');
        $holiday = (float) $rows->sum('holiday_hours');

        return [
            $this->item('hours_attended', 'Hours Attended', $attended, 'hours'),
            $this->item('hours_clocked', 'Hours Clocked', $clocked, 'hours'),
            $this->item('hours_sold', 'Hours Sold', $sold, 'hours'),
            $this->item('productivity', 'Productivity', $this->ratio($sold, $clocked) * 100, 'percentage'),
            $this->item('efficiency', 'Efficiency', $this->ratio($sold, $attended) * 100, 'percentage'),
            $this->item('utilisation', 'Utilisation', $this->ratio($clocked, $attended) * 100, 'percentage'),
            $this->item('capacity', 'Capacity Utilisation', $this->ratio($sold, $attended - $holiday) * 100, 'percentage'),
            $this->item('workshop_hours_open', 'Workshop Open', $this->workshopOpen($dealerId, $range), 'hours'),
            $this->item('recovery_rate', 'Recovery Rate', $this->ratio((float) $rows->sum('_labour_net'), $sold), 'money'),
            $this->item('idle_time', 'Total Idle Time', $rows->sum('idle_time'), 'hours'),
            $this->item('opportunity_lost', 'Total Lost Opportunity', $rows->sum('opportunity_lost'), 'money'),
        ];
    }

    private function tax(Builder|Collection $rows): array
    {
        if ($rows instanceof Builder) {
            $totals = $this->query($rows)->where('included_in_tax_report', true)->selectRaw('SUM(vat_amount) vat,
                SUM(CASE WHEN vat_amount > 0 THEN vat_amount ELSE 0 END) payable, SUM(CASE WHEN vat_amount < 0 THEN vat_amount ELSE 0 END) credits')->first();
        } else {
            $included = $rows->filter(fn (array $row): bool => (bool) ($row['included_in_tax_report'] ?? true));
            $totals = (object) ['vat' => $included->sum('vat_amount'), 'payable' => $included->where('vat_amount', '>', 0)->sum('vat_amount'), 'credits' => $included->where('vat_amount', '<', 0)->sum('vat_amount')];
        }

        return [
            $this->item('vat_to_pay', 'Total Tax to Pay', (float) $totals->payable, 'money'),
            $this->item('vat_credits', 'Total Tax Credits', (float) $totals->credits, 'money'),
            $this->item('vat_due', 'Liability', (float) $totals->vat, 'money'),
        ];
    }

    private function workshopOpen(int $dealerId, DateRange $range): float
    {
        $openingTimes = DB::table('opening_times')->where('dealer_id', $dealerId)->where('type', 'open')->where('status', 'active');
        $changes = DB::table('dealer_lift_history')->where('dealer_id', $dealerId)
            ->where('effective_from', '<=', $range->to->toDateString())
            ->orderBy('effective_from')->get(['effective_from', 'lift_count']);
        $liftCount = (int) DB::table('dealers')->where('id', $dealerId)->value('lifts');
        $start = $range->from;
        $capacity = 0.0;

        foreach ($changes as $change) {
            $effectiveFrom = CarbonImmutable::parse($change->effective_from, $range->timezone)->startOfDay();
            if ($effectiveFrom->greaterThan($start)) {
                $capacity += $liftCount * $this->openingHours($openingTimes, new DateRange($start, $effectiveFrom, $range->timezone));
                $start = $effectiveFrom;
            }
            $liftCount = (int) $change->lift_count;
        }

        return $capacity + $liftCount * $this->openingHours($openingTimes, new DateRange($start, $range->to, $range->timezone));
    }

    private function openingHours(Builder $openingTimes, DateRange $range): float
    {
        return (float) (clone $openingTimes)
            ->where('start', '<=', $range->endUtc())->where('end', '>', $range->startUtc())
            ->sum(DB::raw(ReportSql::hours('start', 'end', $range)));
    }

    private function query(Builder $rows): Builder
    {
        return DB::query()->fromSub((clone $rows)->reorder(), 'report_rows');
    }

    private function ratio(float $amount, float $denominator): float
    {
        return $denominator > 0 ? $amount / $denominator : 0;
    }

    private function item(string $key, string $label, float|int $value, string $type = 'number', int $decimals = 2): array
    {
        return ['key' => $key, 'label' => $label, 'value' => round($value, $decimals), 'type' => $type];
    }
}
