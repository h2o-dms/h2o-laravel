<?php

namespace App\Http\Requests\Vehicles;

use App\Models\Vehicle;

class StoreVehicleRequest extends VehicleWriteRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Vehicle::class) ?? false;
    }
}
