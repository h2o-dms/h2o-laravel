<?php

namespace App\Models;

use App\Models\Concerns\BelongsToDealer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VehiclePurchaseBill extends LegacyModel
{
    use BelongsToDealer;

    public $timestamps = true;

    public function financialDocument(): BelongsTo
    {
        return $this->belongsTo(FinancialDocument::class);
    }
}
