<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Absence extends LegacyModel
{
    protected $table = 'absences';

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
