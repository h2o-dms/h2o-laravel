<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OpeningTime extends LegacyModel
{
    protected $table = 'opening_times';

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(PipelineCategory::class, 'group_id', 'id');
    }
}
