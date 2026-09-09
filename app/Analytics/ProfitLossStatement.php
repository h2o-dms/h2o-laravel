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
            $this->row('Vehicle sales', $vehicle['revenue'], $vehicle['revenue'], 0),
            $this->row('Finance subsidy', $vehicle['finance_subsidy'], $vehicle['finance_subsidy'], 0),
            $this->row('Workshop labour', $workshop['labour_revenue'], 0, $workshop['labour_revenue']),
            $this->row('Workshop parts', $workshop['parts_revenue'], 0, $workshop['parts_revenue']),
            $this->row('Counter parts', $parts['revenue'], 0, $parts['revenue']),
        ]);
        $costOfSales = collect([
            $this->row('Vehicles sold: acquisition cost', -$vehicle['purchase_cost'], -$vehicle['purchase_cost'], 0),
            $this->row('Vehicles sold: taxes and charges', -$vehicle['taxes_and_charges'], -$vehicle['taxes_and_charges'], 0),
            $this->row('Vehicles sold: preparation and other costs', -$vehicle['preparation_costs'], -$vehicle['preparation_costs'], 0),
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
            'source_counts' => [
                'vehicle_sales' => $vehicle['count'],
                'job_cards' => $workshop['count'],
                'part_documents' => $parts['count'],
                'overhead_documents' => $overheads['count'],
            ],
        ];
    }

    /** @return array<string, float|int> */
    private function vehicleSales(int $dealerId, DateRange $range): array
    {
        $costs = DB::table('applied_costs')->where('dealer_id', $dealerId)->where('status', 'active')
            ->selectRaw("vehicle_id,
                SUM(CASE WHEN cost_category_key_snapshot = 'taxes_and_charges' THEN amount ELSE 0 END) taxes,
                SUM(CASE WHEN cost_category_key_snapshot <> 'taxes_and_charges' OR cost_category_key_snapshot IS NULL THEN amount ELSE 0 END) preparation")
            ->groupBy('vehicle_id');
        $sales = DB::table('sales as s')->join('vehicles as v', 'v.id', '=', 's.vehicle_id')
            ->leftJoin('sale_financials as sf', 'sf.sale_id', '=', 's.id')
            ->leftJoinSub($costs, 'legacy_costs', 'legacy_costs.vehicle_id', '=', 's.vehicle_id')
            ->where('s.dealer_id', $dealerId)
            ->where(fn ($query) => $query->where('s.status', 'sold')->orWhereNotNull('s.financial_document_id'))
            ->whereBetween('s.date', [$range->startUtc(), $range->endUtc()])
            ->get([
                's.id', 's.retail_price', 's.net_invoice', 's.vat', 's.costs', 's.parts', 's.finance_subsidy',
                'v.purchase_price', 'v.vat as purchase_vat', 'legacy_costs.taxes as legacy_taxes',
                'legacy_costs.preparation as legacy_preparation', 'sf.invoice_net', 'sf.finance_subsidy as snapshot_subsidy',
                'sf.purchase_net', 'sf.taxes_and_charges_net', 'sf.warranty_cost_net',
                'sf.administration_cost_net', 'sf.reconditioning_cost_net', 'sf.aftersales_cost_net',
                'sf.parts_cost_net', 'sf.other_cost_net',
            ]);

        $credits = DB::table('vehicle_sale_credit_notes')->where('dealer_id', $dealerId)
            ->whereBetween('document_date', [$range->from->toDateString(), $range->to->toDateString()])
            ->sum('net_total');

        return [
            'count' => $sales->count(),
            'revenue' => round((float) $sales->sum(fn (object $sale): float => (float) (
                $sale->invoice_net ?? $sale->net_invoice ?? ((float) $sale->retail_price - (float) $sale->vat)
            )) - (float) $credits, 2),
            'finance_subsidy' => round((float) $sales->sum(fn (object $sale): float => (float) (
                $sale->snapshot_subsidy ?? $sale->finance_subsidy ?? 0
            )), 2),
            'purchase_cost' => round((float) $sales->sum(fn (object $sale): float => (float) (
                $sale->purchase_net ?? ((float) $sale->purchase_price - (float) $sale->purchase_vat)
            )), 2),
            'taxes_and_charges' => round((float) $sales->sum(fn (object $sale): float => (float) (
                $sale->taxes_and_charges_net ?? $sale->legacy_taxes ?? 0
            )), 2),
            'preparation_costs' => round((float) $sales->sum(function (object $sale): float {
                if ($sale->purchase_net !== null) {
                    return (float) $sale->warranty_cost_net
                        + (float) $sale->administration_cost_net
                        + (float) $sale->reconditioning_cost_net
                        + (float) $sale->aftersales_cost_net
                        + (float) $sale->parts_cost_net
                        + (float) $sale->other_cost_net;
                }

                return (float) ($sale->legacy_preparation ?? $sale->costs ?? 0) + (float) ($sale->parts ?? 0);
            }), 2),
        ];
    }

    /** @return array<string, float|int> */
    private function workshop(int $dealerId, DateRange $range): array
    {
        $rows = DB::table('job_cards as j')
            ->join('job_cards_lines as l', 'l.job_card_id', '=', 'j.id')
            ->leftJoin('job_card_work_categories as wc', 'wc.id', '=', 'j.job_card_work_category_id')
            ->leftJoin('parts_extras as pe', function ($join): void {
                $join->on('pe.id', '=', 'l.item_id')->where('l.item_type', '=', 'part');
            })
            ->where('j.dealer_id', $dealerId)->where('j.status', 'closed')
            ->whereBetween(DB::raw('COALESCE(j.closure_document_date, DATE(j.date))'), [
                $range->from->toDateString(),
                $range->to->toDateString(),
            ])
            ->select([
                'j.id', 'wc.name as category', 'l.item_type', 'l.qty', 'l.total',
                'l.net_amount_snapshot', 'l.unit_cost_net_snapshot', 'pe.cost_price',
            ])->get();
        $external = $rows->reject(fn (object $line): bool => in_array($line->category, ['Internal Work', 'Internal Warranty'], true));
        $internalWarranty = $rows->where('category', 'Internal Warranty');
        $net = fn (object $line): float => (float) ($line->net_amount_snapshot ?? $line->total ?? 0);
        $partCost = fn (object $line): float => (float) ($line->unit_cost_net_snapshot ?? $line->cost_price ?? 0) * (float) $line->qty;
        $credits = DB::table('job_card_credit_notes as credit')
            ->join('job_card_credit_note_lines as credit_line', 'credit_line.job_card_credit_note_id', '=', 'credit.id')
            ->join('job_cards_lines as original', 'original.id', '=', 'credit_line.job_card_line_id')
            ->where('credit.dealer_id', $dealerId)
            ->whereBetween('document_date', [$range->from->toDateString(), $range->to->toDateString()])
            ->get(['original.item_type', 'original.unit_cost_net_snapshot', 'credit_line.quantity',
                'credit_line.net_amount', 'credit_line.return_to_stock']);
        $labourRevenue = (float) $external->where('item_type', 'cost')->sum($net)
            - (float) $credits->where('item_type', 'cost')->sum('net_amount');
        $partsRevenue = (float) $external->where('item_type', 'part')->sum($net)
            - (float) $credits->where('item_type', 'part')->sum('net_amount');
        $creditedPartsCost = (float) $credits->where('item_type', 'part')->where('return_to_stock', true)
            ->sum(fn (object $line): float => (float) ($line->unit_cost_net_snapshot ?? 0) * (float) $line->quantity);

        return [
            'count' => $external->pluck('id')->unique()->count(),
            'labour_revenue' => round($labourRevenue, 2),
            'parts_revenue' => round($partsRevenue, 2),
            'parts_cost' => round((float) $external->where('item_type', 'part')->sum($partCost) - $creditedPartsCost, 2),
            'internal_warranty_cost' => round(
                (float) $internalWarranty->where('item_type', 'cost')->sum($net),
                2,
            ),
        ];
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
