<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Integrations\PrepareVehiclePurchaseBill;
use App\Models\Integration;
use App\Models\Vehicle;
use App\Models\VehiclePurchaseBill;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class VehiclePurchaseXeroController extends Controller
{
    public function show(int $vehicle)
    {
        Gate::authorize('updateAny', Integration::class);
        $vehicle = Vehicle::query()->forCurrentDealer()->findOrFail($vehicle);
        Gate::authorize('view', $vehicle);
        $bill = VehiclePurchaseBill::query()->forCurrentDealer()->where('vehicle_id', $vehicle->id)->first();

        return response()->json(['document_url' => $bill ? route('app.financial-documents.show', $bill->financial_document_id) : null,
            'legacy_xero_id' => $vehicle->xero_id]);
    }

    public function store(Request $request, int $vehicle, PrepareVehiclePurchaseBill $service)
    {
        $bill = $service->handle($vehicle, $request->user());

        return response()->json(['document_url' => route('app.financial-documents.show', $bill->financial_document_id)]);
    }
}
