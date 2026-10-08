<?php

namespace App\Vehicles;

use App\Models\Contact;
use App\Models\Sale;
use App\Models\SaleExtra;
use App\Models\Vehicle;
use App\Sales\Financials\MoneyBreakdown;

final class VehicleFinancialData
{
    /** @return array<string, mixed> */
    public static function purchase(Vehicle $vehicle): array
    {
        $extra = $vehicle->extra;
        $costs = self::activeCostTotals($vehicle);
        $parts = app(VehicleWorkshopCosts::class)->totals((int) $vehicle->dealer_id, [(int) $vehicle->id])->get($vehicle->id, MoneyBreakdown::zero());
        $purchaseGross = self::money($vehicle->purchase_price);
        $purchaseVat = self::money($vehicle->vat);
        $purchaseNet = self::money($purchaseGross - $purchaseVat);
        $importData = is_array($extra?->import_data) ? $extra->import_data : [];

        return [
            'date_purchased' => $vehicle->date_bought?->toIso8601String(),
            'supplier' => self::supplier($vehicle),
            'vat_type' => $vehicle->vatType ? [
                'id' => (int) $vehicle->vatType->getKey(),
                'name' => $vehicle->vatType->name,
                'rate' => self::money($vehicle->vatType->rate),
                'scheme' => $vehicle->vatType->scheme,
            ] : null,
            'price_excluding_vat' => $purchaseNet,
            'price_including_vat' => $purchaseGross,
            'vat_content' => $purchaseVat,
            'applied_costs_excluding_vat' => $costs['net'],
            'applied_costs_vat' => $costs['vat'],
            'applied_costs_including_vat' => $costs['gross'],
            'parts_cost_excluding_vat' => self::money($parts->net),
            'parts_cost_vat' => self::money($parts->vat),
            'parts_cost_including_vat' => self::money($parts->gross),
            'cost_excluding_taxes' => self::money($purchaseNet + $costs['net'] + self::money($parts->net)),
            'cost_including_taxes' => self::money($purchaseGross + $costs['gross'] + self::money($parts->gross)),
            'imported' => $extra?->imported === 'yes',
            'original_registration' => self::arrayValue($importData, ['original registration', 'original_registration']),
            'import_currency' => self::arrayValue($importData, ['currency']),
            'foreign_currency_price' => self::nullableMoney(self::arrayValue($importData, ['price'])),
            'exchange_rate' => self::arrayValue($importData, ['exchange rate', 'exchange_rate']),
            'xero_purchase_id' => $vehicle->xero_id,
        ];
    }

