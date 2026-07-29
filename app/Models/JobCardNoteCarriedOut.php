<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobCardNoteCarriedOut extends LegacyModel
{
    protected $table = 'job_cards_notes_carried_out';

    public function jobCard(): BelongsTo
    {
        return $this->belongsTo(JobCard::class, 'job_id', 'id');
    }
}
