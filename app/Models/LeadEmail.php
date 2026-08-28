<?php

namespace App\Models;

use App\Models\Concerns\BelongsToDealer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeadEmail extends LegacyModel
{
    use BelongsToDealer;

    protected $table = 'lead_emails';

    protected function casts(): array
    {
        return [
            'dealer_id' => 'integer',
            'lead_id' => 'integer',
            'attempts' => 'integer',
            'processed_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'lead_id', 'id');
    }
}