    /** @return array<string, mixed> */
    public static function accounting(Vehicle $vehicle): array
    {
        $purchase = self::purchase($vehicle);
        $sale = self::currentSale($vehicle);
        $financial = $sale?->financial
            && (int) $sale->financial->dealer_id === (int) $vehicle->dealer_id
            ? $sale->financial
            : null;
        $stockingBalance = self::nullableMoney($vehicle->extra?->stocking_balance);

        if ($financial) {
            $invoiceGross = self::money($financial->invoice_gross);
            $invoiceNet = self::money($financial->invoice_net);
            $totalCostGross = self::money($financial->total_cost_gross);
            $vatPayable = $financial->vat_scheme === 'margin'
                ? self::money($financial->margin_vat)
                : self::money($financial->vehicle_output_vat);

            return [
                'source' => 'normalized',
                'calculated_at' => $financial->calculated_at?->toIso8601String(),
                'stocking_balance' => $stockingBalance,
                'vehicle_equity' => self::equity($totalCostGross, $stockingBalance),
                'purchase_price_excluding_vat' => self::money($financial->purchase_net),
                'purchase_vat_content' => self::money($financial->purchase_vat),
                'cost_excluding_taxes' => self::money($financial->total_cost_net),
                'total_cost_vat' => self::money($financial->total_cost_vat),
                'total_cost_including_taxes' => $totalCostGross,
                'accounting_gross_profit' => self::money($financial->accounting_gross_profit),
                'accounting_gross_profit_percentage' => self::percentage(
                    $financial->accounting_gross_profit,
                    $invoiceGross,
                ),
                'accounting_vat_payable' => $vatPayable,
                'accounting_net_profit' => self::money($financial->accounting_net_profit),
                'accounting_net_profit_percentage' => self::percentage(
                    $financial->accounting_net_profit,
                    $invoiceNet,
                ),
                'actual_net_profit' => self::money($financial->actual_net_profit),
                'actual_net_profit_percentage' => self::percentage(
                    $financial->actual_net_profit,
                    $invoiceNet,
                ),
                'finance_subsidy' => self::money($financial->finance_subsidy),
                'profit_including_finance_subsidy' => self::money($financial->profit_including_finance_subsidy),
                'balance_due' => self::balanceDue($sale, $invoiceGross),
            ];
        }

        $totalCostNet = self::money($purchase['cost_excluding_taxes']);
        $totalCostGross = self::money($purchase['cost_including_taxes']);

        if (! $sale) {
            return [
                'source' => 'inventory',
                'calculated_at' => null,
                'stocking_balance' => $stockingBalance,
                'vehicle_equity' => self::equity($totalCostGross, $stockingBalance),
                'purchase_price_excluding_vat' => self::money($purchase['price_excluding_vat']),
                'purchase_vat_content' => self::money($purchase['vat_content']),
                'cost_excluding_taxes' => $totalCostNet,
                'total_cost_vat' => self::money($totalCostGross - $totalCostNet),
                'total_cost_including_taxes' => $totalCostGross,
                'accounting_gross_profit' => null,
                'accounting_gross_profit_percentage' => null,
                'accounting_vat_payable' => null,
                'accounting_net_profit' => null,
                'accounting_net_profit_percentage' => null,
                'actual_net_profit' => null,
                'actual_net_profit_percentage' => null,
                'finance_subsidy' => null,
                'profit_including_finance_subsidy' => null,
                'balance_due' => null,
            ];
        }

        $invoiceGross = self::money($sale->retail_price);
        $invoiceNet = self::nullableMoney($sale->net_invoice)
            ?? self::money($invoiceGross - self::money($sale->vat));
        $actualNetProfit = self::money($sale->net_profit);
        $financeSubsidy = self::money($sale->finance_subsidy);

        return [
            'source' => 'legacy_snapshot',
            'calculated_at' => null,
            'stocking_balance' => $stockingBalance,
            'vehicle_equity' => self::equity($totalCostGross, $stockingBalance),
            'purchase_price_excluding_vat' => self::money($purchase['price_excluding_vat']),
            'purchase_vat_content' => self::money($purchase['vat_content']),
            'cost_excluding_taxes' => $totalCostNet,
            'total_cost_vat' => self::money($totalCostGross - $totalCostNet),
            'total_cost_including_taxes' => $totalCostGross,
            'accounting_gross_profit' => self::money($sale->gross_profit),
            'accounting_gross_profit_percentage' => self::percentage($sale->gross_profit, $invoiceGross),
            'accounting_vat_payable' => self::money($sale->vat),
            'accounting_net_profit' => self::money($sale->gross_net_profit),
            'accounting_net_profit_percentage' => self::percentage($sale->gross_net_profit, $invoiceNet),
            'actual_net_profit' => $actualNetProfit,
            'actual_net_profit_percentage' => self::percentage($actualNetProfit, $invoiceNet),
            'finance_subsidy' => $financeSubsidy,
            'profit_including_finance_subsidy' => self::money($actualNetProfit + $financeSubsidy),
            'balance_due' => self::balanceDue($sale, $invoiceGross),
        ];
    }

