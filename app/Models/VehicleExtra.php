<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VehicleExtra extends LegacyModel
{
    protected $table = 'vehicle_extras';

    public function tradeInContact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'trade_in_contact_id', 'id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'id', 'id');
    }
}
