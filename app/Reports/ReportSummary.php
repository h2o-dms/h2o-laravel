<?php

namespace App\Reports;

use App\Analytics\DateRange;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The legacy report cards, calculated before pagination and column selection. */
final class ReportSummary
{
    public function build(ReportSection $section, int $dealerId, Collection $rows, DateRange $range, ReportRules $rules): array
    {
        return match ($section) {
            ReportSection::Stock => $this->stock($dealerId, $rows),
            ReportSection::SoldVehicles => $this->sales($dealerId, $rows),
            ReportSection::StockNumber => $this->stockNumbers($rows, $range),
            ReportSection::JobCards => $this->jobs($dealerId, $rows, $range, $rules),
            ReportSection::Parts => $this->parts($dealerId, $rows, $range, $rules),
            ReportSection::SalesDatabase, ReportSection::AfterSalesDatabase => [$this->item('contacts_selected', 'Contacts Selected', $rows->count())],
            ReportSection::Attendance => $this->attendance($dealerId, $rows, $range),
            ReportSection::Tax => $this->tax($rows),
            ReportSection::Contacts => [],
        };
    }

    private function stock(int $dealerId, Collection $rows): array
    {
        $types = DB::table('vehicle_types')->where('dealer_id', $dealerId)->get()->keyBy('id');
        $counted = $rows->filter(fn (array $row): bool => (bool) ($types->get($row['_vehicle_type_id'])?->include_vehicle_stock_calc ?? false));
        $stock = $rows->filter(fn (array $row): bool => (bool) ($types->get($row['_vehicle_type_id'])?->include_current_stock_calc ?? false));
        $days = $rows->filter(fn (array $row): bool => (bool) ($types->get($row['_vehicle_type_id'])?->include_days_in_stock_calc ?? false));

        return [
            $this->item('vehicles_in_stock', 'Vehicles in Stock', $counted->count()),
            $this->item('days_in_stock', 'Days in Stock', $this->ratio((float) $days->sum('days_in_stock'), $counted->count()), 'number', 0),
            $this->item('stock_value', 'Stock Value', $stock->sum(fn (array $row): float => (float) $row['purchase_net']
                + (float) $row['warranty_cost_net'] + (float) $row['administration_cost_net']
                + (float) $row['aftersales_cost_net'] + (float) $row['reconditioning_cost_net'] + (float) $row['parts_cost_net']), 'money'),
        ];
    }

    private function sales(int $dealerId, Collection $rows): array
    {
        $types = DB::table('vehicle_types')->where('dealer_id', $dealerId)->get()->keyBy('id');
        $counted = $rows->filter(fn (array $row): bool => (bool) ($types->get($row['_vehicle_type_id'])?->include_vehicle_stock_calc ?? false));
        $retail = $rows->filter(fn (array $row): bool => (bool) ($types->get($row['_vehicle_type_id'])?->include_retail_average_calc ?? false));
        $newUsed = $rows->filter(fn (array $row): bool => in_array(strtolower((string) ($types->get($row['_vehicle_type_id'])?->type ?? '')), ['new vehicle', 'new', 'used vehicle', 'used', 'used retail'], true));
        $financeBase = $rows->filter(fn (array $row): bool => in_array(strtolower((string) ($types->get($row['_vehicle_type_id'])?->type ?? '')), ['new vehicle', 'new', 'used vehicle', 'used'], true));
        $profit = (float) $rows->sum('actual_net_profit');
        $cards = [$this->item('vehicles_sold', 'Vehicles Sold', $counted->count())];
        foreach ($counted->groupBy(fn (array $row): string => $row['vehicle_type'] ?: 'Unknown') as $name => $group) {
            $cards[] = $this->item('vehicle_type_'.sha1($name), $name, $group->count());
        }
        $cards[] = [...$this->item('actual_net_profit', 'Actual Net Profit', $profit, 'money'), 'percentage' => round($this->ratio($profit, (float) $rows->sum('invoice_net')) * 100, 2)];
        $cards[] = $this->item('average_net_profit', 'Average Net Profit', $this->ratio($profit, $newUsed->count()), 'money');
        $cards[] = $this->item('finance_penetration', 'Finance Penetration', $this->ratio($rows->where('finance_subsidy', '>', 0)->count(), $financeBase->count()) * 100, 'percentage');
        $cards[] = $this->item('retail_average_net_profit', 'Retail Average Net Profit', $this->ratio((float) $retail->sum('actual_net_profit'), $retail->count()), 'money');

        return $cards;
    }

