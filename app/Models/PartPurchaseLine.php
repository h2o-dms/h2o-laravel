<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartPurchaseLine extends LegacyModel
{
    protected $table = 'parts_purchases_lines';

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class, 'part_id', 'id');
    }

    public function partPurchase(): BelongsTo
    {
        return $this->belongsTo(PartPurchase::class, 'purchase_id', 'id');
    }
}
