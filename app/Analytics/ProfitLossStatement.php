<?php

namespace App\Analytics;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ProfitLossStatement
{
    public function build(int $dealerId, DateRange $range): array
    {
        $vehicle = $this->vehicleSales($dealerId, $range);
        $workshop = $this->workshop($dealerId, $range);
        $parts = $this->counterParts($dealerId, $range);
        $inventory = app(ProfitLossActivity::class)->values($dealerId, $range);
        $overheads = $this->overheads($dealerId, $range);
        $transactionSales = $this->overheads($dealerId, $range, 'sales');
        $transactionSalesTotal = array_sum(array_column($transactionSales['categories'], 'amount'));
        $income = [
            $this->group('Vehicle sales', $vehicle['categories'], 'sales'),
            $this->row('Finance subsidy', $vehicle['subsidy'], $vehicle['subsidy'], 0),
            $this->group('Workshop labour', $workshop['labour'], 'service'),
            $this->group('Workshop parts', $workshop['parts'], 'service'),
            $this->row('Counter parts', $parts['total'], 0, $parts['total']),
            $this->row('Transaction sales', $transactionSalesTotal, 0, 0) + ['children' => array_map(fn ($row) => $this->row($row['label'], $row['amount'], 0, 0), $transactionSales['categories'])],
        ];
        $costs = [
            $this->group('Vehicle purchases', $inventory['vehicle_purchases'], 'sales'),
            $this->row('Parts purchased', $inventory['parts_purchases'], 0, $inventory['parts_purchases']),
            $this->group('Vehicle preparation costs', $inventory['preparation'], 'sales'),
            $this->row('Vehicle stock movement', $inventory['stock_movement'], $inventory['stock_movement'], 0),
        ];
        $salesIncome = array_sum(array_column($vehicle['categories'], 'amount')) + $vehicle['subsidy'];
        $serviceIncome = array_sum(array_column($workshop['labour'], 'amount')) + array_sum(array_column($workshop['parts'], 'amount')) + $parts['total'];
        $salesCost = array_sum(array_column($inventory['vehicle_purchases'], 'amount')) + array_sum(array_column($inventory['preparation'], 'amount')) + $inventory['stock_movement'];
        $serviceCost = $inventory['parts_purchases'];
        $salesGross = $salesIncome - $salesCost;
        $serviceGross = $serviceIncome - $serviceCost;
        $gross = $salesGross + $serviceGross + $transactionSalesTotal;
        $overheadTotal = array_sum(array_column($overheads['categories'], 'amount'));
        $overheadRows = array_map(fn (array $category): array => $this->row($category['label'], $category['amount'], $category['amount'], $category['amount']), $overheads['categories']);

        return [
            'range' => $range->data(),
            'has_activity' => $salesIncome + $serviceIncome + $transactionSalesTotal != 0 || $salesCost + $serviceCost != 0 || $overheadTotal != 0,
            'methodology' => [
                'This report follows the legacy Profit & Loss calculation.',
                'Vehicle sales exclude taxes and charges and use the legacy margin or qualifying VAT calculation (23%).',
                'Labour and reconditioning include closed customer and internal job cards, grouped by service.',
                'Cost of Sales includes period purchases, vehicle preparation and opening stock less closing stock.',
                'Internal job card parts appear in workshop income and vehicle preparation, as in the legacy report.',
                'Shared overheads are deducted from each department when compared separately.',
            ],
            'sections' => [
                $this->section('income', 'Income', $income, $salesIncome + $serviceIncome + $transactionSalesTotal, $salesIncome, $serviceIncome),
                $this->section('cost_of_sales', 'Cost of Sales', $costs, $salesCost + $serviceCost, $salesCost, $serviceCost),
                $this->section('gross_profit', 'Gross Profit', [], $gross, $salesGross, $serviceGross),
                $this->section('overheads', 'Transaction purchases', $overheadRows, $overheadTotal, $overheadTotal, $overheadTotal),
                $this->section('net_profit', 'Net Profit', [], $gross - $overheadTotal, $salesGross - $overheadTotal, $serviceGross - $overheadTotal),
            ],
            'activity' => [[
                'key' => 'stock_balances', 'label' => 'Stock balances',
                'description' => 'Vehicle purchase values excluding VAT at the start and end of the period. Opening stock less closing stock is included in Cost of Sales.',
                'rows' => [
                    $this->row('Opening stock', $inventory['opening_stock'], $inventory['opening_stock'], 0),
                    $this->row('Closing stock', $inventory['closing_stock'], $inventory['closing_stock'], 0),
                ],
            ]],
            'source_counts' => ['vehicle_sales' => $vehicle['count'], 'job_cards' => $workshop['count'], 'part_documents' => $parts['count'], 'overhead_documents' => $overheads['count']],
        ];
    }

