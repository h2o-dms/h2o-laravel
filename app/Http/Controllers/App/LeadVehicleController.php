<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\Leads\StoreLeadVehicleRequest;
use App\Leads\LeadStatus;
use App\Models\Lead;
use App\Models\LeadVehicle;
use App\Models\Vehicle;
use App\Tenancy\DealerContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class LeadVehicleController extends Controller
{
    public function store(
        StoreLeadVehicleRequest $request,
        int $lead,
        DealerContext $dealerContext,
    ): RedirectResponse {
        $lead = $this->findLead($lead);
        Gate::authorize('update', $lead);

        $vehicle = Vehicle::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->with('extra')
            ->findOrFail($request->integer('vehicle_id'));

        LeadVehicle::query()->create([
            'lead_id' => $lead->getKey(),
            'dealer_id' => $dealerContext->id(),
            'vehicle_id' => $vehicle->getKey(),
            'registration' => $vehicle->registration,
            'make' => $vehicle->make_name,
            'model' => $vehicle->model_name,
            'trim' => $vehicle->trim,
            'saved' => now(),
            'custom' => [],
            'image' => $vehicle->extra?->image,
            'status' => 'active',
        ]);

        return redirect()
            ->route('app.leads.show', $lead)
            ->with('status', 'Vehicle added to the lead history.');
    }

    public function destroy(int $lead, int $leadVehicle): RedirectResponse
    {
        $lead = $this->findLead($lead);
        Gate::authorize('update', $lead);

        LeadVehicle::query()
            ->forCurrentDealer()
            ->where('lead_id', $lead->getKey())
            ->where('status', 'active')
            ->findOrFail($leadVehicle)
            ->update(['status' => 'deleted']);

        return redirect()
            ->route('app.leads.show', $lead)
            ->with('status', 'Vehicle removed from the lead history.');
    }

    private function findLead(int $lead): Lead
    {
        return Lead::query()
            ->forCurrentDealer()
            ->whereIn('status', array_column(LeadStatus::options(), 'value'))
            ->findOrFail($lead);
    }
}
