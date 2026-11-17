<?php

namespace App\Vehicles;

use App\Models\Contact;
use App\Models\Link;
use App\Models\Vehicle;

final class LinkSoldVehicle
{
    public function handle(Vehicle $vehicle, Contact $buyer, ?int $demoSource = null): void
    {
        $registration = str_replace([' ', '-'], '', strtoupper(trim((string) $vehicle->registration)));
        if ($registration === '') {
            return;
        }

        Link::query()->forDealer($vehicle->dealer_id)->where('status', 'active')
            ->where(fn ($query) => $query->whereIn('vehicle_id', array_filter([$vehicle->id, $demoSource]))
                ->orWhere(fn ($sameBuyer) => $sameBuyer->where('contact_id', $buyer->id)->forRegistration($registration)))
            ->update(['status' => 'archived']);

        Link::query()->create([
            'dealer_id' => $vehicle->dealer_id, 'contact_id' => $buyer->id, 'vehicle_id' => $vehicle->id,
            'registration' => $registration, 'make' => $vehicle->make_name, 'model' => $vehicle->model_name,
            'trim' => $vehicle->trim, 'vin' => $vehicle->chassis, 'status' => 'active', 'saved' => now('UTC'),
        ]);
    }
}
