<?php

namespace App\Http\Controllers\App;

use App\Documents\VehicleWindscreenPdf;
use App\Http\Controllers\Controller;
use App\Http\Requests\Vehicles\UpdateVehicleWebsiteRequest;
use App\Models\Vehicle;
use App\Vehicles\RecordVehicleRetailPrice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class VehicleWebsiteController extends Controller
{
    public function update(UpdateVehicleWebsiteRequest $request, int $vehicle, RecordVehicleRetailPrice $history)
    {
        DB::transaction(function () use ($request, $vehicle, $history): void {
            $vehicle = Vehicle::query()->forCurrentDealer()->with('extra')->lockForUpdate()->findOrFail($vehicle);
            Gate::authorize('update', $vehicle);
            $data = $request->validated();
            if (array_key_exists('retail_price', $data)) {
                $old = (string) $vehicle->sticker_price;
                $vehicle->update(['sticker_price' => $data['retail_price']]);
                $history->handle($vehicle, $old, $request->user());
            }
            $attributes = [];
            foreach (['price_including_vat' => 'inc_vat_price_api', 'description' => 'vehicle_description'] as $key => $column) {
                if (array_key_exists($key, $data)) {
                    $attributes[$column] = $data[$key];
                }
            }
            $api = $vehicle->extra?->vehicle_api ?? [];
            foreach (['derivative' => 'trim', 'engine_cc' => 'engine size', 'body_type' => 'body type', 'fuel_type' => 'fuel type'] as $key => $column) {
                if (array_key_exists($key, $data)) {
                    if ($data[$key] === null || trim($data[$key]) === '') {
                        unset($api[$column]);
                    } else {
                        $api[$column] = $data[$key];
                    }
                    $attributes['vehicle_api'] = $api;
                }
            }
            foreach (['feature_ids' => 'features', 'highlight_ids' => 'exciting_features'] as $key => $column) {
                if (array_key_exists($key, $data)) {
                    $attributes[$column] = $key === 'feature_ids'
                        ? collect($data[$key])->mapWithKeys(fn ($id) => ['specs_'.$id => (string) $id])->all()
                        : array_map(fn ($id) => 'specs_'.$id, $data[$key]);
                }
            }
            if ($attributes) {
                if (! $vehicle->extra) {
                    $attributes = [...['colour' => '', 'engine' => '', 'body' => '', 'fuel' => '', 'odometer' => 0,
                        'odometer_type' => 'km', 'key_location' => 0, 'key_position' => 0, 'imported' => 'no'], ...$attributes];
                }
                $vehicle->extra()->updateOrCreate(['id' => $vehicle->id], $attributes);
            }
        }, 3);

        return back()->with('status', 'Website details updated.');
    }

    public function windscreen(int $vehicle, string $orientation, VehicleWindscreenPdf $pdf)
    {
        $vehicle = Vehicle::query()->forCurrentDealer()->with(['extra', 'dealer'])->findOrFail($vehicle);
        Gate::authorize('view', $vehicle);

        return response($pdf->render($vehicle, $orientation), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="windscreen-'.$vehicle->id.'-'.$orientation.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
