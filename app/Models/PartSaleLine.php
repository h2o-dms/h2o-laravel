<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PartSaleLine extends LegacyModel
{
    protected $table = 'parts_sales_lines';

    public $timestamps = true;

    protected function casts(): array
    {
        return [
            'discount_amount' => 'decimal:2',
            'discount_rate' => 'decimal:2',
            'gross_amount' => 'decimal:2',
            'legacy_net_amount' => 'decimal:2',
            'legacy_vat_value' => 'decimal:2',
            'net_amount' => 'decimal:2',
            'quantity' => 'decimal:3',
            'unit_cost_net_snapshot' => 'decimal:2',
            'unit_price_after_discount_net' => 'decimal:2',
            'unit_price_net' => 'decimal:2',
            'vat_amount' => 'decimal:2',
            'vat_rate' => 'decimal:2',
        ];
    }

    public function creditedPartSaleLine(): BelongsTo
    {
        return $this->belongsTo(self::class, 'credited_part_sale_line_id', 'id');
    }

    public function creditLines(): HasMany
    {
        return $this->hasMany(self::class, 'credited_part_sale_line_id', 'id');
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class, 'part_id', 'id');
    }

    public function partSale(): BelongsTo
    {
        return $this->belongsTo(PartSale::class, 'part_sale_id', 'id');
    }

    public function sale(): BelongsTo
    {
        return $this->partSale();
    }

    public function vatType(): BelongsTo
    {
        return $this->belongsTo(VatType::class, 'vat_type_id', 'id');
    }
}
