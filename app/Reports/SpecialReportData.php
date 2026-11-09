<?php

namespace App\Reports;

use App\Analytics\DateRange;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class SpecialReportData
{
    public function attendance(int $dealerId, DateRange $range, ReportRules $rules): Builder
    {
        $selected = collect($rules->values('Technician'));
        $users = DB::table('users')->where('dealer_id', $dealerId)->where('status', 'active')
            ->where(fn (Builder $query) => $query->whereRaw("LOWER(TRIM(COALESCE(type, ''))) = ?", ['technician'])
                ->orWhereRaw("LOWER(TRIM(COALESCE(permissions, ''))) = ?", ['technician']))
            ->when($selected->isNotEmpty(), function (Builder $query) use ($selected): void {
                $ids = $selected->filter(fn ($value) => is_numeric($value))->map(fn ($value) => (int) $value);
                $names = $selected->reject(fn ($value) => is_numeric($value));
                $query->where(fn (Builder $query) => $query->whereIn('id', $ids)->orWhereIn('name', $names));
            });
        $userIds = (clone $users)->select('id');
        $duration = ReportSql::hours('start', 'end', $range);
        $capacity = DB::table('target_hours')->where('dealer_id', $dealerId)->whereIn('user_id', $userIds)
            ->where('end', '>=', $range->startUtc())->where('start', '<=', $range->endUtc())
            ->selectRaw("user_id, SUM(CASE WHEN type = 'Available' THEN {$duration} ELSE 0 END) attended,
                SUM(CASE WHEN type = 'Holiday' THEN {$duration} ELSE 0 END) holiday,
                SUM(CASE WHEN type = 'Unavailable' THEN {$duration} ELSE 0 END) unavailable")
            ->groupBy('user_id');
        $jobs = DB::table('job_cards as j')->join('job_cards_extras as je', 'je.id', '=', 'j.id')
            ->leftJoin('job_card_work_categories as wc', 'wc.id', '=', 'j.job_card_work_category_id')
            ->where('j.dealer_id', $dealerId)->whereIn('je.technician_id', $userIds)
            ->whereBetween('j.date', [$range->startUtc(), $range->endUtc()]);
        $statuses = collect($rules->values('Job Status'))->map(fn ($value) => strtolower(trim((string) $value)))->filter();
        $jobs->whereIn('j.status', $statuses->isEmpty() ? ['closed'] : $statuses->all());
        $pipelines = collect($rules->values('Closed Pipeline'));
        if ($pipelines->isNotEmpty()) {
            $ids = $pipelines->filter(fn ($value) => is_numeric($value))->map(fn ($value) => (int) $value);
            $names = $pipelines->reject(fn ($value) => is_numeric($value));
            $jobs->where(fn (Builder $query) => $query->whereIn('j.job_card_work_category_id', $ids)->orWhereIn('wc.name', $names));
        }
        $jobIds = (clone $jobs)->select('j.id');
        $clocked = DB::table('schedule_time_logs')->whereIn('user_id', $userIds)->whereNotNull('end')
            ->where('end', '>=', $range->startUtc())->where('start', '<=', $range->endUtc())
            ->whereIn('job_card_id', $jobIds)->selectRaw("user_id, SUM({$duration}) clocked")->groupBy('user_id');
        $lineTotals = DB::table('job_cards_lines as line')->leftJoin('costs as cost', fn ($join) => $join
            ->on('cost.id', '=', 'line.item_id')->where('cost.dealer_id', $dealerId))
            ->whereIn('line.job_card_id', $jobIds)
            ->selectRaw("line.job_card_id,
                SUM(CASE WHEN line.item_type = 'cost' AND cost.category_key = 'service_aftersales' THEN line.qty ELSE 0 END) hours_sold,
                SUM(CASE WHEN line.item_type = 'cost' AND cost.category_key = 'service_aftersales' THEN COALESCE(line.net_amount_snapshot, line.total, 0) ELSE 0 END) labour_net,
                SUM(CASE WHEN line.item_type = 'part' THEN COALESCE(line.net_amount_snapshot, line.total, 0) ELSE 0 END) parts_net")
            ->groupBy('line.job_card_id');
        $jobTotals = (clone $jobs)->leftJoinSub($lineTotals, 'lines', 'lines.job_card_id', '=', 'j.id')
            ->selectRaw('je.technician_id, COUNT(*) job_count, SUM(lines.hours_sold) hours_sold, SUM(lines.labour_net) labour_net, SUM(lines.parts_net) parts_net')
            ->groupBy('je.technician_id');
        $totals = DB::query()->fromSub($jobTotals, 'technician_totals')->selectRaw('SUM(hours_sold) hours_sold, SUM(labour_net) labour_net')->first();
        $recovery = (float) $totals->hours_sold > 0 ? (float) $totals->labour_net / (float) $totals->hours_sold : 0;
        $attended = 'COALESCE(capacity.attended, 0)';
        $holiday = 'COALESCE(capacity.holiday, 0)';
        $unavailable = 'COALESCE(capacity.unavailable, 0)';
        $clock = 'COALESCE(clocked.clocked, 0)';
        $sold = 'COALESCE(jobs.hours_sold, 0)';
        $parts = 'COALESCE(jobs.parts_net, 0)';
        $partsPerHour = "CASE WHEN {$clock} > 0 THEN 1.0 * {$parts} / {$clock} ELSE 0 END";

        return $users->leftJoinSub($capacity, 'capacity', 'capacity.user_id', '=', 'users.id')
            ->leftJoinSub($clocked, 'clocked', 'clocked.user_id', '=', 'users.id')
            ->leftJoinSub($jobTotals, 'jobs', 'jobs.technician_id', '=', 'users.id')
            ->selectRaw("users.id record_id, users.name technician,
                ROUND({$attended}, 2) hours_attended, ROUND({$attended}, 2) hours_available,
                ROUND({$holiday}, 2) holiday_hours, ROUND({$unavailable}, 2) unavailable_hours,
                ROUND({$clock}, 2) hours_clocked, ROUND({$sold}, 2) hours_sold,
                COALESCE(jobs.labour_net, 0) _labour_net, ROUND({$parts}, 2) parts_sold,
                ROUND({$partsPerHour}, 2) parts_per_hour,
                ROUND(CASE WHEN jobs.job_count > 0 THEN 1.0 * {$parts} / jobs.job_count ELSE 0 END, 2) parts_per_job_card,
                ROUND(CASE WHEN {$clock} > 0 THEN 1.0 * {$sold} / {$clock} * 100 ELSE 0 END, 2) productivity,
                ROUND(CASE WHEN {$attended} > 0 THEN 1.0 * {$sold} / {$attended} * 100 ELSE 0 END, 2) efficiency,
                ROUND(CASE WHEN {$attended} > 0 THEN 1.0 * {$clock} / {$attended} * 100 ELSE 0 END, 2) utilisation,
                ROUND(CASE WHEN {$attended} - {$holiday} > 0 THEN 1.0 * {$sold} / ({$attended} - {$holiday}) * 100 ELSE 0 END, 2) capacity_utilisation,
                ROUND({$attended} - {$clock}, 2) idle_time,
                ROUND({$unavailable} * (({$partsPerHour}) + ?), 2) opportunity_lost", [$recovery])
            ->orderBy('users.name')->orderBy('users.id');
    }

    public function tax(int $dealerId, DateRange $range, ReportRules $rules): Builder
    {
        $departments = collect($rules->values('Department'))->map(fn ($value) => trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower((string) $value))));
        $queries = [];
        if ($departments->isEmpty() || $departments->contains('sales department')) {
            array_push($queries, ...$this->vehicleTaxRows($dealerId, $range));
        }
        if ($departments->isEmpty() || $departments->contains('service department')) {
            $queries[] = $this->partSaleTaxRows($dealerId, $range);
            $queries[] = $this->partPurchaseTaxRows($dealerId, $range);
            $queries[] = $this->jobCardTaxRows($dealerId, $range);
            $queries[] = $this->jobCardCreditTaxRows($dealerId, $range);
        }
        if ($departments->isEmpty() || $departments->contains('overheads') || $departments->contains('transactions')) {
            $queries[] = $this->overheadTaxRows($dealerId, $range);
        }
        $union = array_shift($queries);
        if (! $union) {
            $union = $this->partSaleTaxRows($dealerId, $range)->whereRaw('1 = 0');
        }
        foreach ($queries as $query) {
            $union->unionAll($query);
        }

        return DB::query()->fromSub($union, 'tax_rows')
            ->orderByRaw(DB::connection()->getDriverName() === 'sqlite' ? '_tax_order COLLATE BINARY' : 'BINARY _tax_order')
            ->orderBy('_tax_line_id');
    }

    private function vehicleTaxRows(int $dealerId, DateRange $range): array
    {
        $sales = DB::table('sales as s')->join('vehicles as v', 'v.id', '=', 's.vehicle_id')
            ->leftJoin('vehicle_types as vehicle_category', 'vehicle_category.id', '=', 'v.type_id')
            ->leftJoin('sales_extras as se', 'se.id', '=', 's.id')->leftJoin('sale_financials as sf', 'sf.sale_id', '=', 's.id')
            ->leftJoin('vat_types as vt', fn ($join) => $join->on('vt.id', '=', DB::raw('COALESCE(sf.vat_type_id, se.vat_type_id)')))
            ->where('s.dealer_id', $dealerId)->where(fn (Builder $query) => $query->where('s.status', 'sold')->orWhereNotNull('s.financial_document_id'))
            ->whereBetween('s.date', [$range->startUtc(), $range->endUtc()]);
        $margin = "COALESCE(sf.vat_scheme, se.vat_scheme) = 'margin'";
        $gross = "CASE WHEN {$margin} THEN COALESCE(sf.taxable_margin, 0) ELSE COALESCE(sf.taxable_vehicle_gross, s.retail_price, 0) END";
        $vat = "CASE WHEN {$margin} THEN COALESCE(sf.margin_vat, 0) ELSE COALESCE(sf.vehicle_output_vat, s.vat, 0) END";
        $saleRows = $this->taxRows($sales, 's.date', "COALESCE(NULLIF(s.xero_id, ''), ".$this->concat("'SALE-'", 's.id').')', 's.customer_name',
            "({$gross}) - ({$vat})", $vat, $gross, "CASE WHEN {$margin} THEN 'Vehicle Accounts' ELSE 'Vehicle Sales' END",
            $this->concat("'Reg: '", "COALESCE(v.registration, '')", "'; Chassis: '", "COALESCE(v.chassis, '')"),
            "CASE WHEN {$margin} THEN sf.margin_vat_rate ELSE sf.sale_vat_rate END", $this->vehicleFields());
        $charges = DB::table('sale_charges as charge')->join('sales as s', 's.id', '=', 'charge.sale_id')->join('vehicles as v', 'v.id', '=', 's.vehicle_id')
            ->leftJoin('vehicle_types as vehicle_category', 'vehicle_category.id', '=', 'v.type_id')->leftJoin('vat_types as vt', 'vt.id', '=', 'charge.vat_type_id')
            ->where('charge.dealer_id', $dealerId)->where('charge.status', 'active')->where('s.status', 'sold')->whereBetween('s.date', [$range->startUtc(), $range->endUtc()]);
        $chargeRows = $this->taxRows($charges, 's.date', "COALESCE(NULLIF(s.xero_id, ''), ".$this->concat("'SALE-'", 's.id').')', 's.customer_name',
            'charge.net_amount', 'charge.vat_amount', 'charge.gross_amount', "'Vehicle Sale Additions'", 'charge.description', 'charge.vat_rate', $this->vehicleFields());
        $purchases = DB::table('vehicles as v')->leftJoin('vehicle_types as vehicle_category', 'vehicle_category.id', '=', 'v.type_id')
            ->leftJoin('vat_types as vt', 'vt.id', '=', 'v.vat_type_id')->where('v.dealer_id', $dealerId)->where('v.status', '!=', 'deleted')
            ->whereBetween('v.date_bought', [$range->startUtc(), $range->endUtc()]);
        $purchaseRows = $this->taxRows($purchases, 'v.date_bought', $this->concat("'STOCK-'", "COALESCE(v.stock_number, '')"), 'v.supplier_name',
            '-COALESCE(v.purchase_price, 0) + COALESCE(v.vat, 0)', '-COALESCE(v.vat, 0)', '-COALESCE(v.purchase_price, 0)', "'Vehicle Purchases'",
            $this->concat("'Reg: '", "COALESCE(v.registration, '')", "'; Chassis: '", "COALESCE(v.chassis, '')"), 'vt.rate', $this->vehicleFields());
        $credits = DB::table('vehicle_sale_credit_notes as credit')->join('sales as s', 's.id', '=', 'credit.sale_id')->join('vehicles as v', 'v.id', '=', 's.vehicle_id')
            ->leftJoin('vehicle_types as vehicle_category', 'vehicle_category.id', '=', 'v.type_id')->leftJoin('sales_extras as se', 'se.id', '=', 's.id')
            ->leftJoin('sale_financials as sf', 'sf.sale_id', '=', 's.id')->leftJoin('vat_types as vt', fn ($join) => $join->on('vt.id', '=', DB::raw('COALESCE(sf.vat_type_id, se.vat_type_id)')))
            ->where('credit.dealer_id', $dealerId)->whereBetween('credit.document_date', [$range->from->toDateString(), $range->to->toDateString()]);
        $creditRows = $this->taxRows($credits, 'credit.document_date', $this->concat("'VCN-'", 'credit.number'), 's.customer_name',
            '-credit.net_total', '-credit.vat_total', '-credit.gross_total', "'Vehicle Sales Credit Note'", 'credit.reason',
            "CASE WHEN {$margin} THEN sf.margin_vat_rate ELSE sf.sale_vat_rate END", $this->vehicleFields());
        $supplierCredits = DB::table('vehicle_supplier_credit_notes as credit')->join('vehicles as v', 'v.id', '=', 'credit.vehicle_id')
            ->leftJoin('vehicle_types as vehicle_category', 'vehicle_category.id', '=', 'v.type_id')->leftJoin('contacts as supplier', 'supplier.id', '=', 'credit.supplier_id')
            ->leftJoin('vat_types as vt', 'vt.id', '=', 'credit.vat_type_id')->where('credit.dealer_id', $dealerId)
            ->whereBetween('credit.document_date', [$range->from->toDateString(), $range->to->toDateString()]);
        $supplierRows = $this->taxRows($supplierCredits, 'credit.document_date', $this->concat("'VS-CN-'", 'credit.number'),
            "COALESCE(NULLIF(supplier.name, ''), NULLIF(TRIM(".$this->concat("COALESCE(supplier.first_name, '')", "' '", "COALESCE(supplier.last_name, '')")."), ''), v.supplier_name)",
            'credit.net_total', 'credit.vat_total', 'credit.gross_total', "'Vehicle Supplier Credit Note'", 'credit.reason', 'credit.vat_rate', $this->vehicleFields());

        return [$saleRows, $chargeRows, $purchaseRows, $creditRows, $supplierRows];
    }

    private function partSaleTaxRows(int $dealerId, DateRange $range): Builder
    {
        $query = DB::table('parts_sales as h')->join('parts_sales_lines as l', 'l.part_sale_id', '=', 'h.id')->leftJoin('vat_types as vt', 'vt.id', '=', 'l.vat_type_id')
            ->where('h.dealer_id', $dealerId)->where('h.status', 'posted')->whereBetween('h.document_date', [$range->from->toDateString(), $range->to->toDateString()]);
        $sign = "CASE WHEN h.document_type = 'credit_note' THEN -1 ELSE 1 END";

        return $this->taxRows($query, 'h.document_date', "COALESCE(NULLIF(h.xero_id, ''), NULLIF(h.reference, ''), ".$this->concat("'PARTS-'", 'h.number').')', 'h.customer_name_snapshot',
            "({$sign}) * l.net_amount", "({$sign}) * l.vat_amount", "({$sign}) * l.gross_amount", "'Parts Sales'", 'l.description_snapshot', 'l.vat_rate');
    }

    private function partPurchaseTaxRows(int $dealerId, DateRange $range): Builder
    {
        $query = DB::table('parts_purchases as h')->join('parts_purchases_lines as l', 'l.purchase_id', '=', 'h.id')->leftJoin('vat_types as vt', 'vt.id', '=', 'l.vat_type_id')
            ->where('h.dealer_id', $dealerId)->where('h.status', 'posted')->whereBetween('h.document_date', [$range->from->toDateString(), $range->to->toDateString()]);
        $sign = "CASE WHEN h.type = 'credit_note' THEN 1 ELSE -1 END";

        return $this->taxRows($query, 'h.document_date', "COALESCE(NULLIF(h.supplier_reference, ''), ".$this->concat("'PURCHASE-'", 'h.number').')', 'h.supplier_name_snapshot',
            "({$sign}) * ABS(l.net_amount)", "({$sign}) * ABS(l.vat_amount)", "({$sign}) * ABS(l.gross_amount)", "'Parts Purchases'", 'l.description_snapshot', 'l.vat_rate');
    }

    private function jobCardTaxRows(int $dealerId, DateRange $range): Builder
    {
        $query = DB::table('job_cards as j')->join('job_cards_lines as l', 'l.job_card_id', '=', 'j.id')->leftJoin('vehicles as v', 'v.id', '=', 'j.vehicle_id')
            ->leftJoin('vehicle_types as vehicle_category', 'vehicle_category.id', '=', 'v.type_id')->leftJoin('job_card_work_categories as wc', 'wc.id', '=', 'j.job_card_work_category_id')
            ->leftJoin('vat_types as vt', 'vt.id', '=', 'l.vat_type_id')->where('j.dealer_id', $dealerId)->where('j.status', 'closed')->where('j.archived', false)->where('j.contact_id', '>', 0)
            ->where(fn (Builder $query) => $query->whereNull('wc.name')->orWhereNotIn('wc.name', ['Internal Work', 'Internal Warranty']))
            ->whereBetween(DB::raw('COALESCE(j.closure_document_date, DATE(j.date))'), [$range->from->toDateString(), $range->to->toDateString()]);
        $net = 'COALESCE(l.net_amount_snapshot, l.total, 0)';
        $vat = "COALESCE(l.vat_amount_snapshot, ({$net}) * COALESCE(l.vat, 0) / 100)";
        $vehicle = $this->vehicleFields('COALESCE(v.registration, j.registration)', 'COALESCE(v.make_name, j.vehicle_make)', 'COALESCE(v.model_name, j.vehicle_model)');

        return $this->taxRows($query, 'COALESCE(j.closure_document_date, j.date)', "COALESCE(NULLIF(j.xero_id, ''), ".$this->concat("'JC-'", 'j.number').')', 'j.contact_name',
            $net, $vat, "COALESCE(l.gross_amount_snapshot, ({$net}) + ({$vat}))", "'Job Cards'",
            "COALESCE(NULLIF(l.additional_description, ''), NULLIF(l.description, ''), ".$this->concat("'Vehicle '", "COALESCE(j.registration, '')").')', 'l.vat', $vehicle);
    }

    private function jobCardCreditTaxRows(int $dealerId, DateRange $range): Builder
    {
        $query = DB::table('job_card_credit_notes as credit')->join('job_card_credit_note_lines as credit_line', 'credit_line.job_card_credit_note_id', '=', 'credit.id')
            ->join('job_cards as j', 'j.id', '=', 'credit.job_card_id')->leftJoin('vehicles as v', 'v.id', '=', 'j.vehicle_id')
            ->leftJoin('vehicle_types as vehicle_category', 'vehicle_category.id', '=', 'v.type_id')->leftJoin('job_cards_lines as original', 'original.id', '=', 'credit_line.job_card_line_id')
            ->leftJoin('vat_types as vt', 'vt.id', '=', 'original.vat_type_id')->where('credit.dealer_id', $dealerId)
            ->whereBetween('credit.document_date', [$range->from->toDateString(), $range->to->toDateString()]);

        return $this->taxRows($query, 'credit.document_date', $this->concat("'JC-CN-'", 'credit.number'), 'j.contact_name',
            '-credit_line.net_amount', '-credit_line.vat_amount', '-credit_line.gross_amount', "'Job Card Credit Note'",
            "COALESCE(NULLIF(original.additional_description, ''), NULLIF(original.description, ''), credit.reason)", 'original.vat',
            $this->vehicleFields('COALESCE(v.registration, j.registration)', 'COALESCE(v.make_name, j.vehicle_make)', 'COALESCE(v.model_name, j.vehicle_model)'));
    }

    private function overheadTaxRows(int $dealerId, DateRange $range): Builder
    {
        $query = DB::table('overheads_transactions as h')->join('overheads_transactions_lines as l', 'l.transaction_id', '=', 'h.id')
            ->leftJoin('vat_types as vt', 'vt.id', '=', 'l.vat_type_id')->where('h.dealer_id', $dealerId)->where('h.status', 'posted')
            ->whereBetween('h.date', [$range->from->toDateString(), $range->to->toDateString()]);
        $sign = "(CASE WHEN h.document_type = 'credit_note' THEN -1 ELSE 1 END) * (CASE WHEN h.transaction_type = 'sales' THEN 1 ELSE -1 END)";
        $net = 'COALESCE(l.net_amount, 0)';
        $vat = 'COALESCE(l.vat_amount, 0)';

        return $this->taxRows($query, 'h.date', "COALESCE(NULLIF(h.xero_id, ''), NULLIF(h.reference, ''), ".$this->concat("'OVERHEAD-'", 'h.number').')', 'h.contact_name',
            "({$sign}) * ABS({$net})", "({$sign}) * ABS({$vat})", "({$sign}) * ABS(COALESCE(l.gross_amount, ({$net}) + ({$vat})))", "CASE WHEN h.transaction_type = 'sales' THEN 'Transaction Sales' ELSE 'Transaction Purchases' END",
            "COALESCE(NULLIF(l.description, ''), l.overhead_name)", 'l.vat_rate');
    }

    private function taxRows(Builder $query, string $date, string $reference, string $contact, string $net, string $vat, string $gross, string $operation, string $description, string $rate, array $vehicle = []): Builder
    {
        $formattedRate = DB::connection()->getDriverName() === 'sqlite' ? "printf('%.2f', COALESCE({$rate}, 0))" : "FORMAT(COALESCE({$rate}, 0), 2)";
        $vatName = "COALESCE(NULLIF(TRIM(vt.name), ''), ".$this->concat($formattedRate, "'% VAT'").')';
        $columns = [
            'transaction_date' => $date, 'reference' => "COALESCE({$reference}, '')", 'contact' => "COALESCE({$contact}, '')",
            'net_amount' => "ROUND(COALESCE({$net}, 0), 2)", 'vat_amount' => "ROUND(COALESCE({$vat}, 0), 2)", 'gross_amount' => "ROUND(COALESCE({$gross}, 0), 2)",
            'operation' => $operation, 'description' => "COALESCE({$description}, '')", 'vat_type' => $vatName,
            'vat_rate' => "ROUND(COALESCE({$rate}, 0), 2)", 'included_in_tax_report' => 'COALESCE(vt.include_in_tax_report, 1)',
        ];
        $dateText = DB::connection()->getDriverName() === 'sqlite' ? "CAST({$date} AS TEXT)" : "CAST({$date} AS CHAR)";
        $columns['_tax_order'] = $this->concat("COALESCE({$dateText}, '')", "'|'", $operation, "'|'", "COALESCE({$reference}, '')");
        $columns['_tax_line_id'] = match ($query->from) {
            'sales as s' => 's.id',
            'sale_charges as charge' => 'charge.id',
            'vehicles as v' => 'v.id',
            'vehicle_sale_credit_notes as credit', 'vehicle_supplier_credit_notes as credit' => 'credit.id',
            'job_card_credit_notes as credit' => 'credit_line.id',
            default => 'l.id',
        };
        foreach (['vehicle_category', 'vehicle_type', 'make', 'model', 'registration'] as $field) {
            $columns[$field] = 'COALESCE('.($vehicle[$field] ?? "''").", '')";
        }

        return $query->select(array_map(fn ($expression, $alias) => DB::raw("{$expression} AS {$alias}"), $columns, array_keys($columns)));
    }

    private function vehicleFields(string $registration = 'v.registration', string $make = 'v.make_name', string $model = 'v.model_name'): array
    {
        return ['vehicle_category' => 'vehicle_category.name', 'vehicle_type' => 'v.type', 'make' => $make, 'model' => $model, 'registration' => $registration];
    }

    private function concat(string ...$values): string
    {
        return DB::connection()->getDriverName() === 'sqlite' ? '('.implode(' || ', $values).')' : 'CONCAT('.implode(', ', $values).')';
    }
}
