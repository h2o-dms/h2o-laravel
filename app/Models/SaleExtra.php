<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaleExtra extends LegacyModel
{
    protected $table = 'sales_extras';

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
