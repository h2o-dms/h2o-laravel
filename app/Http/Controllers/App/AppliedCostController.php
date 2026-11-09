<?php

namespace App\Http\Controllers\App;

use App\Costs\AppliedCostData;
use App\Costs\CostCategory;
use App\Costs\SaveAppliedVehicleCost;
use App\Http\Controllers\Controller;
use App\Http\Requests\Costs\ReverseAppliedCostRequest;
use App\Http\Requests\Costs\StoreAppliedCostRequest;
use App\Http\Requests\Costs\UpdateAppliedCostRequest;
use App\Models\AppliedCost;
use App\Models\Cost;
use App\Models\Vehicle;
use App\Sales\Financials\RecalculateVehicleSaleFinancials;
use App\VatRates\VatRateType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class AppliedCostController extends Controller
{
    public function create(int $vehicle): Response
    {
        $vehicle = $this->findVehicle($vehicle);

        Gate::authorize('create', [AppliedCost::class, $vehicle]);

        return $this->formResponse($vehicle, null);
    }

    public function store(
        StoreAppliedCostRequest $request,
        int $vehicle,
        SaveAppliedVehicleCost $save,
        RecalculateVehicleSaleFinancials $recalculate,
    ): RedirectResponse {
        $vehicle = $this->findVehicle($vehicle);

        Gate::authorize('create', [AppliedCost::class, $vehicle]);

        $save->handle(
            vehicle: $vehicle,
            cost: $request->selectedCost(),
            user: $request->user(),
            netAmount: $request->validated('net_amount'),
            dateApplied: $request->validated('date_applied'),
            description: $request->validated('description'),
        );
        $recalculate->handle($vehicle);

        return redirect()
            ->route('app.vehicles.show', $vehicle)
            ->with('status', 'Cost applied to vehicle successfully.');
    }

    public function edit(int $vehicle, int $appliedCost): Response
    {
        $vehicle = $this->findVehicle($vehicle);
        $appliedCost = $this->findAppliedCost($vehicle, $appliedCost);

        Gate::authorize('update', $appliedCost);

        return $this->formResponse($vehicle, $appliedCost);
    }

    public function update(
        UpdateAppliedCostRequest $request,
        int $vehicle,
        int $appliedCost,
        SaveAppliedVehicleCost $save,
        RecalculateVehicleSaleFinancials $recalculate,
    ): RedirectResponse {
        $vehicle = $this->findVehicle($vehicle);
        $appliedCost = $this->findAppliedCost($vehicle, $appliedCost);

        Gate::authorize('update', $appliedCost);

        $save->handle(
            vehicle: $vehicle,
            cost: $request->selectedCost(),
            user: $request->user(),
            netAmount: $request->validated('net_amount'),
            dateApplied: $request->validated('date_applied'),
            description: $request->validated('description'),
            appliedCost: $appliedCost,
        );
        $recalculate->handle($vehicle);

        return redirect()
            ->route('app.vehicles.show', $vehicle)
            ->with('status', 'Applied cost updated successfully.');
    }

    public function reverse(
        ReverseAppliedCostRequest $request,
        int $vehicle,
        int $appliedCost,
        RecalculateVehicleSaleFinancials $recalculate,
    ): RedirectResponse {
        $vehicle = $this->findVehicle($vehicle);
        $appliedCost = $this->findAppliedCost($vehicle, $appliedCost);

        Gate::authorize('reverse', $appliedCost);

        DB::transaction(function () use ($request, $appliedCost): void {
            $appliedCost = AppliedCost::query()->lockForUpdate()->findOrFail($appliedCost->getKey());

            if ($appliedCost->status !== 'active') {
                abort(409, 'This cost has already been reversed.');
            }

            $appliedCost->update([
                'status' => 'reversed',
                'reversed_at' => now('UTC'),
                'reversed_by_user_id' => $request->user()->getKey(),
                'reversal_reason' => $request->validated('reason'),
                'updated_by_user_id' => $request->user()->getKey(),
            ]);
        }, 3);
        $recalculate->handle($vehicle);

        return redirect()
            ->route('app.vehicles.show', $vehicle)
            ->with('status', 'Applied cost reversed successfully.');
    }

    private function formResponse(Vehicle $vehicle, ?AppliedCost $appliedCost): Response
    {
        return Inertia::render('App/Vehicles/Costs/Form', [
            'mode' => $appliedCost ? 'edit' : 'create',
            'vehicle' => [
                'id' => (int) $vehicle->getKey(),
                'registration' => $vehicle->registration,
                'display_name' => trim("{$vehicle->make_name} {$vehicle->model_name} {$vehicle->trim}"),
            ],
            'applied_cost' => $appliedCost ? AppliedCostData::forForm($appliedCost) : null,
            'costs' => $this->costOptions(),
            'action' => $appliedCost
                ? route('app.vehicles.costs.update', [$vehicle, $appliedCost])
                : route('app.vehicles.costs.store', $vehicle),
        ]);
    }

    private function costOptions(): array
    {
        return Cost::query()
            ->forCurrentDealer()
            ->where('status', 'active')->whereNotIn('category_key', ['overhead', 'transactions', 'quote_add_on'])
            ->whereNotIn('category_key', [
                CostCategory::Overhead->value,
                CostCategory::Transactions->value,
                CostCategory::QuoteAddOn->value,
            ])
            ->with('purchaseVatType')
            ->orderBy('category')
            ->orderBy('name')
            ->get()
            ->map(fn (Cost $cost): array => [
                'id' => (int) $cost->getKey(),
                'name' => $cost->name,
                'category' => $cost->category_key->label(),
                'default_amount' => $cost->default_amount,
                'is_internal_warranty' => $cost->is_internal_warranty,
                'vat_rate' => $cost->vatRateFor(VatRateType::Purchases),
            ])
            ->all();
    }

    private function findVehicle(int $vehicle): Vehicle
    {
        return Vehicle::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->findOrFail($vehicle);
    }

    private function findAppliedCost(Vehicle $vehicle, int $appliedCost): AppliedCost
    {
        return AppliedCost::query()
            ->forCurrentDealer()
            ->where('vehicle_id', $vehicle->getKey())
            ->where('status', '!=', 'deleted')
            ->with('vehicle')
            ->findOrFail($appliedCost);
    }
}
