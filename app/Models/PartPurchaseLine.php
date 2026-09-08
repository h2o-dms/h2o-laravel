<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PartPurchaseLine extends LegacyModel
{
    protected $table = 'parts_purchases_lines';

    public $timestamps = true;

    protected function casts(): array
    {
        return [
            'gross_amount' => 'decimal:2',
            'net_amount' => 'decimal:2',
            'qty' => 'decimal:3',
            'unit_cost_net' => 'decimal:2',
            'vat_amount' => 'decimal:2',
            'vat_rate' => 'decimal:2',
        ];
    }

    public function creditedPurchaseLine(): BelongsTo
    {
        return $this->belongsTo(self::class, 'credited_purchase_line_id', 'id');
    }

    public function creditLines(): HasMany
    {
        return $this->hasMany(self::class, 'credited_purchase_line_id', 'id');
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class, 'part_id', 'id');
    }

    public function partPurchase(): BelongsTo
    {
        return $this->belongsTo(PartPurchase::class, 'purchase_id', 'id');
    }

    public function purchase(): BelongsTo
    {
        return $this->partPurchase();
    }

    public function vatType(): BelongsTo
    {
        return $this->belongsTo(VatType::class, 'vat_type_id', 'id');
    }
}
