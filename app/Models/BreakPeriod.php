<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BreakPeriod extends LegacyModel
{
    protected $table = 'breaks';

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }
}
