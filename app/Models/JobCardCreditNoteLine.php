<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobCardCreditNoteLine extends LegacyModel
{
    public $timestamps = true;

    protected function casts(): array
    {
        return [
            'gross_amount' => 'decimal:2',
            'net_amount' => 'decimal:2',
            'quantity' => 'decimal:3',
            'return_to_stock' => 'boolean',
            'vat_amount' => 'decimal:2',
        ];
    }

    public function creditNote(): BelongsTo
    {
        return $this->belongsTo(JobCardCreditNote::class, 'job_card_credit_note_id');
    }

    public function jobCardLine(): BelongsTo
    {
        return $this->belongsTo(JobCardLine::class);
    }

    public function inventoryMovement(): BelongsTo
    {
        return $this->belongsTo(PartInventoryMovement::class);
    }
}
