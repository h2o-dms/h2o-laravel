<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\Vehicles\DemoVehicleRequest;
use App\Integrations\WorkflowXeroExport;
use App\Models\Sale;
use App\Models\VatType;
use App\Models\Vehicle;
use App\Models\VehicleType;
use App\Vehicles\ConvertVehicleToDemo;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

final class VehicleDemoController extends Controller
{
    public function create(int $vehicle)
    {
        $record = Vehicle::query()->forCurrentDealer()->findOrFail($vehicle);
        Gate::authorize('demo', $record);

        return Inertia::render('App/Vehicles/Demo', [
            'vehicle' => ['id' => $record->id, 'label' => trim($record->registration.' '.$record->make_name.' '.$record->model_name), 'price' => $record->sticker_price, 'type_id' => $record->type_id],
            'categories' => VehicleType::query()->forCurrentDealer()->where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'vat_rates' => VatType::query()->forCurrentDealer()->where('status', 'active')->where('type', 'purchases')->where('parts', 0)->orderBy('name')->get(['id', 'name', 'rate', 'scheme']),
        ]);
    }

    public function store(DemoVehicleRequest $request, int $vehicle, ConvertVehicleToDemo $convert)
    {
        $record = $convert->handle($vehicle, $request->validated(), $request->user());

        $sale = Sale::query()->forCurrentDealer()->where('vehicle_id', $vehicle)->where('demo', true)
            ->where('status', 'sold')->latest('id')->firstOrFail();
        $response = redirect()->route('app.vehicles.show', $record)
            ->with('status', 'Demo vehicle created with stock number '.$record->stock_number.'. The sale invoice and purchase bill are ready.');

        return app(WorkflowXeroExport::class)->afterPosting($response, $request->user(), 'document', $sale->financial_document_id,
            automatic: true, demoPurchase: $record->id);
    }
}
