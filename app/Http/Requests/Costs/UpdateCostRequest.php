<?php

namespace App\Http\Requests\Costs;

use App\Models\Cost;

final class UpdateCostRequest extends CostWriteRequest
{
    public function authorize(): bool
    {
        $cost = Cost::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->find($this->route('cost'));

        return $cost !== null && ($this->user()?->can('update', $cost) ?? false);
    }
}
