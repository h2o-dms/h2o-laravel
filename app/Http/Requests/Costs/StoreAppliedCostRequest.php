<?php

namespace App\Http\Requests\Costs;

use App\Models\AppliedCost;
use App\Models\Vehicle;

final class StoreAppliedCostRequest extends AppliedCostWriteRequest
{
    public function authorize(): bool
    {
        $vehicle = Vehicle::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->find($this->route('vehicle'));

        return $vehicle !== null
            && ($this->user()?->can('create', [AppliedCost::class, $vehicle]) ?? false);
    }
}
