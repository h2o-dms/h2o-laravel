<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobCardFault extends LegacyModel
{
    protected $table = 'job_cards_faults';

    public function jobCard(): BelongsTo
    {
        return $this->belongsTo(JobCard::class, 'job_card_id', 'id');
    }
}
