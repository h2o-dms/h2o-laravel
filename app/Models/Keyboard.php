<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Keyboard extends LegacyModel
{
    protected $table = 'keyboards';

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }
}
