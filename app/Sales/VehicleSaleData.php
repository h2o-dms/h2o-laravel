<?php

namespace App\Sales;

use App\Models\Sale;
use App\Models\Vehicle;
use App\Vehicles\VehicleFinancialData;

final class VehicleSaleData
{
    /** @return array<string, mixed> */
    public static function forIndex(Sale $sale): array
    {
        $vehicle = $sale->vehicle;
        $financial = $sale->financial;

        return [
            'id' => (int) $sale->getKey(),
            'vehicle' => trim(implode(' ', array_filter([$vehicle?->make_name, $vehicle?->model_name, $vehicle?->trim]))) ?: "Vehicle #{$sale->vehicle_id}",
            'stock_number' => $vehicle?->stock_number,
            'registration' => $vehicle?->registration,
            'make' => $vehicle?->make_name,
            'model' => $vehicle?->model_name,
            'date_sold' => $sale->date?->setTimezone(config('h2o.display_timezone'))->toDateString(),
            'customer' => $sale->customer_name,
            'invoice_price' => self::money($financial?->invoice_gross ?? $sale->retail_price),
            'balance_due' => VehicleFinancialData::balanceDue($sale, self::money($financial?->invoice_gross ?? $sale->retail_price)),
            'vat' => self::money($financial?->invoice_vat ?? $sale->vat),
            'discount' => self::money($sale->discount),
            'net_profit' => self::money($financial?->actual_net_profit ?? $sale->net_profit),
            'gross_profit' => self::money($financial?->accounting_gross_profit ?? $sale->gross_profit),
            'salesperson' => $sale->salesperson?->name ?: $sale->salesperson_name,
            'payment_method' => $sale->paymentPartner?->name ?: $sale->extra?->payment_method,
            'days_in_stock' => self::daysInStock($sale) ?? 0,
            'status' => $sale->status,
            'url' => route('app.vehicle-sales.show', $sale),
        ];
    }

