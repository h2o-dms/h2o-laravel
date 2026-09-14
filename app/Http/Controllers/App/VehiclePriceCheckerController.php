<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Vehicle;
use App\Vehicles\VehiclePriceChecker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

final class VehiclePriceCheckerController extends Controller
{
    public function __invoke(int $vehicle, VehiclePriceChecker $priceChecker): RedirectResponse
    {
        $vehicle = Vehicle::query()
            ->forCurrentDealer()
            ->with('extra')
            ->findOrFail($vehicle);

        Gate::authorize('updatePriceCheck', $vehicle);

        $priceChecker->markChecked($vehicle);

        return back()->with('status', 'Vehicle price check confirmed.');
    }
}
