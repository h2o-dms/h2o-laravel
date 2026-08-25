<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TargetHour extends LegacyModel
{
    protected $table = 'target_hours';

    protected function casts(): array
    {
        return [
            'start' => 'datetime',
            'end' => 'datetime',
        ];
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
