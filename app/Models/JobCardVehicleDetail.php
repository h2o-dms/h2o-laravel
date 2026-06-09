<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobCardVehicleDetail extends LegacyModel
{
    protected $table = 'job_cards_vehicle_details';

    public function jobCard(): BelongsTo
    {
        return $this->belongsTo(JobCard::class, 'job_card_id', 'id');
    }
}
