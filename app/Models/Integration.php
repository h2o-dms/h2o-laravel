<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Integration extends LegacyModel
{
    protected $table = 'integrations';

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }
}
