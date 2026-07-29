<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobCardNotification extends LegacyModel
{
    protected $table = 'job_cards_notifications';

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_id', 'id');
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }
}
