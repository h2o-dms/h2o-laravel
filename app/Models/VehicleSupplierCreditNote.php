<?php

namespace App\Models;

use App\Models\Concerns\BelongsToDealer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VehicleSupplierCreditNote extends LegacyModel
{
    use BelongsToDealer;

    public $timestamps = true;

    protected function casts(): array
    {
        return [
            'document_date' => 'date',
            'gross_total' => 'decimal:2',
            'net_total' => 'decimal:2',
            'number' => 'integer',
            'posted_at' => 'datetime',
            'vat_rate' => 'decimal:2',
            'vat_total' => 'decimal:2',
        ];
    }

    public function financialDocument(): BelongsTo
    {
        return $this->belongsTo(FinancialDocument::class);
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by_user_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function vatType(): BelongsTo
    {
        return $this->belongsTo(VatType::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }
}