    /** @return array<string, mixed> */
    public static function forShow(Sale $sale): array
    {
        return [
            ...self::forIndex($sale),
            'vehicle_id' => (int) $sale->vehicle_id,
            'vehicle_url' => route('app.vehicles.show', $sale->vehicle_id),
            'demo' => (bool) $sale->demo,
            'demo_vehicles' => Vehicle::query()->forDealer($sale->dealer_id)->whereHas('extra', fn ($query) => $query->where('demo_source_id', $sale->vehicle_id))->get(['id', 'stock_number'])->map(fn ($vehicle) => ['id' => $vehicle->id, 'stock_number' => $vehicle->stock_number, 'url' => route('app.vehicles.show', $vehicle)])->all(),
            'customer_id' => $sale->customer_id ? (int) $sale->customer_id : null,
            'customer_url' => $sale->customer_id ? route('app.contacts.show', $sale->customer_id) : null,
            'expected_date' => $sale->expected_date?->setTimezone(config('h2o.display_timezone'))->toDateString(),
            'first_registration' => $sale->vehicle?->extra?->first_reg?->toDateString(),
            'retail_price' => self::money(VehicleSalePrice::retailPrice(
                (string) $sale->retail_price,
                (string) $sale->discount,
                $sale->charges->where('status', 'active'),
                $sale->extra?->sale_accessories ?? [],
            )),
            'finance_subsidy' => self::money($sale->finance_subsidy),
            'profit_including_finance_subsidy' => self::money($sale->financial?->profit_including_finance_subsidy),
            'key_terms' => $sale->key_terms,
            'vat_type' => $sale->extra?->vatType?->name,
            'vat_scheme' => $sale->financial?->vat_scheme ?: $sale->extra?->vat_scheme,
            'odometer' => $sale->extra?->odometer,
            'odometer_type' => $sale->extra?->odometer_type,
            'warranty_expiry' => $sale->extra?->warranty_expiry?->toDateString(),
            'payment_partner' => $sale->paymentPartner?->name,
            'finance_details' => $sale->finance_details ?? [],
            'quote_deposit_requests' => collect($sale->extra?->deposit_payments ?? [])
                ->filter(fn (mixed $deposit): bool => is_array($deposit) && ($deposit['source'] ?? null) === 'quote' && ! ($deposit['received'] ?? false))
                ->values()->all(),
            'quote_finance' => collect($sale->extra?->invoiced_method ?? [])
                ->filter(fn (mixed $method): bool => is_array($method) && isset($method['apr']))->values()->all(),
            'trade_vehicle' => $sale->extra?->tradeVehicle ? [
                'id' => (int) $sale->extra->tradeVehicle->getKey(),
                'registration' => $sale->extra->tradeVehicle->registration,
                'display_name' => trim(implode(' ', array_filter([
                    $sale->extra->tradeVehicle->make_name,
                    $sale->extra->tradeVehicle->model_name,
                    $sale->extra->tradeVehicle->trim,
                ]))),
                'allowance' => self::money($sale->extra->tradeVehicle->purchase_price),
                'status' => $sale->extra->tradeVehicle->status,
                'url' => route('app.vehicles.show', $sale->extra->tradeVehicle),
            ] : null,
            'charges' => $sale->charges->where('status', 'active')->map(fn ($charge): array => [
                'id' => (int) $charge->getKey(),
                'description' => $charge->description,
                'net_amount' => self::money($charge->net_amount),
                'vat_rate' => self::money($charge->vat_rate),
                'vat_amount' => self::money($charge->vat_amount),
                'gross_amount' => self::money($charge->gross_amount),
            ])->values()->all(),
            'accessories' => VehicleSaleAccessories::charges($sale->extra?->sale_accessories ?? []),
            'financial' => $sale->financial ? collect($sale->financial->toArray())
                ->except(['input_hash', 'created_at', 'updated_at'])->all() : null,
            'invoice' => $sale->financialDocument ? [
                'id' => (int) $sale->financialDocument->getKey(),
                'label' => $sale->financialDocument->label(),
                'url' => route('app.financial-documents.show', $sale->financialDocument),
            ] : null,
            'invoice_lines' => $sale->financialDocument?->lines->map(function ($line): array {
                $credited = round((float) $line->vehicleSaleCreditNoteLines->sum('gross_amount'), 2);

                return [
                    'id' => (int) $line->getKey(),
                    'description' => $line->description_snapshot,
                    'code' => $line->code_snapshot,
                    'net_amount' => self::money($line->net_amount),
                    'vat_amount' => self::money($line->vat_amount),
                    'gross_amount' => self::money($line->gross_amount),
                    'credited_gross' => $credited,
                    'remaining_gross' => max(0, round((float) $line->gross_amount - $credited, 2)),
                ];
            })->values()->all() ?? [],
            'credit_notes' => $sale->creditNotes->map(fn ($credit): array => [
                'id' => (int) $credit->getKey(),
                'document' => $credit->financialDocument?->label(),
                'document_date' => $credit->document_date?->toDateString(),
                'reason' => $credit->reason,
                'gross_total' => self::money($credit->gross_total),
                'is_full_credit' => (bool) $credit->is_full_credit,
                'url' => $credit->financial_document_id
                    ? route('app.financial-documents.show', $credit->financial_document_id)
                    : null,
            ])->values()->all(),
            'remaining_credit_gross' => max(0, round(
                (float) ($sale->financialDocument?->gross_total ?? 0)
                - (float) $sale->creditNotes->sum('gross_total'),
                2,
            )),
            'cancellation' => $sale->cancelled_at ? [
                'cancelled_at' => $sale->cancelled_at->setTimezone(config('h2o.display_timezone'))->toIso8601String(),
                'cancelled_by' => $sale->cancelledBy?->name,
                'reason' => $sale->cancellation_reason,
            ] : null,
            'locked' => $sale->status === VehicleSaleStatus::Sold->value,
        ];
    }

    private static function money(mixed $value): float
    {
        return round(is_numeric($value) ? (float) $value : 0, 2);
    }

    public static function daysInStock(Sale $sale): ?int
    {
        if ($sale->days !== null && $sale->days > 0) {
            return (int) $sale->days;
        }

        if ($sale->date && $sale->vehicle?->date_bought) {
            $timezone = config('h2o.display_timezone');

            return max(0, (int) $sale->vehicle->date_bought->copy()->setTimezone($timezone)->startOfDay()
                ->diffInDays($sale->date->copy()->setTimezone($timezone)->startOfDay()));
        }

        return $sale->days;
    }
}
