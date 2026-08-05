<?php

namespace App\Http\Requests\Vehicles;

use App\Models\Vehicle;

class UpdateVehicleRequest extends VehicleWriteRequest
{
    public function authorize(): bool
    {
        $vehicle = Vehicle::query()
            ->forCurrentDealer()
            ->find((int) $this->route('vehicle'));

        return $vehicle !== null
            && ($this->user()?->can('update', $vehicle) ?? false);
    }
}
