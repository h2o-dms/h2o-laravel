<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VehicleSaleCreditNoteLine extends LegacyModel
{
    public $timestamps = true;

    protected function casts(): array
    {
        return [
            'gross_amount' => 'decimal:2',
            'net_amount' => 'decimal:2',
            'vat_amount' => 'decimal:2',
        ];
    }

    public function creditNote(): BelongsTo
    {
        return $this->belongsTo(VehicleSaleCreditNote::class, 'vehicle_sale_credit_note_id');
    }

    public function financialDocumentLine(): BelongsTo
    {
        return $this->belongsTo(FinancialDocumentLine::class);
    }
}
