<?php

namespace App\Analytics;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ProfitLossStatement
{
    /** @return array<string, mixed> */
    public function build(int $dealerId, DateRange $range): array
    {
        $vehicle = $this->vehicleSales($dealerId, $range);
        $workshop = $this->workshop($dealerId, $range);
        $parts = $this->counterParts($dealerId, $range);
        $overheads = $this->overheads($dealerId, $range);

        $income = collect([
            $this->group('Vehicle sales', $vehicle['revenue_by_type'], 'sales'),
            $this->row('Finance subsidy', $vehicle['finance_subsidy'], $vehicle['finance_subsidy'], 0),
            $this->group('Workshop labour', $workshop['labour_categories'], 'service'),
            $this->group('Workshop parts', $workshop['parts_categories'], 'service'),
            $this->row('Counter parts', $parts['revenue'], 0, $parts['revenue']),
        ]);
        $costOfSales = collect([
            $this->group('Vehicles sold: acquisition cost', $vehicle['purchase_by_type'], 'sales', -1),
            $this->row('Vehicles sold: taxes and charges', -$vehicle['taxes_and_charges'], -$vehicle['taxes_and_charges'], 0),
            $this->group('Vehicles sold: preparation and other costs', $vehicle['preparation_categories'], 'sales', -1),
            $this->row('Workshop parts at acquisition cost', -$workshop['parts_cost'], 0, -$workshop['parts_cost']),
            $this->row('Counter parts at acquisition cost', -$parts['cost'], 0, -$parts['cost']),
            $this->row('Internal warranty work', -$workshop['internal_warranty_cost'], 0, -$workshop['internal_warranty_cost']),
        ]);
        $overheadRows = collect($overheads['categories'])
            ->map(fn (array $category): array => $this->row($category['label'], -$category['amount'], 0, 0));
        $gross = $this->sum($income) + $this->sum($costOfSales);
        $salesGross = $this->sum($income, 'sales') + $this->sum($costOfSales, 'sales');
        $serviceGross = $this->sum($income, 'service') + $this->sum($costOfSales, 'service');
        $overheadTotal = $this->sum($overheadRows);

        return [
            'range' => $range->data(),
            'methodology' => [
                'Values exclude VAT.',
                'Vehicle cost of sales uses the immutable sale financial snapshot when available and an explicit legacy fallback otherwise.',
                'Parts use acquisition-cost snapshots when available.',
                'Posted credit notes reduce the corresponding income or expense.',
                'Overheads without a department remain unallocated in the total column.',
            ],
            'sections' => [
                ['key' => 'income', 'label' => 'Income', 'rows' => $income->values(), 'totals' => $this->totals($income)],
                ['key' => 'cost_of_sales', 'label' => 'Cost of Sales', 'rows' => $costOfSales->values(), 'totals' => $this->totals($costOfSales)],
                ['key' => 'gross_profit', 'label' => 'Gross Profit', 'rows' => [], 'totals' => [
                    'total' => round($gross, 2), 'sales' => round($salesGross, 2), 'service' => round($serviceGross, 2),
                ]],
                ['key' => 'overheads', 'label' => 'Overheads', 'rows' => $overheadRows->values(), 'totals' => $this->totals($overheadRows)],
                ['key' => 'net_profit', 'label' => 'Net Profit', 'rows' => [], 'totals' => [
                    'total' => round($gross + $overheadTotal, 2),
                    'sales' => round($salesGross, 2),
                    'service' => round($serviceGross, 2),
                ]],
            ],
            'activity' => app(ProfitLossActivity::class)->build($dealerId, $range, $workshop['internal_categories']),
            'source_counts' => [
                'vehicle_sales' => $vehicle['count'],
                'job_cards' => $workshop['count'],
                'part_documents' => $parts['count'],
                'overhead_documents' => $overheads['count'],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function vehicleSales(int $dealerId, DateRange $range): array
    {
        $costs = DB::table('applied_costs')->where('dealer_id', $dealerId)->where('status', 'active')
            ->selectRaw("vehicle_id,
                SUM(CASE WHEN cost_category_key_snapshot = 'taxes_and_charges' THEN amount ELSE 0 END) taxes,
                SUM(CASE WHEN cost_category_key_snapshot <> 'taxes_and_charges' OR cost_category_key_snapshot IS NULL THEN amount ELSE 0 END) preparation")
            ->groupBy('vehicle_id');
        $sales = DB::table('sales as s')->join('vehicles as v', 'v.id', '=', 's.vehicle_id')
            ->leftJoin('vehicle_types as vt', fn ($join) => $join->on('vt.id', '=', 'v.type_id')->where('vt.dealer_id', $dealerId))
            ->leftJoin('sale_financials as sf', fn ($join) => $join->on('sf.sale_id', '=', 's.id')->where('sf.dealer_id', $dealerId))
            ->leftJoinSub($costs, 'legacy_costs', 'legacy_costs.vehicle_id', '=', 's.vehicle_id')
            ->where('s.dealer_id', $dealerId)->where('v.dealer_id', $dealerId)
            ->where(fn ($query) => $query->where('s.status', 'sold')->orWhereNotNull('s.financial_document_id'))
            ->whereBetween('s.date', [$range->startUtc(), $range->endUtc()])
            ->get([
                's.id', 's.vehicle_id', 's.retail_price', 's.net_invoice', 's.vat', 's.costs', 's.parts', 's.finance_subsidy',
                'v.purchase_price', 'v.vat as purchase_vat', 'legacy_costs.taxes as legacy_taxes',
                'legacy_costs.preparation as legacy_preparation', 'sf.invoice_net', 'sf.finance_subsidy as snapshot_subsidy',
                'sf.purchase_net', 'sf.taxes_and_charges_net', 'sf.warranty_cost_net',
                'sf.administration_cost_net', 'sf.reconditioning_cost_net', 'sf.aftersales_cost_net',
                'sf.parts_cost_net', 'sf.other_cost_net',
                'vt.name as vehicle_type',
            ]);

        $credits = DB::table('vehicle_sale_credit_notes as credit')
            ->join('sales as s', 's.id', '=', 'credit.sale_id')
            ->join('vehicles as v', 'v.id', '=', 's.vehicle_id')
            ->leftJoin('vehicle_types as vt', fn ($join) => $join->on('vt.id', '=', 'v.type_id')->where('vt.dealer_id', $dealerId))
            ->where('credit.dealer_id', $dealerId)->where('s.dealer_id', $dealerId)->where('v.dealer_id', $dealerId)
            ->whereBetween('credit.document_date', [$range->from->toDateString(), $range->to->toDateString()])
            ->get(['credit.net_total', 'vt.name as vehicle_type']);
        $revenueByType = [];
        $purchaseByType = [];
        foreach ($sales as $sale) {
            $type = trim((string) $sale->vehicle_type) ?: 'Unspecified vehicle type';
            $revenueByType[$type] = ($revenueByType[$type] ?? 0) + (float) (
                $sale->invoice_net ?? $sale->net_invoice ?? ((float) $sale->retail_price - (float) $sale->vat)
            );
            $purchaseByType[$type] = ($purchaseByType[$type] ?? 0) + (float) (
                $sale->purchase_net ?? ((float) $sale->purchase_price - (float) $sale->purchase_vat)
            );
        }
        foreach ($credits as $credit) {
            $type = trim((string) $credit->vehicle_type) ?: 'Unspecified vehicle type';
            $revenueByType[$type] = ($revenueByType[$type] ?? 0) - (float) $credit->net_total;
        }
        $preparation = $this->soldPreparation($dealerId, $sales);

        return [
            'count' => $sales->count(),
            'revenue_by_type' => $this->categories($revenueByType, true),
            'purchase_by_type' => $this->categories($purchaseByType, true),
            'preparation_categories' => $this->categories($preparation),
            'finance_subsidy' => round((float) $sales->sum(fn (object $sale): float => (float) (
                $sale->snapshot_subsidy ?? $sale->finance_subsidy ?? 0
            )), 2),
            'taxes_and_charges' => round((float) $sales->sum(fn (object $sale): float => (float) (
                $sale->taxes_and_charges_net ?? $sale->legacy_taxes ?? 0
            )), 2),
        ];
    }

    /** @return array<string, mixed> */
    private function workshop(int $dealerId, DateRange $range): array
    {
        $rows = DB::table('job_cards as j')
            ->join('job_cards_lines as l', 'l.job_card_id', '=', 'j.id')
            ->leftJoin('job_card_work_categories as wc', function ($join) use ($dealerId): void {
                $join->on('wc.id', '=', 'j.job_card_work_category_id')
                    ->where(fn ($query) => $query->where('wc.dealer_id', $dealerId)->orWhereNull('wc.dealer_id'));
            })
            ->leftJoin('costs as c', fn ($join) => $join->on('c.id', '=', 'l.item_id')->where('l.item_type', 'cost')->where('c.dealer_id', $dealerId))
            ->leftJoin('parts as p', fn ($join) => $join->on('p.id', '=', 'l.item_id')->where('l.item_type', 'part')->where('p.dealer_id', $dealerId))
            ->leftJoin('parts_extras as pe', 'pe.id', '=', 'p.id')
            ->where('j.dealer_id', $dealerId)->where('j.status', 'closed')
            ->whereBetween(DB::raw('COALESCE(j.closure_document_date, DATE(j.date))'), [
                $range->from->toDateString(),
                $range->to->toDateString(),
            ])
            ->select([
                'j.id', 'j.contact_id', 'wc.name as category', 'wc.billing_category', 'l.item_type', 'l.qty', 'l.total',
                'l.net_amount_snapshot', 'l.unit_cost_net_snapshot', 'pe.cost_price',
                'l.code', 'l.description', 'c.name as cost_name', 'c.category as cost_category', 'c.category_key',
            ])->get();
        $billing = fn (object $line): string => $line->billing_category ?: $line->category
            ?: ((int) $line->contact_id > 0 ? 'Retail Work' : 'Internal Work');
        $net = fn (object $line): float => (float) ($line->net_amount_snapshot ?? $line->total ?? 0);
        $partCost = fn (object $line): float => (float) ($line->unit_cost_net_snapshot ?? $line->cost_price ?? 0) * (float) $line->qty;
        $credits = DB::table('job_card_credit_notes as credit')
            ->join('job_card_credit_note_lines as credit_line', 'credit_line.job_card_credit_note_id', '=', 'credit.id')
            ->join('job_cards_lines as original', 'original.id', '=', 'credit_line.job_card_line_id')
            ->join('job_cards as j', function ($join): void {
                $join->on('j.id', '=', 'original.job_card_id')->on('j.id', '=', 'credit.job_card_id');
            })
            ->leftJoin('job_card_work_categories as wc', function ($join) use ($dealerId): void {
                $join->on('wc.id', '=', 'j.job_card_work_category_id')
                    ->where(fn ($query) => $query->where('wc.dealer_id', $dealerId)->orWhereNull('wc.dealer_id'));
            })
            ->leftJoin('costs as c', fn ($join) => $join->on('c.id', '=', 'original.item_id')->where('original.item_type', 'cost')->where('c.dealer_id', $dealerId))
            ->where('credit.dealer_id', $dealerId)->where('j.dealer_id', $dealerId)
            ->whereBetween('credit.document_date', [$range->from->toDateString(), $range->to->toDateString()])
            ->get(['original.item_type', 'original.unit_cost_net_snapshot', 'credit_line.quantity',
                'credit_line.net_amount', 'credit_line.return_to_stock', 'j.contact_id',
                'wc.name as category', 'wc.billing_category', 'original.code', 'original.description',
                'c.name as cost_name', 'c.category as cost_category', 'c.category_key']);
        $labour = [];
        $parts = [];
        $internal = [];
        $partsCost = 0.0;
        $warrantyCost = 0.0;
        foreach ([[$rows, 1], [$credits, -1]] as [$lines, $sign]) {
            foreach ($lines as $line) {
                $category = $billing($line);
                $isInternal = in_array($category, ['Internal Work', 'Internal Warranty'], true);
                $amount = $sign * ($sign === 1 ? $net($line) : (float) $line->net_amount);
                if ($line->item_type === 'cost') {
                    $group = $this->labourGroup($line);
                    $label = trim((string) $line->cost_name) ?: (trim((string) $line->description) ?: 'Unspecified labour');
                    if ($isInternal) {
                        $internal[$category][$group][$label] = ($internal[$category][$group][$label] ?? 0) + $amount;
                        if ($category === 'Internal Warranty') {
                            $warrantyCost += $amount;
                        }
                    } else {
                        $labour[$group][$label] = ($labour[$group][$label] ?? 0) + $amount;
                    }
                } elseif ($line->item_type === 'part') {
                    if ($isInternal) {
                        $internal[$category]['Parts']['Job card part sales internal'] = ($internal[$category]['Parts']['Job card part sales internal'] ?? 0) + $amount;
                    } else {
                        $label = $category === 'Retail Work' ? 'Job card part sales retail' : $category;
                        $parts[$label] = ($parts[$label] ?? 0) + $amount;
                        $partsCost += $sign === 1 ? $partCost($line) : ($line->return_to_stock
                            ? -(float) $line->unit_cost_net_snapshot * (float) $line->quantity : 0);
                    }
                }
            }
        }

        return [
            'count' => $rows->reject(fn (object $line): bool => in_array($billing($line), ['Internal Work', 'Internal Warranty'], true))->pluck('id')->unique()->count(),
            'labour_categories' => $this->labourCategories($labour),
            'parts_categories' => $this->categories($parts, true),
            'parts_cost' => round($partsCost, 2),
            'internal_warranty_cost' => round($warrantyCost, 2),
            'internal_categories' => collect($internal)->map(fn (array $groups, string $label): array => [
                'label' => $label, 'categories' => $this->labourCategories($groups),
            ])->values()->all(),
        ];
    }

    private function labourGroup(object $line): string
    {
        $category = $line->code ?: $line->cost_category;

        return match (true) {
            $category === 'Reconditioning' || $line->category_key === 'reconditioning' => 'Reconditioning sales',
            $category === 'Service Aftersales' || $line->category_key === 'service_aftersales' => 'Labour sales',
            default => 'Other labour sales',
        };
    }

    private function labourCategories(array $groups): array
    {
        return collect($groups)->map(function (array $amounts, string $label): array {
            $children = $this->categories($amounts, true);

            return ['label' => $label, 'amount' => array_sum(array_column($children, 'amount')), 'children' => $children];
        })->sortBy('label')->values()->all();
    }

    private function soldPreparation(int $dealerId, Collection $sales): array
    {
        $legacySales = $sales->whereNull('purchase_net');
        $costs = DB::table('applied_costs')->where('dealer_id', $dealerId)->where('status', 'active')
            ->whereIn('vehicle_id', $legacySales->pluck('vehicle_id'))
            ->where(fn ($query) => $query->whereNull('cost_category_key_snapshot')->orWhere('cost_category_key_snapshot', '!=', 'taxes_and_charges'))
            ->get(['vehicle_id', 'amount', 'cost_category_key_snapshot'])->groupBy('vehicle_id');
        $amounts = [];
        $fields = [
            'warranty' => 'warranty_cost_net', 'administration' => 'administration_cost_net',
            'reconditioning' => 'reconditioning_cost_net', 'service_aftersales' => 'aftersales_cost_net',
            'parts' => 'parts_cost_net', 'other' => 'other_cost_net',
        ];
        foreach ($sales as $sale) {
            if ($sale->purchase_net !== null) {
                foreach ($fields as $key => $field) {
                    $label = $this->preparationLabel($key);
                    $amounts[$label] = ($amounts[$label] ?? 0) + (float) $sale->{$field};
                }
            } else {
                foreach ($costs->get($sale->vehicle_id, collect()) as $cost) {
                    $label = $this->preparationLabel($cost->cost_category_key_snapshot);
                    $amounts[$label] = ($amounts[$label] ?? 0) + (float) $cost->amount;
                }
                if ($sale->legacy_preparation === null) {
                    $amounts['Other costs'] = ($amounts['Other costs'] ?? 0) + (float) $sale->costs;
                }
                $amounts['Parts (Internal)'] = ($amounts['Parts (Internal)'] ?? 0) + (float) $sale->parts;
            }
        }

        return $amounts;
    }

    private function preparationLabel(?string $key): string
    {
        return match ($key) {
            'warranty' => 'Warranty', 'administration' => 'Administration',
            'reconditioning' => 'Reconditioning (Internal)', 'service_aftersales' => 'Labour (Internal)',
            'parts' => 'Parts (Internal)', default => 'Other costs',
        };
    }

    private function categories(array $amounts, bool $includeZero = false): array
    {
        return collect($amounts)->map(fn (float|int $amount, string $label): array => [
            'label' => $label, 'amount' => round($amount, 2),
        ])->filter(fn (array $row): bool => $includeZero || abs($row['amount']) > 0.004)->sortBy('label')->values()->all();
    }

    private function group(string $label, array $categories, string $department, int $sign = 1): array
    {
        $children = array_map(fn (array $category): array => isset($category['children'])
            ? $this->group($category['label'], $category['children'], $department, $sign)
            : $this->row($category['label'], $sign * $category['amount'], $department === 'sales' ? $sign * $category['amount'] : 0, $department === 'service' ? $sign * $category['amount'] : 0), $categories);

        return $this->row($label, array_sum(array_column($children, 'total')), array_sum(array_column($children, 'sales')), array_sum(array_column($children, 'service')))
            + ['children' => $children];
    }

    /** @return array{count:int,revenue:float,cost:float} */
    private function counterParts(int $dealerId, DateRange $range): array
    {
        $rows = DB::table('parts_sales as ps')->join('parts_sales_lines as l', 'l.part_sale_id', '=', 'ps.id')
            ->where('ps.dealer_id', $dealerId)->where('ps.status', 'posted')
            ->whereBetween('ps.document_date', [$range->from->toDateString(), $range->to->toDateString()])
            ->get(['ps.id', 'ps.document_type', 'l.net_amount', 'l.quantity', 'l.unit_cost_net_snapshot']);
        $signed = fn (object $row): int => $row->document_type === 'credit_note' ? -1 : 1;

        return [
            'count' => $rows->pluck('id')->unique()->count(),
            'revenue' => round((float) $rows->sum(fn (object $row): float => $signed($row) * (float) $row->net_amount), 2),
            'cost' => round((float) $rows->sum(fn (object $row): float => $signed($row) * (float) $row->quantity * (float) ($row->unit_cost_net_snapshot ?? 0)), 2),
        ];
    }

    /** @return array{count:int,categories:array<int,array{label:string,amount:float}>} */
    private function overheads(int $dealerId, DateRange $range): array
    {
        $rows = DB::table('overheads_transactions as ot')
            ->join('overheads_transactions_lines as l', 'l.transaction_id', '=', 'ot.id')
            ->leftJoin('costs as c', 'c.id', '=', 'l.overhead_id')
            ->where('ot.dealer_id', $dealerId)->where('ot.status', 'posted')
            ->whereBetween('ot.date', [$range->from->toDateString(), $range->to->toDateString()])
            ->get(['ot.id', 'ot.document_type', 'l.net_amount', 'l.total', 'c.name']);
        $categories = $rows->groupBy(fn (object $row): string => trim((string) $row->name) ?: 'Other overheads')
            ->map(fn (Collection $lines, string $label): array => [
                'label' => $label,
                'amount' => round((float) $lines->sum(fn (object $row): float => ($row->document_type === 'credit_note' ? -1 : 1) * (float) ($row->net_amount ?? $row->total ?? 0)), 2),
            ])->filter(fn (array $row): bool => abs($row['amount']) > 0.004)->sortByDesc('amount')->values()->all();

        return ['count' => $rows->pluck('id')->unique()->count(), 'categories' => $categories];
    }

    /** @return array{label:string,total:float,sales:float,service:float} */
    private function row(string $label, float $total, float $sales, float $service): array
    {
        return compact('label') + [
            'total' => round($total, 2),
            'sales' => round($sales, 2),
            'service' => round($service, 2),
        ];
    }

    /** @param Collection<int, array<string, mixed>> $rows */
    private function sum(Collection $rows, string $column = 'total'): float
    {
        return (float) $rows->sum($column);
    }

    /** @param Collection<int, array<string, mixed>> $rows */
    private function totals(Collection $rows): array
    {
        return [
            'total' => round($this->sum($rows), 2),
            'sales' => round($this->sum($rows, 'sales'), 2),
            'service' => round($this->sum($rows, 'service'), 2),
        ];
    }
}
