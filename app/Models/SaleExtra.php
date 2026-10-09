<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaleExtra extends LegacyModel
{
    protected $table = 'sales_extras';

    protected function casts(): array
    {
        return [
            'custom_fields' => 'array',
            'date_recorded' => 'datetime',
            'deposit_payments' => 'array',
            'invoiced_method' => 'array',
            'sale_accessories' => 'array',
            'sale_costs' => 'array',
            'warranty_expiry' => 'datetime',
            'xero_tracking' => 'array',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'id', 'id');
    }

    public function tradeVehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'trade_vehicle_id', 'id');
    }

    public function vatType(): BelongsTo
    {
        return $this->belongsTo(VatType::class, 'vat_type_id', 'id');
    }
}
