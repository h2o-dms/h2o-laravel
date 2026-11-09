<?php

namespace App\Models;

use App\Casts\NullableDecimal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VehicleExtra extends LegacyModel
{
    protected $table = 'vehicle_extras';

    protected function casts(): array
    {
        return [
            'custom' => 'array',
            'demo_source_id' => 'integer',
            'exciting_features' => 'array',
            'features' => 'array',
            'finance_option_api' => 'array',
            'first_reg' => 'datetime',
            'import_data' => 'array',
            'images' => 'array',
            'last_check' => 'date',
            'nct_expiry' => 'datetime',
            'stock_provision' => NullableDecimal::class.':2',
            'stocking_balance' => NullableDecimal::class.':2',
            'vehicle_api' => 'array',
            'xero_tracking' => 'array',
        ];
    }

    public function keyboard(): BelongsTo
    {
        return $this->belongsTo(Keyboard::class, 'key_location', 'id');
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
