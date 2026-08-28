<?php

namespace App\Models;

use App\Models\Concerns\BelongsToDealer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VehicleSaleCreditNote extends LegacyModel
{
    use BelongsToDealer;

    public $timestamps = true;

    protected function casts(): array
    {
        return [
            'document_date' => 'date',
            'gross_total' => 'decimal:2',
            'is_full_credit' => 'boolean',
            'net_total' => 'decimal:2',
            'number' => 'integer',
            'posted_at' => 'datetime',
            'vat_total' => 'decimal:2',
        ];
    }

    public function financialDocument(): BelongsTo
    {
        return $this->belongsTo(FinancialDocument::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(VehicleSaleCreditNoteLine::class);
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by_user_id');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }
}
