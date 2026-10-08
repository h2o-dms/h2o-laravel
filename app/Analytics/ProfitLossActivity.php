<?php

namespace App\Analytics;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Period purchases, preparation and stock movement used by the legacy Profit & Loss report. */
final class ProfitLossActivity
{
    public function values(int $dealerId, DateRange $range): array
    {
        $purchases = $this->vehicles($dealerId)
            ->join('vehicle_types as vt', fn ($join) => $join->on('vt.id', '=', 'v.type_id')->where('vt.dealer_id', $dealerId)->where('vt.status', 'active'))
            ->whereBetween('v.date_bought', [$range->from->format('Y-m-d H:i:s'), $range->to->format('Y-m-d H:i:s')])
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
        $legacyCredits = DB::table('sales as s')->join('vehicles as v', 'v.id', '=', 's.vehicle_id')
            ->join('vehicle_types as vt', fn ($join) => $join->on('vt.id', '=', 'v.type_id')->where('vt.dealer_id', $dealerId)->where('vt.status', 'active'))
            ->where('s.dealer_id', $dealerId)->where('v.dealer_id', $dealerId)->where('s.status', 'credited')
            ->whereIn('v.status', ['credited', 'archived'])
            ->whereBetween('s.date', [$range->from->format('Y-m-d H:i:s'), $range->to->format('Y-m-d H:i:s')])
            ->get(['vt.name', 's.retail_price', 's.vat']);
        foreach ($legacyCredits as $credit) {
            $purchaseAmounts[$credit->name] = ($purchaseAmounts[$credit->name] ?? 0) - abs((float) $credit->retail_price) + abs((float) $credit->vat);
        }
        $partPurchases = DB::table('parts_purchases as p')->join('parts_purchases_lines as l', 'l.purchase_id', '=', 'p.id')
            ->where('p.dealer_id', $dealerId)->where('p.status', 'posted')
            ->whereBetween('p.document_date', [$range->from->toDateString(), $range->to->toDateString()])
            ->selectRaw("SUM(CASE WHEN p.type = 'credit_note' THEN -ABS(l.net_amount) ELSE l.net_amount END) amount")
            ->value('amount');
        $opening = $this->stock($dealerId, $range, true);
        $closing = $this->stock($dealerId, $range, false);

        return [
            'vehicle_purchases' => $this->categories($purchaseAmounts),
            'parts_purchases' => (float) $partPurchases,
            'preparation' => $this->preparation($dealerId, $range),
            'opening_stock' => $opening, 'closing_stock' => $closing, 'stock_movement' => $opening - $closing,
        ];
    }

    private function stock(int $dealerId, DateRange $range, bool $opening): float
    {
        $cutoff = $opening ? $range->from->format('Y-m-d H:i:s') : $range->to->format('Y-m-d H:i:s');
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
                        $returned->where('v.status', 'archived')->where(function ($query) use ($dealerId): void {
                            $query->whereExists(function ($credits) use ($dealerId): void {
                                $credits->selectRaw('1')->from('vehicle_supplier_credit_notes as credit')
                                    ->whereColumn('credit.vehicle_id', 'v.id')->where('credit.dealer_id', $dealerId);
                            })->orWhereExists(function ($credits) use ($dealerId): void {
                                $credits->selectRaw('1')->from('sales as credit')->whereColumn('credit.vehicle_id', 'v.id')
                                    ->where('credit.dealer_id', $dealerId)->where('credit.status', 'credited');
                            });
                        });
                    });
            });
    }

    private function preparation(int $dealerId, DateRange $range): array
    {
        $rows = DB::table('applied_costs as ac')
            ->join('costs as c', fn ($join) => $join->on('c.id', '=', 'ac.cost_id')->where('c.dealer_id', $dealerId))
            ->where('ac.dealer_id', $dealerId)->where('ac.status', 'active')
            // Applied costs retain their UTC timestamps; the selected period is in the dealer display timezone.
            ->whereBetween('ac.date_applied', [$range->startUtc(), $range->endUtc()])
            ->get(['ac.amount', 'c.category']);
        $amounts = ['Labour (Internal)' => 0.0, 'Reconditioning (Internal)' => 0.0, 'Parts (Internal)' => 0.0];
        foreach ($rows as $row) {
            $label = match ($row->category) {
                'Service Aftersales' => 'Labour (Internal)',
                'Reconditioning' => 'Reconditioning (Internal)',
                'Parts' => 'Parts (Internal)',
                default => null,
            };
            if ($label !== null) {
                $amounts[$label] += (float) $row->amount;
            }
        }
        $jobs = DB::table('job_cards as j')
            ->join('job_cards_lines as l', fn ($join) => $join->on('l.job_card_id', '=', 'j.id')->where('l.item_type', 'part'))
            ->where('j.dealer_id', $dealerId)->where('j.status', 'closed')->where('j.vehicle_id', '>', 0)
            ->where(fn ($query) => $query->whereNull('j.contact_id')->orWhere('j.contact_id', 0))
            ->whereBetween(DB::raw('COALESCE(j.closure_document_date, DATE(j.date))'), [$range->from->toDateString(), $range->to->toDateString()])
            ->get(['l.net_amount_snapshot', 'l.total']);
        $amounts['Parts (Internal)'] += (float) $jobs->sum(fn (object $line): float => (float) ($line->net_amount_snapshot ?? $line->total ?? 0));

        return $this->categories($amounts);
    }

    private function categories(array $amounts): array
    {
        return collect($amounts)->map(fn (float|int $amount, string $label): array => [
            'label' => $label, 'amount' => $amount,
        ])->sortBy('label')->values()->all();
    }
}
