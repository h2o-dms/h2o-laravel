<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobCardNoteOutstanding extends LegacyModel
{
    protected $table = 'job_cards_notes_outstanding';

    public function jobCard(): BelongsTo
    {
        return $this->belongsTo(JobCard::class, 'job_id', 'id');
    }
}
