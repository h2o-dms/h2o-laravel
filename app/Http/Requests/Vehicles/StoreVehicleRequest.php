<?php

namespace App\Http\Requests\Vehicles;

use App\Models\Vehicle;
use Illuminate\Validation\Rule;

class StoreVehicleRequest extends VehicleWriteRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'purchase_costs' => ['nullable', 'array', 'max:50'],
            'purchase_costs.*.cost_id' => ['required', 'integer', Rule::exists('costs', 'id')->where(fn ($query) => $query
                ->where('dealer_id', $this->user()->dealer_id)->where('status', 'active')->whereNotIn('category_key', ['overhead', 'transactions', 'quote_add_on']))],
            'purchase_costs.*.net_amount' => ['required', 'decimal:0,2', 'min:0.01', 'max:99999999.99'],
        ];
    }

    public function authorize(): bool
    {
        return $this->user()?->can('create', Vehicle::class) ?? false;
    }
}
