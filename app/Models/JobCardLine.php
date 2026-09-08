<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobCardLine extends LegacyModel
{
    protected $table = 'job_cards_lines';

    protected function casts(): array
    {
        return [
            'discount' => 'decimal:2',
            'gross_amount_snapshot' => 'decimal:2',
            'net_amount_snapshot' => 'decimal:2',
            'price' => 'decimal:2',
            'processed' => 'boolean',
            'qty' => 'decimal:2',
            'total' => 'decimal:2',
            'unit_cost_net_snapshot' => 'decimal:2',
            'vat' => 'decimal:2',
            'vat_amount_snapshot' => 'decimal:2',
        ];
    }

    public function jobCard(): BelongsTo
    {
        return $this->belongsTo(JobCard::class, 'job_card_id', 'id');
    }

    public function inventoryMovement(): BelongsTo
    {
        return $this->belongsTo(PartInventoryMovement::class, 'inventory_movement_id', 'id');
    }

    public function appliedCost(): BelongsTo
    {
        return $this->belongsTo(AppliedCost::class, 'applied_cost_id', 'id');
    }

    public function creditNoteLines(): HasMany
    {
        return $this->hasMany(JobCardCreditNoteLine::class);
    }

    public function vatType(): BelongsTo
    {
        return $this->belongsTo(VatType::class, 'vat_type_id', 'id');
    }
}
