<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VehicleType extends LegacyModel
{
    protected $table = 'vehicle_types';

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