    private function stockNumbers(Collection $rows, DateRange $range): array
    {
        $start = $range->startUtc();
        $end = $range->endUtc();
        $bought = fn (array $row): bool => filled($row['date_purchased']) && Carbon::parse($row['date_purchased'])->betweenIncluded($start, $end);
        $sold = fn (array $row): bool => filled($row['sale_date']) && Carbon::parse($row['sale_date'])->lte($end) && in_array($row['_sale_status'] ?? '', ['sold', 'credited'], true);
        $opening = $rows->filter(fn (array $row): bool => filled($row['date_purchased']) && Carbon::parse($row['date_purchased'])->lt($start) && (! $sold($row) || Carbon::parse($row['sale_date'])->gte($start)));
        $closing = $rows->reject($sold);

        return [
            $this->item('opening_stock', 'Opening Stock', $opening->count()),
            $this->item('closing_stock', 'Current & Closing Stock Units', $closing->count()),
            $this->item('awaiting_invoice', 'Awaiting Invoice', $closing->filter(fn (array $row): bool => in_array($row['_vehicle_status'] ?? '', ['booked', 'awaiting invoice', 'awaiting approval'], true))->count()),
            $this->item('sold_stock', 'Sold Stock', $rows->filter(fn (array $row): bool => $sold($row) && Carbon::parse($row['sale_date'])->gte($start))->count()),
            $this->item('vehicles_purchased', 'Vehicles Purchased During This Period', $rows->filter($bought)->count()),
        ];
    }

    private function jobs(int $dealerId, Collection $rows, DateRange $range, ReportRules $rules): array
    {
        $technicians = collect($rules->values('Technician'))->filter(fn (mixed $id): bool => is_numeric($id))->map(fn (mixed $id): int => (int) $id);
        $capacity = DB::table('target_hours')->where('dealer_id', $dealerId)->whereBetween('start', [$range->startUtc(), $range->endUtc()])
            ->when($technicians->isNotEmpty(), fn ($query) => $query->whereIn('user_id', $technicians))->get();
        $duration = fn (object $entry): float => $this->duration($entry, $range);
        $available = (float) $capacity->where('type', 'Available')->sum($duration);
        $holiday = (float) $capacity->where('type', 'Holiday')->sum($duration);
        $unavailable = (float) $capacity->where('type', 'Unavailable')->sum($duration);
        $clocked = DB::table('schedule_time_logs')->whereIn('job_card_id', $rows->pluck('record_id'))->whereNotNull('end')
            ->whereBetween('start', [$range->startUtc(), $range->endUtc()])
            ->when($technicians->isNotEmpty(), fn ($query) => $query->whereIn('user_id', $technicians))->get()->sum($duration);
        $sold = (float) $rows->sum('aftersales_hours');
        $parts = (float) $rows->sum('parts_net');
        $cards = [
            $this->item('workshop_hours_open', 'Workshop Hours Open', $this->workshopOpen($dealerId, $range), 'hours'),
            $this->item('hours_available', 'Technician Hours Available', $available, 'hours'),
            $this->item('hours_clocked', 'Technician Hours Clocked', $clocked, 'hours'),
            $this->item('hours_sold', 'Hours Sold', $sold, 'hours'),
            $this->item('recovery_rate', 'Recovery Rate', $this->ratio((float) $rows->sum('aftersales_labour'), $sold), 'money'),
            $this->item('unavailable', 'Unavailable', $unavailable, 'hours'),
            $this->item('holidays', 'Holidays', $holiday, 'hours'),
            $this->item('efficiency', 'Workshop Efficiency', $this->ratio($sold, $available) * 100, 'percentage'),
            $this->item('productivity', 'Workshop Productivity', $this->ratio($sold, (float) $clocked) * 100, 'percentage'),
            $this->item('utilisation', 'Workshop Utilisation', $this->ratio((float) $clocked, $available) * 100, 'percentage'),
        ];
        foreach (['Internal Work', 'Manufacturer Warranty', '3rd Party Warranty', 'Internal Warranty', 'Retail Work'] as $name) {
            $cards[] = $this->item('work_'.sha1($name), $name, $this->ratio((float) $rows->where('work_category', $name)->sum('aftersales_hours'), $sold) * 100, 'percentage');
        }

        return [...$cards,
            $this->item('job_cards_closed', 'Jobcards Closed', $rows->where('job_status', 'closed')->count()),
            $this->item('parts_sold', 'Parts Sold', $parts, 'money'),
            $this->item('parts_per_job', 'Parts Sold per Jobcard', $this->ratio($parts, $rows->count()), 'money'),
            $this->item('parts_per_hour', 'Parts Sold per Hour', $this->ratio($parts, $sold), 'money'),
        ];
    }

