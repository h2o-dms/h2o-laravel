<?php

namespace App\Models;

use App\Models\Concerns\BelongsToDealer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VehicleType extends LegacyModel
{
    use BelongsToDealer;

    protected $table = 'vehicle_types';

    protected function casts(): array
    {
        return [
            'include_current_stock_calc' => 'boolean',
            'include_days_in_stock_calc' => 'boolean',
            'include_retail_average_calc' => 'boolean',
            'include_sold_days_in_stock_calc' => 'boolean',
            'include_vehicle_stock_calc' => 'boolean',
        ];
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function vehicleTypeLogs(): HasMany
    {
        return $this->hasMany(VehicleTypeLog::class, 'vehicle_type_id', 'id');
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class, 'type_id', 'id');
    }
}
