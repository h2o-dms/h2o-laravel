<?php

namespace App\Analytics;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Purchases and internal transfers complement the statement; they are not additional expenses. */
final class ProfitLossActivity
{
    public function build(int $dealerId, DateRange $range, array $internalCategories): array
    {
        $purchases = $this->vehicles($dealerId)
            ->leftJoin('vehicle_types as vt', fn ($join) => $join->on('vt.id', '=', 'v.type_id')->where('vt.dealer_id', $dealerId))
            ->whereBetween('v.date_bought', [$range->startUtc(), $range->endUtc()])
            ->get(['vt.name', 'v.purchase_price', 'v.vat']);
        $purchaseAmounts = [];
        foreach ($purchases as $purchase) {
            $label = trim((string) $purchase->name) ?: 'Unspecified vehicle type';
            $purchaseAmounts[$label] = ($purchaseAmounts[$label] ?? 0) + (float) $purchase->purchase_price - (float) $purchase->vat;
        }
        $supplierCredits = DB::table('vehicle_supplier_credit_notes as credit')
            ->join('vehicles as v', 'v.id', '=', 'credit.vehicle_id')
            ->leftJoin('vehicle_types as vt', fn ($join) => $join->on('vt.id', '=', 'v.type_id')->where('vt.dealer_id', $dealerId))
            ->where('credit.dealer_id', $dealerId)->where('v.dealer_id', $dealerId)
            ->whereBetween('credit.document_date', [$range->from->toDateString(), $range->to->toDateString()])
            ->get(['vt.name', 'credit.net_total']);
        foreach ($supplierCredits as $credit) {
            $label = trim((string) $credit->name) ?: 'Unspecified vehicle type';
            $purchaseAmounts[$label] = ($purchaseAmounts[$label] ?? 0) - (float) $credit->net_total;
        }
        $partPurchases = DB::table('parts_purchases as p')->join('parts_purchases_lines as l', 'l.purchase_id', '=', 'p.id')
            ->where('p.dealer_id', $dealerId)->where('p.status', 'posted')
            ->whereBetween('p.document_date', [$range->from->toDateString(), $range->to->toDateString()])
            ->selectRaw("SUM(CASE WHEN p.type = 'credit_note' THEN -ABS(l.net_amount) ELSE l.net_amount END) amount")
            ->value('amount');
        $opening = $this->stock($dealerId, $range, true);
        $closing = $this->stock($dealerId, $range, false);

        $internalRows = collect($internalCategories)->map(fn (array $category): array => $this->group($category['label'], $category['categories'], 'service'))->all();

        return [
            [
                'key' => 'purchases_stock', 'label' => 'Purchases, preparation & stock movement',
                'description' => 'Activity in the selected period. Purchases and opening/closing stock are shown for reference. Profit above uses the costs of vehicles and parts sold; these figures are not added again.',
                'rows' => [
                    $this->group('Vehicle purchases', $this->categories($purchaseAmounts), 'sales'),
                    $this->row('Parts purchased', (float) $partPurchases, 'service'),
                    $this->group('Vehicle preparation costs', $this->preparation($dealerId, $range), 'sales'),
                    $this->row('Opening stock', $opening, 'sales'),
                    $this->row('Closing stock', $closing, 'sales'),
                    $this->row('Vehicle stock movement', $opening - $closing, 'sales'),
                ],
            ],
            [
                'key' => 'internal_workshop', 'label' => 'Internal workshop activity',
                'description' => 'Internal labour, reconditioning and parts transferred to stock or warranty work. Internal transfers are not customer income; preparation is included in vehicle costs and warranty labour is shown in Cost of Sales.',
                'rows' => $internalRows,
            ],
        ];
    }

    private function stock(int $dealerId, DateRange $range, bool $opening): float
    {
        $cutoff = $opening ? $range->startUtc() : $range->endUtc();
        $date = $opening ? $range->from->toDateString() : $range->to->toDateString();
        $operator = $opening ? '<' : '<=';

        return round((float) $this->vehicles($dealerId)
            ->where('v.date_bought', $operator, $cutoff)
            ->whereNotExists(function ($query) use ($dealerId, $cutoff, $operator): void {
                $query->selectRaw('1')->from('sales as s')->whereColumn('s.vehicle_id', 'v.id')
                    ->where('s.dealer_id', $dealerId)->where('s.date', $operator, $cutoff)
                    ->where(fn ($q) => $q->whereIn('s.status', ['sold', 'credited'])->orWhereNotNull('s.financial_document_id'));
            })
            ->whereNotExists(function ($credits) use ($dealerId, $date, $operator): void {
                $credits->selectRaw('1')->from('vehicle_supplier_credit_notes as credit')
                    ->whereColumn('credit.vehicle_id', 'v.id')->where('credit.dealer_id', $dealerId)
                    ->where('credit.document_date', $operator, $date);
            })
            ->selectRaw('SUM(COALESCE(v.purchase_price, 0) - COALESCE(v.vat, 0)) amount')->value('amount'), 2);
    }

