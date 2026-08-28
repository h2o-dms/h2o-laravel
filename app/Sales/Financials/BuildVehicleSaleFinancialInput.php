<?php

namespace App\Sales\Financials;

use App\Costs\CostCategory;
use App\Models\Sale;
use App\Models\VatType;
use App\Models\Vehicle;
use App\Sales\IrishMarginVatRate;
use Illuminate\Support\Collection;

final class BuildVehicleSaleFinancialInput
{
    public function handle(Sale $sale, Vehicle $vehicle, VatType $vatType): SaleFinancialInput
    {
        $sale->loadMissing(['charges', 'extra']);
        $vehicle->loadMissing(['appliedCosts', 'jobCards.workCategory']);
        $costs = $vehicle->appliedCosts->where('status', 'active');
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
        $charges = $sale->charges->where('status', 'active');
        $scheme = VatScheme::tryFrom(strtolower((string) $sale->extra?->vat_scheme))
            ?? VatScheme::Margin;
        $internalWorkParts = $vehicle->jobCards
            ->filter(fn ($jobCard): bool => strtolower(trim((string) $jobCard->status)) === 'closed'
                && trim((string) $jobCard->workCategory?->name) === 'Internal Work')
            ->sum(fn ($jobCard): float => (float) ($jobCard->closure_parts_cost_net ?? 0));

        return new SaleFinancialInput(
            vatScheme: $scheme,
            saleVatRate: $scheme === VatScheme::Margin ? '0.00' : (string) $vatType->rate,
            marginVatRate: IrishMarginVatRate::forDate($sale->date ?? now()),
            vehicleRetailGross: (string) max(0, (float) $sale->retail_price - (float) $sale->discount),
            saleCharges: $this->breakdown($charges),
            purchase: $this->amounts(
                (float) $vehicle->purchase_price - (float) $vehicle->vat,
                (float) $vehicle->vat,
            ),
            taxesAndCharges: $this->breakdown($categories->get(CostCategory::TaxesAndCharges->value, collect())),
            warrantyCost: $this->breakdown($categories->get(CostCategory::Warranty->value, collect())),
            administrationCost: $this->breakdown($categories->get(CostCategory::Administration->value, collect())),
            reconditioningCost: $this->breakdown($categories->get(CostCategory::Reconditioning->value, collect())),
            aftersalesCost: $this->breakdown($categories->get(CostCategory::ServiceAftersales->value, collect())),
            partsCost: $this->amounts($internalWorkParts, 0),
            otherCost: $this->breakdown($otherCosts),
            financeSubsidy: (string) $sale->finance_subsidy,
            vatTypeId: (int) $vatType->getKey(),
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
}
