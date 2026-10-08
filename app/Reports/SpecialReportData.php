<?php

namespace App\Reports;

use App\Analytics\DateRange;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class SpecialReportData
{
    /** @return Collection<int, array<string, mixed>> */
    public function attendance(int $dealerId, DateRange $range, ReportRules $rules): Collection
    {
        $selectedTechnicians = collect($rules->values('Technician'));
        $users = DB::table('users')->where('dealer_id', $dealerId)->where('status', 'active')
            ->where(function (Builder $query): void {
                $query->whereRaw("LOWER(TRIM(COALESCE(type, ''))) = ?", ['technician'])
                    ->orWhereRaw("LOWER(TRIM(COALESCE(permissions, ''))) = ?", ['technician']);
            })
            ->when($selectedTechnicians->isNotEmpty(), function (Builder $query) use ($selectedTechnicians): void {
                $ids = $selectedTechnicians->filter(fn (mixed $value): bool => is_numeric($value))->map(fn (mixed $value): int => (int) $value);
                $names = $selectedTechnicians->reject(fn (mixed $value): bool => is_numeric($value))->map(fn (mixed $value): string => (string) $value);
                $query->where(function (Builder $query) use ($ids, $names): void {
                    if ($ids->isNotEmpty()) {
                        $query->whereIn('id', $ids);
                    }
                    if ($names->isNotEmpty()) {
                        $ids->isEmpty() ? $query->whereIn('name', $names) : $query->orWhereIn('name', $names);
                    }
                });
            })->orderBy('name')->get(['id', 'name']);

        if ($users->isEmpty()) {
            return collect();
        }

        $ids = $users->pluck('id');
        $capacity = DB::table('target_hours')->where('dealer_id', $dealerId)->whereIn('user_id', $ids)
            ->where('end', '>=', $range->startUtc())->where('start', '<=', $range->endUtc())
            ->get()->groupBy('user_id');

        $jobsQuery = DB::table('job_cards as j')->join('job_cards_extras as je', 'je.id', '=', 'j.id')
            ->leftJoin('job_card_work_categories as wc', 'wc.id', '=', 'j.job_card_work_category_id')
            ->where('j.dealer_id', $dealerId)->whereNotNull('je.technician_id')->whereIn('je.technician_id', $ids)
            ->whereBetween('j.date', [$range->startUtc(), $range->endUtc()]);
        $statuses = collect($rules->values('Job Status'))->map(fn (mixed $value): string => strtolower(trim((string) $value)))->filter();
        $jobsQuery->whereIn('j.status', $statuses->isEmpty() ? ['closed'] : $statuses->all());
        $pipelines = collect($rules->values('Closed Pipeline'));
        if ($pipelines->isNotEmpty()) {
            $pipelineIds = $pipelines->filter(fn (mixed $value): bool => is_numeric($value))->map(fn (mixed $value): int => (int) $value);
            $pipelineNames = $pipelines->reject(fn (mixed $value): bool => is_numeric($value))->map(fn (mixed $value): string => (string) $value);
            $jobsQuery->where(function (Builder $query) use ($pipelineIds, $pipelineNames): void {
                if ($pipelineIds->isNotEmpty()) {
                    $query->whereIn('j.job_card_work_category_id', $pipelineIds);
                }
                if ($pipelineNames->isNotEmpty()) {
                    $pipelineIds->isEmpty() ? $query->whereIn('wc.name', $pipelineNames) : $query->orWhereIn('wc.name', $pipelineNames);
                }
            });
        }
        $jobs = $jobsQuery->get(['j.id', 'je.technician_id']);
        $jobIds = $jobs->pluck('id');

        $clocked = DB::table('schedule_time_logs')->whereIn('user_id', $ids)->whereNotNull('end')
            ->where('end', '>=', $range->startUtc())->where('start', '<=', $range->endUtc())
            ->when($jobIds->isNotEmpty(), fn (Builder $query) => $query->whereIn('job_card_id', $jobIds))
            ->when($jobIds->isEmpty(), fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->get()->groupBy('user_id');

        $lineTotals = $jobIds->isEmpty() ? collect() : DB::table('job_cards_lines as line')
            ->leftJoin('costs as cost', function ($join) use ($dealerId): void {
                $join->on('cost.id', '=', 'line.item_id')->where('cost.dealer_id', '=', $dealerId);
            })
            ->whereIn('line.job_card_id', $jobIds)
            ->selectRaw("line.job_card_id,
                SUM(CASE WHEN line.item_type = 'cost' AND cost.category_key = 'service_aftersales' THEN line.qty ELSE 0 END) hours_sold,
                SUM(CASE WHEN line.item_type = 'cost' AND cost.category_key = 'service_aftersales' THEN COALESCE(line.net_amount_snapshot, line.total, 0) ELSE 0 END) labour_net,
                SUM(CASE WHEN line.item_type = 'part' THEN COALESCE(line.net_amount_snapshot, line.total, 0) ELSE 0 END) parts_net")
            ->groupBy('line.job_card_id')->get()->keyBy('job_card_id');

        $jobsByTechnician = $jobs->groupBy('technician_id');
        $totalsByTechnician = $ids->mapWithKeys(function (mixed $userId) use ($jobsByTechnician, $lineTotals): array {
            $assigned = $jobsByTechnician->get($userId, collect());

            return [(int) $userId => [
                'job_count' => $assigned->count(),
                'hours_sold' => (float) $assigned->sum(fn (object $job): float => (float) ($lineTotals->get($job->id)?->hours_sold ?? 0)),
                'labour_net' => (float) $assigned->sum(fn (object $job): float => (float) ($lineTotals->get($job->id)?->labour_net ?? 0)),
                'parts_net' => (float) $assigned->sum(fn (object $job): float => (float) ($lineTotals->get($job->id)?->parts_net ?? 0)),
            ]];
        });
        $totalHoursSold = (float) $totalsByTechnician->sum('hours_sold');
        $recoveryRate = $totalHoursSold > 0 ? (float) $totalsByTechnician->sum('labour_net') / $totalHoursSold : 0.0;

        return $users->map(function (object $user) use ($capacity, $clocked, $totalsByTechnician, $range, $recoveryRate): array {
            $duration = fn (object $entry): float => $this->durationInRange($entry->start, $entry->end, $range);
            $targetRows = $capacity->get($user->id, collect());
            $hoursAttended = (float) $targetRows->where('type', 'Available')->sum($duration);
            $holiday = (float) $targetRows->where('type', 'Holiday')->sum($duration);
            $unavailable = (float) $targetRows->where('type', 'Unavailable')->sum($duration);
            $clockedHours = (float) $clocked->get($user->id, collect())->sum($duration);
            $totals = $totalsByTechnician->get((int) $user->id, [
                'job_count' => 0, 'hours_sold' => 0.0, 'labour_net' => 0.0, 'parts_net' => 0.0,
            ]);
            $hoursSold = (float) $totals['hours_sold'];
            $parts = (float) $totals['parts_net'];
            $partsPerHour = $clockedHours > 0 ? $parts / $clockedHours : 0.0;

            return [
                'technician' => $user->name,
                'hours_attended' => round($hoursAttended, 2),
                'hours_available' => round($hoursAttended, 2),
                'holiday_hours' => round($holiday, 2),
                'unavailable_hours' => round($unavailable, 2),
                'hours_clocked' => round($clockedHours, 2),
                'hours_sold' => round($hoursSold, 2),
                '_labour_net' => (float) $totals['labour_net'],
                'parts_sold' => round($parts, 2),
                'parts_per_hour' => round($partsPerHour, 2),
                'parts_per_job_card' => round($totals['job_count'] > 0 ? $parts / $totals['job_count'] : 0, 2),
                'productivity' => round($clockedHours > 0 ? ($hoursSold / $clockedHours) * 100 : 0, 2),
                'efficiency' => round($hoursAttended > 0 ? ($hoursSold / $hoursAttended) * 100 : 0, 2),
                'utilisation' => round($hoursAttended > 0 ? ($clockedHours / $hoursAttended) * 100 : 0, 2),
                'capacity_utilisation' => round(($hoursAttended - $holiday) > 0 ? ($hoursSold / ($hoursAttended - $holiday)) * 100 : 0, 2),
                'idle_time' => round($hoursAttended - $clockedHours, 2),
                'opportunity_lost' => round($unavailable * ($partsPerHour + $recoveryRate), 2),
            ];
        });
    }

    /** @return Collection<int, array<string, mixed>> */
    public function tax(int $dealerId, DateRange $range, ReportRules $rules): Collection
    {
        $departments = collect($rules->values('Department'))->map(fn (mixed $value): string => $this->normalize((string) $value));
        $rows = collect();

        if ($departments->isEmpty() || $departments->contains('sales department')) {
            $rows->push(...$this->vehicleTaxRows($dealerId, $range));
        }
        if ($departments->isEmpty() || $departments->contains('service department')) {
            $rows->push(...$this->partSaleTaxRows($dealerId, $range));
            $rows->push(...$this->partPurchaseTaxRows($dealerId, $range));
            $rows->push(...$this->jobCardTaxRows($dealerId, $range));
            $rows->push(...$this->jobCardCreditTaxRows($dealerId, $range));
        }
        if ($departments->isEmpty() || $departments->contains('overheads')) {
            $rows->push(...$this->overheadTaxRows($dealerId, $range));
        }

        return $rows->sortBy(fn (array $row): string => implode('|', [
            (string) $row['transaction_date'], (string) $row['operation'], (string) $row['reference'],
        ]))->values();
    }

    /** @return array<int, array<string, mixed>> */
    private function vehicleTaxRows(int $dealerId, DateRange $range): array
    {
        $rows = [];
        $sales = DB::table('sales as s')->join('vehicles as v', 'v.id', '=', 's.vehicle_id')
            ->leftJoin('vehicle_types as vehicle_category', 'vehicle_category.id', '=', 'v.type_id')
            ->leftJoin('sales_extras as se', 'se.id', '=', 's.id')
            ->leftJoin('sale_financials as sf', 'sf.sale_id', '=', 's.id')
            ->leftJoin('vat_types as vt', function ($join): void {
                $join->on('vt.id', '=', DB::raw('COALESCE(sf.vat_type_id, se.vat_type_id)'));
            })
            ->where('s.dealer_id', $dealerId)
            ->where(fn (Builder $query) => $query->where('s.status', 'sold')->orWhereNotNull('s.financial_document_id'))
            ->whereBetween('s.date', [$range->startUtc(), $range->endUtc()])
            ->get([
                's.id', 's.date', 's.xero_id', 's.customer_name', 's.retail_price', 's.net_invoice', 's.vat',
                'v.registration', 'v.chassis', 'v.type as vehicle_type', 'v.make_name as make',
                'v.model_name as model', 'vehicle_category.name as vehicle_category',
                DB::raw('COALESCE(sf.vat_scheme, se.vat_scheme) vat_scheme'), 'sf.taxable_vehicle_gross', 'sf.taxable_margin',
                'sf.vehicle_output_vat', 'sf.margin_vat', 'sf.sale_vat_rate', 'sf.margin_vat_rate',
                'vt.name as vat_name', 'vt.include_in_tax_report',
            ]);
        foreach ($sales as $sale) {
            $margin = $sale->vat_scheme === 'margin';
            $gross = $margin ? (float) ($sale->taxable_margin ?? 0) : (float) ($sale->taxable_vehicle_gross ?? $sale->retail_price ?? 0);
            $vat = $margin ? (float) ($sale->margin_vat ?? 0) : (float) ($sale->vehicle_output_vat ?? $sale->vat ?? 0);
            $rows[] = $this->taxRow($sale->date, $sale->xero_id ?: 'SALE-'.$sale->id, $sale->customer_name,
                $gross - $vat, $vat, $gross, $margin ? 'Vehicle Accounts' : 'Vehicle Sales',
                "Reg: {$sale->registration}; Chassis: {$sale->chassis}", $sale->vat_name,
                $margin ? $sale->margin_vat_rate : $sale->sale_vat_rate, $sale->include_in_tax_report,
                $this->vehicleFields($sale));
        }

        $charges = DB::table('sale_charges as charge')->join('sales as s', 's.id', '=', 'charge.sale_id')
            ->join('vehicles as v', 'v.id', '=', 's.vehicle_id')
            ->leftJoin('vehicle_types as vehicle_category', 'vehicle_category.id', '=', 'v.type_id')
            ->leftJoin('vat_types as vt', 'vt.id', '=', 'charge.vat_type_id')
            ->where('charge.dealer_id', $dealerId)->where('charge.status', 'active')->where('s.status', 'sold')
            ->whereBetween('s.date', [$range->startUtc(), $range->endUtc()])
            ->get(['s.id', 's.date', 's.xero_id', 's.customer_name', 'charge.description', 'charge.net_amount',
                'charge.vat_amount', 'charge.gross_amount', 'charge.vat_rate', 'vt.name as vat_name', 'vt.include_in_tax_report',
                'v.type as vehicle_type', 'v.make_name as make', 'v.model_name as model', 'v.registration',
                'vehicle_category.name as vehicle_category']);
        foreach ($charges as $charge) {
            $rows[] = $this->taxRow($charge->date, $charge->xero_id ?: 'SALE-'.$charge->id, $charge->customer_name,
                $charge->net_amount, $charge->vat_amount, $charge->gross_amount, 'Vehicle Sale Additions',
                $charge->description, $charge->vat_name, $charge->vat_rate, $charge->include_in_tax_report,
                $this->vehicleFields($charge));
        }

        $purchases = DB::table('vehicles as v')
            ->leftJoin('vehicle_types as vehicle_category', 'vehicle_category.id', '=', 'v.type_id')
            ->leftJoin('vat_types as vt', 'vt.id', '=', 'v.vat_type_id')
            ->where('v.dealer_id', $dealerId)->where('v.status', '!=', 'deleted')
            ->whereBetween('v.date_bought', [$range->startUtc(), $range->endUtc()])
            ->get(['v.id', 'v.date_bought', 'v.stock_number', 'v.registration', 'v.chassis', 'v.supplier_name',
                'v.purchase_price', 'v.vat', 'v.type as vehicle_type', 'v.make_name as make', 'v.model_name as model',
                'vehicle_category.name as vehicle_category', 'vt.name as vat_name', 'vt.rate as vat_rate', 'vt.include_in_tax_report']);
        foreach ($purchases as $purchase) {
            $gross = -(float) $purchase->purchase_price;
            $vat = -(float) $purchase->vat;
            $rows[] = $this->taxRow($purchase->date_bought, 'STOCK-'.$purchase->stock_number, $purchase->supplier_name,
                $gross - $vat, $vat, $gross, 'Vehicle Purchases',
                "Reg: {$purchase->registration}; Chassis: {$purchase->chassis}", $purchase->vat_name,
                $purchase->vat_rate, $purchase->include_in_tax_report, $this->vehicleFields($purchase));
        }

        $saleCredits = DB::table('vehicle_sale_credit_notes as credit')->join('sales as s', 's.id', '=', 'credit.sale_id')
            ->join('vehicles as v', 'v.id', '=', 's.vehicle_id')
            ->leftJoin('vehicle_types as vehicle_category', 'vehicle_category.id', '=', 'v.type_id')
            ->leftJoin('sales_extras as se', 'se.id', '=', 's.id')->leftJoin('sale_financials as sf', 'sf.sale_id', '=', 's.id')
            ->leftJoin('vat_types as vt', function ($join): void {
                $join->on('vt.id', '=', DB::raw('COALESCE(sf.vat_type_id, se.vat_type_id)'));
            })->where('credit.dealer_id', $dealerId)
            ->whereBetween('credit.document_date', [$range->from->toDateString(), $range->to->toDateString()])
            ->get(['credit.number', 'credit.document_date', 'credit.net_total', 'credit.vat_total', 'credit.gross_total',
                'credit.reason', 's.customer_name', DB::raw('COALESCE(sf.vat_scheme, se.vat_scheme) vat_scheme'),
                'sf.sale_vat_rate', 'sf.margin_vat_rate', 'vt.name as vat_name', 'vt.include_in_tax_report',
                'v.type as vehicle_type', 'v.make_name as make', 'v.model_name as model', 'v.registration',
                'vehicle_category.name as vehicle_category']);
        foreach ($saleCredits as $credit) {
            $rate = $credit->vat_scheme === 'margin' ? $credit->margin_vat_rate : $credit->sale_vat_rate;
            $rows[] = $this->taxRow($credit->document_date, 'VCN-'.$credit->number, $credit->customer_name,
                -(float) $credit->net_total, -(float) $credit->vat_total, -(float) $credit->gross_total,
                'Vehicle Sales Credit Note', $credit->reason, $credit->vat_name, $rate,
                $credit->include_in_tax_report, $this->vehicleFields($credit));
        }

        $supplierCredits = DB::table('vehicle_supplier_credit_notes as credit')->join('vehicles as v', 'v.id', '=', 'credit.vehicle_id')
            ->leftJoin('vehicle_types as vehicle_category', 'vehicle_category.id', '=', 'v.type_id')
            ->leftJoin('contacts as supplier', 'supplier.id', '=', 'credit.supplier_id')
            ->leftJoin('vat_types as vt', 'vt.id', '=', 'credit.vat_type_id')
            ->where('credit.dealer_id', $dealerId)
            ->whereBetween('credit.document_date', [$range->from->toDateString(), $range->to->toDateString()])
            ->get(['credit.number', 'credit.document_date', 'credit.reason', 'credit.net_total', 'credit.vat_total',
                'credit.gross_total', 'credit.vat_rate', 'v.supplier_name', 'supplier.name as supplier_company',
                'supplier.first_name', 'supplier.last_name', 'vt.name as vat_name', 'vt.include_in_tax_report',
                'v.type as vehicle_type', 'v.make_name as make', 'v.model_name as model', 'v.registration',
                'vehicle_category.name as vehicle_category']);
        foreach ($supplierCredits as $credit) {
            $contact = $credit->supplier_company ?: trim("{$credit->first_name} {$credit->last_name}") ?: $credit->supplier_name;
            $rows[] = $this->taxRow($credit->document_date, 'VS-CN-'.$credit->number, $contact,
                $credit->net_total, $credit->vat_total, $credit->gross_total, 'Vehicle Purchase Credit Note',
                $credit->reason, $credit->vat_name, $credit->vat_rate, $credit->include_in_tax_report,
                $this->vehicleFields($credit));
        }

        return $rows;
    }

    /** @return array<int, array<string, mixed>> */
    private function partSaleTaxRows(int $dealerId, DateRange $range): array
    {
        return DB::table('parts_sales as h')->join('parts_sales_lines as l', 'l.part_sale_id', '=', 'h.id')
            ->leftJoin('vat_types as vt', 'vt.id', '=', 'l.vat_type_id')
            ->where('h.dealer_id', $dealerId)->where('h.status', 'posted')
            ->whereBetween('h.document_date', [$range->from->toDateString(), $range->to->toDateString()])
            ->get(['h.document_type', 'h.number', 'h.xero_id', 'h.reference', 'h.document_date',
                'h.customer_name_snapshot', 'l.description_snapshot', 'l.net_amount', 'l.vat_amount', 'l.gross_amount',
                'l.vat_rate', 'vt.name as vat_name', 'vt.include_in_tax_report'])
            ->map(function (object $line): array {
                $sign = $line->document_type === 'credit_note' ? -1 : 1;

                return $this->taxRow($line->document_date, $line->xero_id ?: $line->reference ?: 'PARTS-'.$line->number,
                    $line->customer_name_snapshot, $sign * (float) $line->net_amount, $sign * (float) $line->vat_amount,
                    $sign * (float) $line->gross_amount, 'Parts Sales', $line->description_snapshot, $line->vat_name,
                    $line->vat_rate, $line->include_in_tax_report);
            })->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function partPurchaseTaxRows(int $dealerId, DateRange $range): array
    {
        return DB::table('parts_purchases as h')->join('parts_purchases_lines as l', 'l.purchase_id', '=', 'h.id')
            ->leftJoin('vat_types as vt', 'vt.id', '=', 'l.vat_type_id')
            ->where('h.dealer_id', $dealerId)->where('h.status', 'posted')
            ->whereBetween('h.document_date', [$range->from->toDateString(), $range->to->toDateString()])
            ->get(['h.type', 'h.number', 'h.supplier_reference', 'h.document_date', 'h.supplier_name_snapshot',
                'l.description_snapshot', 'l.net_amount', 'l.vat_amount', 'l.gross_amount', 'l.vat_rate',
                'vt.name as vat_name', 'vt.include_in_tax_report'])
            ->map(function (object $line): array {
                $sign = $line->type === 'credit_note' ? 1 : -1;

                return $this->taxRow($line->document_date, $line->supplier_reference ?: 'PURCHASE-'.$line->number,
                    $line->supplier_name_snapshot, $sign * abs((float) $line->net_amount),
                    $sign * abs((float) $line->vat_amount), $sign * abs((float) $line->gross_amount),
                    'Parts Purchases', $line->description_snapshot, $line->vat_name, $line->vat_rate,
                    $line->include_in_tax_report);
            })->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function jobCardTaxRows(int $dealerId, DateRange $range): array
    {
        return DB::table('job_cards as j')->join('job_cards_lines as l', 'l.job_card_id', '=', 'j.id')
            ->leftJoin('vehicles as v', 'v.id', '=', 'j.vehicle_id')
            ->leftJoin('vehicle_types as vehicle_category', 'vehicle_category.id', '=', 'v.type_id')
            ->leftJoin('job_card_work_categories as wc', 'wc.id', '=', 'j.job_card_work_category_id')
            ->leftJoin('vat_types as vt', 'vt.id', '=', 'l.vat_type_id')
            ->where('j.dealer_id', $dealerId)->where('j.status', 'closed')->where('j.contact_id', '>', 0)
            ->where(fn (Builder $query) => $query->whereNull('wc.name')->orWhereNotIn('wc.name', ['Internal Work', 'Internal Warranty']))
            ->whereBetween(DB::raw('COALESCE(j.closure_document_date, DATE(j.date))'), [$range->from->toDateString(), $range->to->toDateString()])
            ->get(['j.number', 'j.xero_id', 'j.contact_name', 'j.registration', 'j.closure_document_date',
                'j.date', 'l.description', 'l.additional_description', 'l.net_amount_snapshot', 'l.vat_amount_snapshot',
                'l.gross_amount_snapshot', 'l.total', 'l.vat', 'vt.name as vat_name', 'vt.include_in_tax_report',
                'v.type as vehicle_type', DB::raw('COALESCE(v.make_name, j.vehicle_make) as make'),
                DB::raw('COALESCE(v.model_name, j.vehicle_model) as model'),
                DB::raw('COALESCE(v.registration, j.registration) as vehicle_registration'),
                'vehicle_category.name as vehicle_category'])
            ->map(function (object $line): array {
                $net = (float) ($line->net_amount_snapshot ?? $line->total ?? 0);
                $vat = (float) ($line->vat_amount_snapshot ?? ($net * (float) $line->vat / 100));
                $gross = (float) ($line->gross_amount_snapshot ?? ($net + $vat));

                return $this->taxRow($line->closure_document_date ?: $line->date, $line->xero_id ?: 'JC-'.$line->number,
                    $line->contact_name, $net, $vat, $gross, 'Job Cards',
                    $line->additional_description ?: $line->description ?: "Vehicle {$line->registration}",
                    $line->vat_name, $line->vat, $line->include_in_tax_report,
                    $this->vehicleFields($line, 'vehicle_registration'));
            })->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function jobCardCreditTaxRows(int $dealerId, DateRange $range): array
    {
        return DB::table('job_card_credit_notes as credit')
            ->join('job_card_credit_note_lines as credit_line', 'credit_line.job_card_credit_note_id', '=', 'credit.id')
            ->join('job_cards as j', 'j.id', '=', 'credit.job_card_id')
            ->leftJoin('vehicles as v', 'v.id', '=', 'j.vehicle_id')
            ->leftJoin('vehicle_types as vehicle_category', 'vehicle_category.id', '=', 'v.type_id')
            ->leftJoin('job_cards_lines as original', 'original.id', '=', 'credit_line.job_card_line_id')
            ->leftJoin('vat_types as vt', 'vt.id', '=', 'original.vat_type_id')
            ->where('credit.dealer_id', $dealerId)
            ->whereBetween('credit.document_date', [$range->from->toDateString(), $range->to->toDateString()])
            ->get(['credit.number', 'credit.document_date', 'credit.reason', 'j.contact_name', 'original.description',
                'original.additional_description', 'original.vat', 'credit_line.net_amount', 'credit_line.vat_amount',
                'credit_line.gross_amount', 'vt.name as vat_name', 'vt.include_in_tax_report',
                'v.type as vehicle_type', DB::raw('COALESCE(v.make_name, j.vehicle_make) as make'),
                DB::raw('COALESCE(v.model_name, j.vehicle_model) as model'),
                DB::raw('COALESCE(v.registration, j.registration) as vehicle_registration'),
                'vehicle_category.name as vehicle_category'])
            ->map(fn (object $line): array => $this->taxRow($line->document_date, 'JC-CN-'.$line->number,
                $line->contact_name, -(float) $line->net_amount, -(float) $line->vat_amount,
                -(float) $line->gross_amount, 'Job Card Credit Note',
                $line->additional_description ?: $line->description ?: $line->reason,
                $line->vat_name, $line->vat, $line->include_in_tax_report,
                $this->vehicleFields($line, 'vehicle_registration')))->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function overheadTaxRows(int $dealerId, DateRange $range): array
    {
        return DB::table('overheads_transactions as h')->join('overheads_transactions_lines as l', 'l.transaction_id', '=', 'h.id')
            ->leftJoin('vat_types as vt', 'vt.id', '=', 'l.vat_type_id')
            ->where('h.dealer_id', $dealerId)->where('h.status', 'posted')
            ->whereBetween('h.date', [$range->from->toDateString(), $range->to->toDateString()])
            ->get(['h.document_type', 'h.number', 'h.xero_id', 'h.reference', 'h.date', 'h.contact_name',
                'l.description', 'l.overhead_name', 'l.net_amount', 'l.vat_amount', 'l.gross_amount', 'l.vat_rate',
                'vt.name as vat_name', 'vt.include_in_tax_report'])
            ->map(function (object $line): array {
                $sign = $line->document_type === 'credit_note' ? 1 : -1;
                $net = (float) ($line->net_amount ?? 0);
                $vat = (float) ($line->vat_amount ?? 0);
                $gross = (float) ($line->gross_amount ?? ($net + $vat));

                return $this->taxRow($line->date, $line->xero_id ?: $line->reference ?: 'OVERHEAD-'.$line->number,
                    $line->contact_name, $sign * abs($net), $sign * abs($vat), $sign * abs($gross), 'Overheads',
                    $line->description ?: $line->overhead_name, $line->vat_name, $line->vat_rate,
                    $line->include_in_tax_report);
            })->all();
    }

    /** @return array<string, mixed> */
    private function taxRow(
        mixed $date,
        mixed $reference,
        mixed $contact,
        mixed $net,
        mixed $vat,
        mixed $gross,
        string $operation,
        mixed $description,
        mixed $vatName,
        mixed $vatRate,
        mixed $included,
        array $vehicle = [],
    ): array {
        $rate = round((float) ($vatRate ?? 0), 2);

        return [
            'transaction_date' => $date,
            'reference' => (string) ($reference ?? ''),
            'contact' => (string) ($contact ?? ''),
            'net_amount' => round((float) $net, 2),
            'vat_amount' => round((float) $vat, 2),
            'gross_amount' => round((float) $gross, 2),
            'operation' => $operation,
            'description' => trim(strip_tags((string) ($description ?? ''))),
            'vat_type' => trim((string) $vatName) ?: number_format($rate, 2).'% VAT',
            'vat_rate' => $rate,
            'included_in_tax_report' => $included === null || (bool) $included,
            ...$vehicle,
        ];
    }

    /** @return array<string, string> */
    private function vehicleFields(object $vehicle, string $registrationField = 'registration'): array
    {
        return [
            'vehicle_category' => (string) ($vehicle->vehicle_category ?? ''),
            'vehicle_type' => (string) ($vehicle->vehicle_type ?? ''),
            'make' => (string) ($vehicle->make ?? ''),
            'model' => (string) ($vehicle->model ?? ''),
            'registration' => (string) ($vehicle->{$registrationField} ?? ''),
        ];
    }

    private function durationInRange(mixed $startValue, mixed $endValue, DateRange $range): float
    {
        $start = Carbon::parse($startValue)->max($range->startUtc());
        $end = Carbon::parse($endValue)->min($range->endUtc());

        return $end->gt($start) ? $start->diffInMinutes($end) / 60 : 0.0;
    }

    private function normalize(string $value): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower($value)));
    }
}