    private function vehicleSales(int $dealerId, DateRange $range): array
    {
        $costs = DB::table('applied_costs as ac')->join('costs as c', fn ($join) => $join->on('c.id', '=', 'ac.cost_id')->where('c.dealer_id', $dealerId))
            ->where('ac.dealer_id', $dealerId)->where('ac.status', '!=', 'deleted')
            ->selectRaw("ac.vehicle_id,
                SUM(CASE WHEN c.category = 'Taxes & Charges' THEN ac.amount ELSE 0 END) taxes_net,
                SUM(CASE WHEN c.category = 'Taxes & Charges' THEN ac.amount + ac.vat ELSE 0 END) taxes_gross,
                SUM(CASE WHEN c.category = 'Warranty' THEN ac.amount ELSE 0 END) warranty")
            ->groupBy('ac.vehicle_id');
        $sales = DB::table('sales as s')->join('vehicles as v', 'v.id', '=', 's.vehicle_id')
            ->join('vehicle_types as vt', fn ($join) => $join->on('vt.id', '=', 'v.type_id')->where('vt.dealer_id', $dealerId)->where('vt.status', 'active'))
            ->leftJoin('vat_types as vat', fn ($join) => $join->on('vat.id', '=', 'v.vat_type_id')->where('vat.dealer_id', $dealerId))
            ->leftJoinSub($costs, 'costs', 'costs.vehicle_id', '=', 'v.id')
            ->where('s.dealer_id', $dealerId)->where('v.dealer_id', $dealerId)->where('s.status', 'sold')->where('v.status', 'sold')
            ->whereBetween('s.date', [$range->from->format('Y-m-d H:i:s'), $range->to->format('Y-m-d H:i:s')])
            ->get(['s.retail_price', 's.finance_subsidy', 'v.purchase_price', 'vt.name', 'vat.scheme', 'costs.taxes_net', 'costs.taxes_gross', 'costs.warranty']);
        $amounts = [];
        $subsidy = 0.0;
        foreach ($sales as $sale) {
            $gross = (float) $sale->retail_price;
            $tax = (float) $sale->taxes_gross;
            $warranty = (float) $sale->warranty;
            $margin = $gross - (float) $sale->taxes_net - $warranty - (float) $sale->purchase_price;
            $net = $sale->scheme === 'margin'
                ? $gross - $tax - max(0, $margin - $margin / 1.23)
                : ($gross - $tax - $warranty) / 1.23;
            $amounts[$sale->name] = ($amounts[$sale->name] ?? 0) + $net;
            $subsidy += max(0, (float) $sale->finance_subsidy);
        }
        $credits = DB::table('vehicle_sale_credit_notes as credit')->join('sales as s', 's.id', '=', 'credit.sale_id')
            ->join('vehicles as v', 'v.id', '=', 's.vehicle_id')
            ->join('vehicle_types as vt', fn ($join) => $join->on('vt.id', '=', 'v.type_id')->where('vt.dealer_id', $dealerId)->where('vt.status', 'active'))
            ->where('credit.dealer_id', $dealerId)->where('s.dealer_id', $dealerId)->where('v.dealer_id', $dealerId)
            ->whereBetween('credit.document_date', [$range->from->toDateString(), $range->to->toDateString()])->get(['vt.name', 'credit.net_total']);
        foreach ($credits as $credit) {
            $amounts[$credit->name] = ($amounts[$credit->name] ?? 0) - (float) $credit->net_total;
        }

        return ['count' => $sales->count(), 'categories' => $this->categories($amounts), 'subsidy' => $subsidy];
    }

    private function workshop(int $dealerId, DateRange $range): array
    {
        $rows = DB::table('job_cards as j')->join('job_cards_lines as l', 'l.job_card_id', '=', 'j.id')
            ->leftJoin('costs as c', fn ($join) => $join->on('c.id', '=', 'l.item_id')->where('c.dealer_id', $dealerId))
            ->where('j.dealer_id', $dealerId)->where('j.status', 'closed')->where('j.archived', false)
            ->whereBetween(DB::raw('COALESCE(j.closure_document_date, DATE(j.date))'), [$range->from->toDateString(), $range->to->toDateString()])
            ->get(['j.id', 'j.total as job_total', 'j.contact_id', 'j.vehicle_id', 'j.closure_net_total', 'l.item_type', 'l.total', 'l.net_amount_snapshot', 'l.code', 'c.name', 'c.category']);
        $labour = [];
        $parts = ['Job card part sales retail' => 0.0, 'Job card part sales internal' => 0.0];
        $apply = function (object $line, float $amount) use (&$labour, &$parts): void {
            if ($line->item_type === 'part') {
                $label = (int) $line->contact_id > 0 ? 'Job card part sales retail' : 'Job card part sales internal';
                $parts[$label] += $amount;
            } else {
                $category = $line->code ?: $line->category;
                if (($line->closure_net_total ?? $line->job_total) == 0 || ! $line->name || $category !== $line->category) {
                    return;
                }
                $group = match ($category) {
                    'Service Aftersales' => 'Labour sales', 'Reconditioning' => 'Reconditioning sales', default => null,
                };
                if ($group !== null) {
                    $labour[$group][$line->name] = ($labour[$group][$line->name] ?? 0) + $amount;
                }
            }
        };
        foreach ($rows as $line) {
            $apply($line, (float) ($line->net_amount_snapshot ?? $line->total));
        }
        $credits = DB::table('job_card_credit_notes as credit')->join('job_card_credit_note_lines as cl', 'cl.job_card_credit_note_id', '=', 'credit.id')
            ->join('job_cards_lines as l', 'l.id', '=', 'cl.job_card_line_id')
            ->join('job_cards as j', fn ($join) => $join->on('j.id', '=', 'l.job_card_id')->on('j.id', '=', 'credit.job_card_id'))
            ->leftJoin('costs as c', fn ($join) => $join->on('c.id', '=', 'l.item_id')->where('c.dealer_id', $dealerId))
            ->where('credit.dealer_id', $dealerId)->where('j.dealer_id', $dealerId)
            ->whereBetween('credit.document_date', [$range->from->toDateString(), $range->to->toDateString()])
            ->get(['j.total as job_total', 'j.closure_net_total', 'j.contact_id', 'l.item_type', 'l.code', 'c.name', 'c.category', 'cl.net_amount']);
        foreach ($credits as $line) {
            $apply($line, -(float) $line->net_amount);
        }
        $groups = collect($labour)->map(fn (array $amounts, string $label): array => [
            'label' => $label, 'amount' => array_sum($amounts), 'children' => $this->categories($amounts),
        ])->sortBy('label')->values()->all();

        return ['count' => $rows->pluck('id')->unique()->count(), 'labour' => $groups, 'parts' => $this->categories($parts)];
    }

    private function counterParts(int $dealerId, DateRange $range): array
    {
        $rows = DB::table('parts_sales as s')->join('parts_sales_lines as l', 'l.part_sale_id', '=', 's.id')
            ->where('s.dealer_id', $dealerId)->where('s.status', 'posted')->where('s.document_type', '!=', 'quote')
            ->whereBetween('s.document_date', [$range->from->toDateString(), $range->to->toDateString()])
            ->get(['s.id', 's.document_type', 'l.legacy_net_amount', 'l.net_amount']);

        return ['count' => $rows->pluck('id')->unique()->count(), 'total' => (float) $rows->sum(function (object $line): float {
            $amount = (float) ($line->legacy_net_amount ?? $line->net_amount);

            return $line->document_type === 'credit_note' ? -abs($amount) : $amount;
        })];
    }

    private function overheads(int $dealerId, DateRange $range, string $direction = 'purchase'): array
    {
        $rows = DB::table('overheads_transactions as t')->join('overheads_transactions_lines as l', 'l.transaction_id', '=', 't.id')
            ->join('costs as c', fn ($join) => $join->on('c.id', '=', 'l.overhead_id')->where('c.dealer_id', $dealerId)->whereIn('c.category', ['Overheads', 'Transactions']))
            ->where('t.dealer_id', $dealerId)->where('t.status', 'posted')->where('t.transaction_type', $direction)
            ->whereBetween('t.date', [$range->from->format('Y-m-d H:i:s'), $range->to->format('Y-m-d H:i:s')])
            ->get(['t.id', 't.document_type', 'l.total', 'l.net_amount', 'c.name']);
        $amounts = $rows->groupBy('name')->map(fn (Collection $lines): float => (float) $lines->sum(function (object $line): float {
            $amount = (float) ($line->net_amount ?? $line->total);

            return $line->document_type === 'credit_note' ? -abs($amount) : $amount;
        }))->all();

        return ['count' => $rows->pluck('id')->unique()->count(), 'categories' => $this->categories($amounts)];
    }

    private function categories(array $amounts): array
    {
        return collect($amounts)->map(fn (float|int $amount, string $label): array => [
            'label' => str_replace('â‚¬', '€', trim($label)), 'amount' => $amount,
        ])->sortBy('label')->values()->all();
    }

    private function group(string $label, array $categories, string $department): array
    {
        $children = array_map(fn (array $category): array => isset($category['children'])
            ? $this->group($category['label'], $category['children'], $department)
            : $this->row($category['label'], $category['amount'], $department === 'sales' ? $category['amount'] : 0, $department === 'service' ? $category['amount'] : 0), $categories);
        $total = array_sum(array_column($categories, 'amount'));

        return $this->row($label, $total, $department === 'sales' ? $total : 0, $department === 'service' ? $total : 0) + ['children' => $children];
    }

    private function section(string $key, string $label, array $rows, float $total, float $sales, float $service): array
    {
        return compact('key', 'label', 'rows') + ['totals' => ['total' => round($total, 2), 'sales' => round($sales, 2), 'service' => round($service, 2)]];
    }

    private function row(string $label, float $total, float $sales, float $service): array
    {
        return ['label' => $label, 'total' => round($total, 2), 'sales' => round($sales, 2), 'service' => round($service, 2)];
    }
}
