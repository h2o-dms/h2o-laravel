<?php

namespace App\Vehicles;

use App\Models\User;
use App\Models\Vehicle;
use App\Sales\Financials\DecimalMoney;
use Illuminate\Support\Str;

final class RecordVehicleRetailPrice
{
    public function handle(Vehicle $vehicle, string $old, User $actor, bool $created = false): void
    {
        $new = (string) $vehicle->sticker_price;
        if (! $created && DecimalMoney::cents($old) === DecimalMoney::cents($new)) {
            return;
        }
        $vehicle->vehicleLogs()->create([
            'dealer_id' => $vehicle->dealer_id, 'vehicle_stock_number' => $vehicle->stock_number,
            'vehicle_registration' => Str::limit($vehicle->registration, 64, ''), 'vehicle_name' => Str::limit(trim($vehicle->make_name.' '.$vehicle->model_name), 255, ''),
            'field' => 'vehicleStickerPrice', 'field_label' => 'Retail Price', 'value_type' => 'price', 'event' => $created ? 'created' : 'updated',
            'old_data' => $created ? '' : $old, 'old_value' => $created ? '' : $old, 'new_data' => $new, 'new_value' => $new,
            'user_id' => $actor->id, 'user' => $actor->name, 'date' => now('UTC'),
        ]);
    }
}