    /** @return array<string, mixed>|null */
    public static function invoice(Vehicle $vehicle): ?array
    {
        $sale = self::currentSale($vehicle);

        if (! $sale) {
            return null;
        }

        $extra = $sale->extra;
        $financial = $sale->financial
            && (int) $sale->financial->dealer_id === (int) $vehicle->dealer_id
            ? $sale->financial
            : null;
        $invoiceGross = $financial
            ? self::money($financial->invoice_gross)
            : self::money($sale->retail_price);
        $invoiceVat = $financial
            ? self::money($financial->invoice_vat)
            : self::money($sale->vat);
        $invoiceNet = $financial
            ? self::money($financial->invoice_net)
            : (self::nullableMoney($sale->net_invoice) ?? self::money($invoiceGross - $invoiceVat));
        $tradeVehicle = $extra?->tradeVehicle
            && (int) $extra->tradeVehicle->dealer_id === (int) $vehicle->dealer_id
            ? $extra->tradeVehicle
            : null;
        $customer = $sale->customer
            && (int) $sale->customer->dealer_id === (int) $vehicle->dealer_id
            ? $sale->customer
            : null;
        $salesperson = $sale->salesperson
            && (int) $sale->salesperson->dealer_id === (int) $vehicle->dealer_id
            ? $sale->salesperson
            : null;
        $status = self::saleStatus($sale->status);

        return [
            'sale_id' => (int) $sale->getKey(),
            'status' => $status,
            'status_label' => $status === 'awaiting invoice' ? 'Awaiting invoice' : ucfirst($status),
            'date_sold' => $status === 'sold' ? $sale->date?->toIso8601String() : null,
            'sale_date' => $sale->date?->toIso8601String(),
            'expected_date' => $sale->expected_date?->toIso8601String(),
            'customer' => self::contact($customer, $sale->customer_name),
            'salesperson' => $salesperson?->name ?: $sale->salesperson_name,
            'payment_method' => $extra?->payment_method,
            'vat_type' => $extra?->vatType ? [
                'id' => (int) $extra->vatType->getKey(),
                'name' => $extra->vatType->name,
                'rate' => self::money($extra->vatType->rate),
                'scheme' => $extra->vatType->scheme,
            ] : null,
            'vat_scheme' => $financial?->vat_scheme ?: $extra?->vat_scheme,
            'warranty_expiry' => $extra?->warranty_expiry?->toIso8601String(),
            'invoice_price_excluding_tax' => $invoiceNet,
            'invoice_vat' => $invoiceVat,
            'invoice_price_including_tax' => $invoiceGross,
            'discount' => self::money($sale->discount),
            'trade_in_vehicle' => $tradeVehicle ? [
                'id' => (int) $tradeVehicle->getKey(),
                'registration' => $tradeVehicle->registration,
                'purchase_price' => self::money($tradeVehicle->purchase_price),
                'url' => route('app.vehicles.show', $tradeVehicle),
            ] : null,
            'deposit_total' => self::depositTotal($extra),
            'balance_due' => self::balanceDue($sale, $invoiceGross),
            'finance' => self::financeData($extra),
            'odometer' => $extra?->odometer,
            'odometer_type' => $extra?->odometer_type,
            'company' => $extra?->company,
            'recorded_at' => $extra?->date_recorded?->toIso8601String(),
            'recorded_by' => $extra?->recorded_by,
            'xero_invoice_id' => $sale->xero_id,
            'calculation_source' => $financial ? 'normalized' : 'legacy_snapshot',
            'charges' => $sale->relationLoaded('charges')
                ? $sale->charges->where('dealer_id', $vehicle->dealer_id)->map(fn ($charge): array => [
                    'id' => (int) $charge->getKey(),
                    'description' => $charge->description,
                    'net_amount' => self::money($charge->net_amount),
                    'vat_rate' => self::money($charge->vat_rate),
                    'vat_amount' => self::money($charge->vat_amount),
                    'gross_amount' => self::money($charge->gross_amount),
                ])->values()->all()
                : [],
        ];
    }

    /** @return array{net:float,vat:float,gross:float} */
    private static function activeCostTotals(Vehicle $vehicle): array
    {
        $costs = $vehicle->relationLoaded('appliedCosts')
            ? $vehicle->appliedCosts->where('status', 'active')
            : collect();

        return [
            'net' => self::money($costs->sum(fn ($cost): float => self::money($cost->amount))),
            'vat' => self::money($costs->sum(fn ($cost): float => self::money($cost->vat))),
            'gross' => self::money($costs->sum(
                fn ($cost): float => self::nullableMoney($cost->gross_amount)
                    ?? self::money(self::money($cost->amount) + self::money($cost->vat)),
            )),
        ];
    }

    /** @return array<string, mixed>|null */
    private static function supplier(Vehicle $vehicle): ?array
    {
        if ($vehicle->supplier && (int) $vehicle->supplier->dealer_id === (int) $vehicle->dealer_id) {
            return [
                ...self::contact($vehicle->supplier, $vehicle->supplier_name),
                'source' => 'supplier',
            ];
        }

        if ($vehicle->extra?->tradeInContact
            && (int) $vehicle->extra->tradeInContact->dealer_id === (int) $vehicle->dealer_id) {
            return [
                ...self::contact($vehicle->extra->tradeInContact, null),
                'source' => 'trade_in',
            ];
        }

        return $vehicle->supplier_name ? [
            'id' => null,
            'name' => $vehicle->supplier_name,
            'url' => null,
            'source' => 'legacy',
        ] : null;
    }

