<?php

namespace App\Sales\Financials;

use App\Models\Sale;
use App\Models\SaleFinancial;
use App\Models\Vehicle;

final class RecalculateVehicleSaleFinancials
{
    public function __construct(
        private readonly BuildVehicleSaleFinancialInput $buildInput,
        private readonly PersistSaleFinancialCalculation $persist,
    ) {}

    public function handle(Vehicle $vehicle): ?SaleFinancial
    {
        $sale = Sale::query()
            ->where('vehicle_id', $vehicle->getKey())
            ->whereNotIn('status', ['deleted', 'credited'])
            ->with([
                'charges', 'extra.vatType', 'financial',
                'vehicle.appliedCosts', 'vehicle.jobCards.workCategory',
            ])
            ->latest('id')
            ->first();

        return $sale ? $this->handleSale($sale) : null;
    }

    public function handleSale(Sale $sale): ?SaleFinancial
    {
        $sale->loadMissing([
            'charges', 'extra.vatType', 'financial',
            'vehicle.appliedCosts', 'vehicle.jobCards.workCategory',
        ]);
        $vatType = $sale?->extra?->vatType;
        $vehicle = $sale->vehicle;

        if (! $vehicle || ! $vatType) {
            return null;
        }

        $financial = $this->persist->handle(
            $sale,
            $this->buildInput->handle($sale, $vehicle, $vatType),
        );

        if ($sale->status === 'sold' && $financial->invoice_locked_at === null) {
            $financial->update(['invoice_locked_at' => now('UTC')]);
        }

        return $financial;
    }
}