    private function vehicles(int $dealerId): Builder
    {
        return DB::table('vehicles as v')->where('v.dealer_id', $dealerId)
            ->where(function ($query) use ($dealerId): void {
                $query->whereIn('v.status', ['stock', 'booked', 'awaiting invoice', 'awaiting approval', 'sold', 'credited'])
                    ->orWhere(function ($returned) use ($dealerId): void {
                        $returned->where('v.status', 'archived')->whereExists(function ($credits) use ($dealerId): void {
                            $credits->selectRaw('1')->from('vehicle_supplier_credit_notes as credit')
                                ->whereColumn('credit.vehicle_id', 'v.id')->where('credit.dealer_id', $dealerId);
                        });
                    });
            });
    }

    private function preparation(int $dealerId, DateRange $range): array
    {
        $rows = DB::table('applied_costs as ac')
            ->leftJoin('costs as c', fn ($join) => $join->on('c.id', '=', 'ac.cost_id')->where('c.dealer_id', $dealerId))
            ->where('ac.dealer_id', $dealerId)->where('ac.status', 'active')
            ->whereBetween('ac.date_applied', [$range->startUtc(), $range->endUtc()])
            ->get(['ac.amount', 'ac.cost_category_key_snapshot', 'c.category_key', 'c.category']);
        $amounts = ['Labour (Internal)' => 0.0, 'Reconditioning (Internal)' => 0.0, 'Parts (Internal)' => 0.0];
        foreach ($rows as $row) {
            $key = $row->cost_category_key_snapshot ?? $row->category_key;
            $label = match (true) {
                $key === 'service_aftersales' || $row->category === 'Service Aftersales' => 'Labour (Internal)',
                $key === 'reconditioning' || $row->category === 'Reconditioning' => 'Reconditioning (Internal)',
                $key === 'parts' || $row->category === 'Parts' => 'Parts (Internal)',
                default => null,
            };
            if ($label !== null) {
                $amounts[$label] += (float) $row->amount;
            }
        }
        $jobs = DB::table('job_cards as j')
            ->leftJoin('job_card_work_categories as wc', function ($join) use ($dealerId): void {
                $join->on('wc.id', '=', 'j.job_card_work_category_id')
                    ->where(fn ($query) => $query->where('wc.dealer_id', $dealerId)->orWhereNull('wc.dealer_id'));
            })
            ->leftJoin('job_cards_lines as l', fn ($join) => $join->on('l.job_card_id', '=', 'j.id')->where('l.item_type', 'part'))
            ->where('j.dealer_id', $dealerId)->where('j.status', 'closed')->where('j.vehicle_id', '>', 0)
            ->where(fn ($query) => $query->whereNull('j.warranty_partner_id')->orWhere('j.warranty_partner_id', 0))
            ->where(function ($query): void {
                $query->whereRaw("COALESCE(wc.billing_category, wc.name) = 'Internal Work'")
                    ->orWhere(fn ($legacy) => $legacy->whereNull('wc.id')->where(fn ($q) => $q->whereNull('j.contact_id')->orWhere('j.contact_id', 0)));
            })
            ->whereBetween(DB::raw('COALESCE(j.closure_document_date, DATE(j.date))'), [$range->from->toDateString(), $range->to->toDateString()])
            ->get(['j.id', 'j.closure_parts_cost_net', 'l.net_amount_snapshot', 'l.total'])->groupBy('id');
        // Native jobs store acquisition cost once per closure; imported jobs retain legacy part line totals.
        $amounts['Parts (Internal)'] += (float) $jobs->sum(fn (Collection $lines): float => $lines->first()->closure_parts_cost_net !== null
                ? (float) $lines->first()->closure_parts_cost_net
                : (float) $lines->sum(fn (object $line): float => (float) ($line->net_amount_snapshot ?? $line->total ?? 0)));

        return $this->categories($amounts);
    }

    private function categories(array $amounts): array
    {
        return collect($amounts)->map(fn (float|int $amount, string $label): array => [
            'label' => $label, 'amount' => round($amount, 2),
        ])->sortBy('label')->values()->all();
    }

    private function group(string $label, array $categories, string $department): array
    {
        $children = array_map(fn (array $category): array => $this->row($category['label'], $category['amount'], $department)
            + (isset($category['children']) ? ['children' => array_map(fn (array $child): array => $this->row($child['label'], $child['amount'], $department), $category['children'])] : []), $categories);

        return $this->row($label, array_sum(array_column($children, 'total')), $department) + ['children' => $children];
    }

    private function row(string $label, float $amount, string $department): array
    {
        return ['label' => $label, 'total' => round($amount, 2),
            'sales' => $department === 'sales' ? round($amount, 2) : 0.0,
            'service' => $department === 'service' ? round($amount, 2) : 0.0];
    }
}
