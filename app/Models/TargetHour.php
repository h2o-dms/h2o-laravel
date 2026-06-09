<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TargetHour extends LegacyModel
{
    protected $table = 'target_hours';

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(PipelineCategory::class, 'group_id', 'id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
