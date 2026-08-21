<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\Vehicles\StoreVehicleNoteRequest;
use App\Models\Vehicle;
use App\Tenancy\DealerContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

final class VehicleNoteController extends Controller
{
    public function store(
        StoreVehicleNoteRequest $request,
        int $vehicle,
        DealerContext $dealerContext,
    ): RedirectResponse {
        $vehicle = $this->findVehicle($vehicle);
        Gate::authorize('update', $vehicle);

        $vehicle->notes()->create([
            'dealer_id' => $dealerContext->id(),
            'content' => $request->validated('content'),
            'author_user_id' => $request->user()->getKey(),
            'author_name' => $request->user()->name,
            'type' => 'general',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()
            ->route('app.vehicles.show', $vehicle)
            ->with('status', 'Note added successfully.');
    }

    public function destroy(int $vehicle, int $note): RedirectResponse
    {
        $vehicle = $this->findVehicle($vehicle);
        Gate::authorize('update', $vehicle);

        $vehicle->notes()
            ->where('dealer_id', $vehicle->dealer_id)
            ->where('status', 'active')
            ->findOrFail($note)
            ->update([
                'status' => 'deleted',
                'updated_at' => now(),
            ]);

        return redirect()
            ->route('app.vehicles.show', $vehicle)
            ->with('status', 'Note removed successfully.');
    }

    private function findVehicle(int $vehicle): Vehicle
    {
        return Vehicle::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->findOrFail($vehicle);
    }
}
