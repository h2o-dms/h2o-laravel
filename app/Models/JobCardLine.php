<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobCardLine extends LegacyModel
{
    protected $table = 'job_cards_lines';

    protected function casts(): array
    {
        return [
            'discount' => 'decimal:2',
            'price' => 'decimal:2',
            'processed' => 'boolean',
            'qty' => 'decimal:2',
            'total' => 'decimal:2',
            'vat' => 'decimal:2',
        ];
    }

    public function jobCard(): BelongsTo
    {
        return $this->belongsTo(JobCard::class, 'job_card_id', 'id');
    }
}
