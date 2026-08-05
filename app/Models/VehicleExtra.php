<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VehicleExtra extends LegacyModel
{
    protected $table = 'vehicle_extras';

    protected function casts(): array
    {
        return [
            'custom' => 'array',
            'exciting_features' => 'array',
            'features' => 'array',
            'finance_option_api' => 'array',
            'first_reg' => 'datetime',
            'import_data' => 'array',
            'last_check' => 'date',
            'nct_expiry' => 'datetime',
            'vehicle_api' => 'array',
            'xero_tracking' => 'array',
        ];
    }

    public function tradeInContact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'trade_in_contact_id', 'id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'id', 'id');
    }
}
