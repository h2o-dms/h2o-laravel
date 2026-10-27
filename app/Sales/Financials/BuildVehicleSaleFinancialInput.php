<?php

namespace App\Sales\Financials;

use App\Costs\CostCategory;
use App\Models\Sale;
use App\Models\VatType;
use App\Models\Vehicle;
use App\Sales\IrishMarginVatRate;
use App\Sales\VehicleSaleAccessories;
use App\Vehicles\VehicleWorkshopCosts;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

final class BuildVehicleSaleFinancialInput
{
    public function handle(Sale $sale, Vehicle $vehicle, VatType $vatType): SaleFinancialInput
    {
        $sale->loadMissing(['charges', 'extra']);
        $charges = $this->breakdown($sale->charges->where('status', 'active')->concat(
            collect(VehicleSaleAccessories::charges($sale->extra?->sale_accessories ?? []))->map(fn ($row) => (object) $row),
        ));
        $vehicleRetailGross = DecimalMoney::decimal(max(
            0,
            DecimalMoney::cents((string) $sale->retail_price) - $charges->grossCents(),
        ));
        $scheme = VatScheme::tryFrom(strtolower((string) $sale->extra?->vat_scheme))
            ?? VatScheme::Margin;

        return $this->build(
            $vehicle,
            $vatType,
            $scheme,
            $sale->date ?? now(),
            $vehicleRetailGross,
            $charges,
            (string) $sale->finance_subsidy,
        );
    }

    /** @param array<int, array<string, mixed>> $charges */
    public function preview(
        Vehicle $vehicle,
        VatType $vatType,
        CarbonInterface $saleDate,
        string $retailPrice,
        string $discount,
        string $financeSubsidy,
        array $charges,
    ): SaleFinancialInput {
        $scheme = VatScheme::tryFrom(strtolower((string) $vatType->scheme))
            ?? VatScheme::Margin;
        $vehicleRetailGross = DecimalMoney::decimal(max(
            0,
            DecimalMoney::cents($this->decimal($retailPrice))
            - DecimalMoney::cents($this->decimal($discount)),
        ));

        return $this->build(
            $vehicle,
            $vatType,
            $scheme,
            $saleDate,
            $vehicleRetailGross,
            $this->inputCharges($charges),
            $this->decimal($financeSubsidy),
        );
    }

    private function build(
        Vehicle $vehicle,
        VatType $vatType,
        VatScheme $scheme,
        CarbonInterface $saleDate,
        string $vehicleRetailGross,
        MoneyBreakdown $saleCharges,
        string $financeSubsidy,
    ): SaleFinancialInput {
        $vehicle->loadMissing('appliedCosts');
        $costs = $vehicle->appliedCosts->where('status', 'active')->reject(fn ($cost): bool => (bool) $cost->is_internal_warranty_snapshot);
        $categories = $costs->groupBy(fn ($cost): string => $cost->is_internal_warranty_snapshot
            ? CostCategory::Warranty->value
            : ($cost->cost_category_key_snapshot ?: CostCategory::Other->value));
        $mappedCategories = [
            CostCategory::TaxesAndCharges->value,
            CostCategory::Warranty->value,
            CostCategory::Administration->value,
            CostCategory::Reconditioning->value,
            CostCategory::ServiceAftersales->value,
        ];
        $otherCosts = $costs->filter(fn ($cost): bool => ! in_array(
            $cost->is_internal_warranty_snapshot
                ? CostCategory::Warranty->value
                : ($cost->cost_category_key_snapshot ?: CostCategory::Other->value),
            $mappedCategories,
            true,
        ));
        $parts = app(VehicleWorkshopCosts::class)->totals((int) $vehicle->dealer_id, [(int) $vehicle->id])
            ->get($vehicle->id, MoneyBreakdown::zero());

        return new SaleFinancialInput(
            vatScheme: $scheme,
            saleVatRate: $scheme === VatScheme::Margin ? '0.00' : (string) $vatType->rate,
            marginVatRate: IrishMarginVatRate::forDate($saleDate),
            vehicleRetailGross: $vehicleRetailGross,
            saleCharges: $saleCharges,
            purchase: $this->amounts(
                (float) $vehicle->purchase_price - (float) $vehicle->vat,
                (float) $vehicle->vat,
            ),
            taxesAndCharges: $this->breakdown($categories->get(CostCategory::TaxesAndCharges->value, collect())),
            warrantyCost: $this->breakdown($categories->get(CostCategory::Warranty->value, collect())),
            administrationCost: $this->breakdown($categories->get(CostCategory::Administration->value, collect())),
            reconditioningCost: $this->breakdown($categories->get(CostCategory::Reconditioning->value, collect())),
            aftersalesCost: $this->breakdown($categories->get(CostCategory::ServiceAftersales->value, collect())),
            partsCost: $parts,
            otherCost: $this->breakdown($otherCosts),
            financeSubsidy: $financeSubsidy,
            vatTypeId: (int) $vatType->getKey(),
        );
    }

    private function inputCharges(array $charges): MoneyBreakdown
    {
        $netCents = 0;
        $vatCents = 0;

        foreach ($charges as $charge) {
            $net = DecimalMoney::cents($this->decimal($charge['net_amount'] ?? 0));
            $vat = DecimalMoney::percentage(
                $net,
                DecimalMoney::rateBasisPoints($this->decimal($charge['vat_rate'] ?? 0)),
            );
            $netCents += $net;
            $vatCents += $vat;
        }

        return new MoneyBreakdown(
            DecimalMoney::decimal($netCents),
            DecimalMoney::decimal($vatCents),
            DecimalMoney::decimal($netCents + $vatCents),
        );
    }

    private function breakdown(Collection $items): MoneyBreakdown
    {
        return $this->amounts(
            $items->sum(fn ($item): float => (float) ($item->net_amount ?? $item->amount ?? 0)),
            $items->sum(fn ($item): float => (float) ($item->vat_amount ?? $item->vat ?? 0)),
        );
    }

    private function amounts(float $net, float $vat): MoneyBreakdown
    {
        $net = round($net, 2);
        $vat = round($vat, 2);

        return new MoneyBreakdown(
            number_format($net, 2, '.', ''),
            number_format($vat, 2, '.', ''),
            number_format($net + $vat, 2, '.', ''),
        );
    }

    private function decimal(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
