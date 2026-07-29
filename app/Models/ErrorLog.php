<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ErrorLog extends LegacyModel
{
    protected $table = 'error_logs';

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
