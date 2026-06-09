<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Automation extends LegacyModel
{
    protected $table = 'automations';

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }
}