    private function parts(int $dealerId, Collection $rows, DateRange $range, ReportRules $rules): array
    {
        if (collect($rules->values('Status parts'))->contains(fn (mixed $mode): bool => strtolower((string) $mode) === 'current stock')) {
            $value = (float) $rows->sum(fn (array $row): float => max(0, (float) $row['stock']) * (float) $row['cost_price']);
            $depreciated = (float) $rows->sum('depreciation_cost');

            return [
                $this->item('stock_value', 'Current Stock Value', $value, 'money'),
                $this->item('parts_in_stock', 'Parts in Stock', $rows->count()),
                $this->item('depreciated_value', 'Depreciated Parts Value', $depreciated, 'money'),
                $this->item('accumulated_depreciation', 'Accumulated Depreciation Value', $value - $depreciated, 'money'),
            ];
        }
        $retail = (float) $rows->sum('retail_sold_value');
        $internal = (float) $rows->sum('internal_sold_value');
        $counter = (float) $rows->sum('counter_sold_value');
        $jobCost = (float) $rows->sum(fn (array $row): float => ((float) $row['retail_sold_quantity'] + (float) $row['internal_sold_quantity']) * (float) $row['cost_price']);
        $counterCost = (float) $rows->sum(fn (array $row): float => (float) $row['counter_sold_quantity'] * (float) $row['cost_price']);
        $jobs = DB::table('job_cards as j')->join('job_cards_lines as l', 'l.job_card_id', '=', 'j.id')
            ->where('j.dealer_id', $dealerId)->where('j.status', 'closed')->where('l.item_type', 'part')->whereIn('l.item_id', $rows->pluck('part_id'))
            ->whereBetween(DB::raw('COALESCE(j.closure_document_date, DATE(j.date))'), [$range->from->toDateString(), $range->to->toDateString()]);
        $modes = collect($rules->values('Status parts'))->map(fn (mixed $value): string => strtolower((string) $value));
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

    private function attendance(int $dealerId, Collection $rows, DateRange $range): array
    {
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

    private function tax(Collection $rows): array
    {
        $included = $rows->filter(fn (array $row): bool => (bool) ($row['included_in_tax_report'] ?? true));
        $vat = (float) $included->sum('vat_amount');

        return [
            $this->item('vat_to_pay', 'Total Tax to Pay', $included->where('vat_amount', '>', 0)->sum('vat_amount'), 'money'),
            $this->item('vat_credits', 'Total Tax Credits', $included->where('vat_amount', '<', 0)->sum('vat_amount'), 'money'),
            $this->item('vat_due', 'Liability', $vat, 'money'),
        ];
    }

    private function workshopOpen(int $dealerId, DateRange $range): float
    {
        $hours = DB::table('opening_times')->where('dealer_id', $dealerId)->where('type', 'open')->where('status', 'active')
            ->whereBetween('start', [$range->startUtc(), $range->endUtc()])->get();

        return (float) $hours->sum(fn (object $entry): float => $this->duration($entry, $range)) * (int) DB::table('dealers')->where('id', $dealerId)->value('lifts');
    }

    private function duration(object $entry, DateRange $range): float
    {
        if (! $entry->start || ! $entry->end) {
            return 0;
        }
        $start = Carbon::parse($entry->start)->max($range->startUtc());
        $end = Carbon::parse($entry->end)->min($range->endUtc());

        return $end->gt($start) ? $start->diffInSeconds($end) / 3600 : 0;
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
