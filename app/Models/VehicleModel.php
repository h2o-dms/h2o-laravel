<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class VehicleModel extends LegacyModel
{
    protected $table = 'models';

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class, 'model_id', 'id');
    }
}
