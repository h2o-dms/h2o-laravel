<?php

namespace App\Http\Controllers\App;

use App\Documents\VehicleWindscreenPdf;
use App\Http\Controllers\Controller;
use App\Http\Requests\Vehicles\UpdateVehicleWebsiteRequest;
use App\Models\Vehicle;
use App\Vehicles\SaveVehicleWebsite;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class VehicleWebsiteController extends Controller
{
    public function update(UpdateVehicleWebsiteRequest $request, int $vehicle, SaveVehicleWebsite $website)
    {
        DB::transaction(function () use ($request, $vehicle, $website): void {
            $vehicle = Vehicle::query()->forCurrentDealer()->with('extra')->lockForUpdate()->findOrFail($vehicle);
            Gate::authorize('update', $vehicle);
            $data = $request->validated();
            $website->handle($vehicle, $data, $request->user());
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
