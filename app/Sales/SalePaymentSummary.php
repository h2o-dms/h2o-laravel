<?php

namespace App\Sales;

use App\Models\ContactDeposit;
use App\Models\Sale;
use App\Sales\Financials\DecimalMoney;
use Carbon\CarbonImmutable;

final class SalePaymentSummary
{
    public static function forSale(Sale $sale, string $gross): array
    {
        $sale->loadMissing('extra.tradeVehicle');
        $legacy = collect($sale->extra?->deposit_payments ?? [])->filter(fn ($row) => is_array($row) && ($row['received'] ?? true));
        $ids = $legacy->map(fn ($row) => (int) ($row['deposit_id'] ?? $row['depositId'] ?? 0))->filter()->all();
        $receipts = ContactDeposit::query()->forDealer($sale->dealer_id)->where('status', '!=', 'deleted')
            ->where(function ($query) use ($sale, $ids): void {
                $query->where('sale_id', $sale->id);
                if ($sale->customer_id && $ids) {
                    $query->orWhere(fn ($query) => $query->whereNull('sale_id')->where('contact_id', $sale->customer_id)->whereIn('id', $ids));
                }
            })->get();
        $paid = $receipts->sum(fn ($row) => DecimalMoney::cents($row->amount));
        $dates = $receipts->pluck('created')->filter()->map(fn ($date) => $date->copy()->setTimezone(config('h2o.display_timezone'))->toDateString());
        foreach ($legacy as $row) {
            $id = (int) ($row['deposit_id'] ?? $row['depositId'] ?? 0);
            if ($id) {
                continue;
            }
            $paid += DecimalMoney::cents((string) ($row['payment'] ?? 0));
            if (! empty($row['date']) && strtotime($row['date']) !== false) {
                $dates->push(CarbonImmutable::parse($row['date'])->toDateString());
            }
        }
        $method = $sale->extra?->invoiced_method ?? [];
        $paid += DecimalMoney::cents((string) ($method['cash deposit'] ?? 0));
        $balance = DecimalMoney::cents($gross) - $paid
            - DecimalMoney::cents((string) ($sale->extra?->tradeVehicle?->purchase_price ?? 0))
            + DecimalMoney::cents((string) ($method['settlement'] ?? 0));

        return ['paid_in_full' => $paid > 0 && $balance <= 0, 'last_payment_date' => $paid > 0 ? ($dates->sort()->last() ?: $sale->date?->toDateString()) : null,
            'payments_total' => DecimalMoney::decimal($paid), 'balance_due' => DecimalMoney::decimal($balance)];
    }
}
