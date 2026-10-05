<?php

namespace App\Vehicles;

use App\Models\Vehicle;

final class LoadVehicleDetails
{
    public function load(Vehicle $vehicle): Vehicle
    {
        $dealerId = (int) $vehicle->dealer_id;

        $vehicle->loadMissing([
            'extra.keyboard', 'extra.tradeInContact', 'category', 'vehicleType',
            'supplier', 'supplierCreditNote.financialDocument', 'salesperson', 'vatType',
        ]);

        $vehicle->load([
            'vehicleLogs' => fn ($query) => $query->where('dealer_id', $dealerId)->where('field', 'vehicleStickerPrice')->orderByDesc('date')->orderByDesc('id'),
            'appliedCosts' => fn ($query) => $query
                ->where('dealer_id', $dealerId)
                ->where('status', 'active')
                ->with(['cost', 'createdBy'])
                ->orderByDesc('date_applied')
                ->orderByDesc('id'),
            'jobCards' => fn ($query) => $query
                ->where('dealer_id', $dealerId)
                ->orderByDesc('date')
                ->orderByDesc('id'),
            'leadVehicles' => fn ($query) => $query
                ->where('dealer_id', $dealerId)
                ->where('status', 'active')
                ->with(['lead' => fn ($leadQuery) => $leadQuery->where('dealer_id', $dealerId)])
                ->orderByDesc('saved')
                ->orderByDesc('id'),
            'notes' => fn ($query) => $query
                ->where('dealer_id', $dealerId)
                ->where('status', 'active')
                ->with('author')
                ->orderByDesc('created_at')
                ->orderByDesc('id'),
            'vehicleDocuments' => fn ($query) => $query
                ->where('dealer_id', $dealerId)
                ->with('createdBy')
                ->orderByDesc('created')
                ->orderByDesc('id'),
        ]);

        $vehicle->loadCount([
            'appliedCosts' => fn ($query) => $query
                ->where('dealer_id', $dealerId)
                ->where('status', 'active'),
        ]);

        return $vehicle;
    }
}