    /** @return array{id:int|null,name:string,url:string|null} */
    private static function contact(?Contact $contact, ?string $fallback): array
    {
        if (! $contact) {
            return ['id' => null, 'name' => (string) $fallback, 'url' => null];
        }

        $companyName = trim((string) $contact->name);
        $personName = trim(implode(' ', array_filter([$contact->first_name, $contact->last_name])));
        $name = $contact->kind === 'company' && $companyName !== ''
            ? $companyName
            : ($personName ?: $companyName ?: (string) $fallback);

        return [
            'id' => (int) $contact->getKey(),
            'name' => $name,
            'url' => route('app.contacts.show', $contact),
        ];
    }

    private static function currentSale(Vehicle $vehicle): ?Sale
    {
        if (! $vehicle->relationLoaded('currentSale')) {
            return null;
        }

        $sale = $vehicle->getRelation('currentSale');

        return $sale instanceof Sale && (int) $sale->dealer_id === (int) $vehicle->dealer_id
            ? $sale
            : null;
    }

    /** @return array<string, mixed> */
    private static function financeData(?SaleExtra $extra): array
    {
        $method = self::invoicedMethod($extra);

        return [
            'finance_type' => self::arrayValue($method, ['financeType', 'finance type']),
            'repayment' => self::nullableMoney(self::arrayValue($method, ['repayment'])),
            'term' => self::arrayValue($method, ['term']),
            'apr' => self::arrayValue($method, ['apr']),
            'buy_back' => self::nullableMoney(self::arrayValue($method, ['buyBack', 'buy back'])),
            'settlement' => self::nullableMoney(self::arrayValue($method, ['settlement'])) ?? 0.0,
            'settlement_notes' => self::arrayValue($method, ['settlement notes', 'settlement_notes']),
            'cash_deposit' => self::nullableMoney(self::arrayValue($method, ['cash deposit', 'cash_deposit'])) ?? 0.0,
            'bank_reference_number' => self::arrayValue(
                $method,
                ['bank reference number', 'bank_reference_number'],
            ),
        ];
    }

    private static function balanceDue(Sale $sale, float $invoiceGross): float
    {
        $extra = $sale->extra;
        $finance = self::financeData($extra);
        $tradeIn = self::money($extra?->tradeVehicle?->purchase_price);

        return self::money(
            $invoiceGross
            + $finance['settlement']
            - self::depositTotal($extra)
            - $finance['cash_deposit']
            - $tradeIn,
        );
    }

    private static function depositTotal(?SaleExtra $extra): float
    {
        $payments = is_array($extra?->deposit_payments) ? $extra->deposit_payments : [];

        return self::money(collect($payments)->sum(function (mixed $payment): float {
            if (! is_array($payment)) {
                return 0.0;
            }

            return self::money($payment['payment'] ?? 0);
        }));
    }

    /** @return array<string, mixed> */
    private static function invoicedMethod(?SaleExtra $extra): array
    {
        $method = is_array($extra?->invoiced_method) ? $extra->invoiced_method : [];

        if (isset($method[0]) && is_array($method[0])) {
            return $method[0];
        }

        return $method;
    }

    /** @param array<string, mixed> $values */
    private static function arrayValue(array $values, array $keys): mixed
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $values) && $values[$key] !== '') {
                return $values[$key];
            }
        }

        return null;
    }

    private static function saleStatus(?string $status): string
    {
        return $status === 'booked' ? 'awaiting invoice' : strtolower(trim((string) $status));
    }

    private static function equity(float $totalCostGross, ?float $stockingBalance): float
    {
        // The legacy calculation treats an empty stocking balance as zero.
        return self::money($totalCostGross - ($stockingBalance ?? 0.0));
    }

    private static function percentage(mixed $amount, mixed $base): ?float
    {
        $base = self::money($base);

        return $base === 0.0 ? null : round((self::money($amount) / $base) * 100, 2);
    }

    private static function nullableMoney(mixed $value): ?float
    {
        return $value === null || $value === '' || ! is_numeric($value)
            ? null
            : self::money($value);
    }

    private static function money(mixed $value): float
    {
        return round(is_numeric($value) ? (float) $value : 0.0, 2);
    }
}
