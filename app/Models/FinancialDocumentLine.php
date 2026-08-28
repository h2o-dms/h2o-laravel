<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FinancialDocumentLine extends LegacyModel
{
    public $timestamps = true;

    protected function casts(): array
    {
        return [
            'discount_amount' => 'decimal:2',
            'gross_amount' => 'decimal:2',
            'net_amount' => 'decimal:2',
            'quantity' => 'decimal:3',
            'unit_amount_net' => 'decimal:2',
            'vat_amount' => 'decimal:2',
            'vat_rate' => 'decimal:2',
        ];
    }

    public function creditedLine(): BelongsTo
    {
        return $this->belongsTo(self::class, 'credited_line_id', 'id');
    }

    public function creditLines(): HasMany
    {
        return $this->hasMany(self::class, 'credited_line_id', 'id');
    }

    public function financialDocument(): BelongsTo
    {
        return $this->belongsTo(FinancialDocument::class, 'financial_document_id', 'id');
    }

    public function vehicleSaleCreditNoteLines(): HasMany
    {
        return $this->hasMany(VehicleSaleCreditNoteLine::class);
    }
}
