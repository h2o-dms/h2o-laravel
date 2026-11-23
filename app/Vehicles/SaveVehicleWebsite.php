<?php

namespace App\Vehicles;

use App\Models\User;
use App\Models\Vehicle;

final class SaveVehicleWebsite
{
    public function __construct(private RecordVehicleRetailPrice $history) {}

    public function handle(Vehicle $vehicle, array $data, User $user): void
    {
        if (array_key_exists('retail_price', $data)) {
            $old = (string) $vehicle->sticker_price;
            $vehicle->update(['sticker_price' => $data['retail_price']]);
            $this->history->handle($vehicle, $old, $user);
        }
        if (array_key_exists('salesperson_id', $data)) {
            $vehicle->update(['salesperson_id' => $data['salesperson_id']]);
        }
        $attributes = [];
        foreach (['price_including_vat' => 'inc_vat_price_api', 'description' => 'vehicle_description'] as $key => $column) {
            if (array_key_exists($key, $data)) {
                $attributes[$column] = $data[$key];
            }
        }
        $api = $vehicle->extra?->vehicle_api ?? [];
        foreach (['derivative' => 'trim', 'engine_cc' => 'engine size', 'body_type' => 'body type', 'fuel_type' => 'fuel type'] as $key => $column) {
            if (array_key_exists($key, $data)) {
                if ($data[$key] === null || trim($data[$key]) === '') {
                    unset($api[$column]);
                } else {
                    $api[$column] = $data[$key];
                }
                $attributes['vehicle_api'] = $api;
            }
        }
        foreach (['feature_ids' => 'features', 'highlight_ids' => 'exciting_features'] as $key => $column) {
            if (array_key_exists($key, $data)) {
                $attributes[$column] = $key === 'feature_ids'
                    ? collect($data[$key])->mapWithKeys(fn ($id) => ['specs_'.$id => (string) $id])->all()
                    : array_map(fn ($id) => 'specs_'.$id, $data[$key]);
            }
        }
        if ($attributes) {
            if (! $vehicle->extra) {
                $attributes = [...['colour' => '', 'engine' => '', 'body' => '', 'fuel' => '', 'odometer' => 0,
                    'odometer_type' => 'km', 'key_location' => 0, 'key_position' => 0, 'imported' => 'no'], ...$attributes];
            }
            $vehicle->extra()->updateOrCreate(['id' => $vehicle->id], $attributes);
        }
    }
}
