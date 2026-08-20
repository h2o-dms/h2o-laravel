<?php

namespace App\Http\Requests\Costs;

use App\Models\Cost;

final class StoreCostRequest extends CostWriteRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Cost::class) ?? false;
    }
}
