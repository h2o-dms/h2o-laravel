<?php

namespace App\Http\Requests\Costs;

use App\Models\AppliedCost;

final class UpdateAppliedCostRequest extends AppliedCostWriteRequest
{
    public function authorize(): bool
    {
        $appliedCost = AppliedCost::query()
            ->forCurrentDealer()
            ->where('vehicle_id', $this->route('vehicle'))
            ->find($this->route('appliedCost'));

        return $appliedCost !== null
            && ($this->user()?->can('update', $appliedCost) ?? false);
    }
}
