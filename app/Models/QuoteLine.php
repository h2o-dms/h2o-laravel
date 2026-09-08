<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuoteLine extends LegacyModel
{
    protected $table = 'quotes_lines';

    public $timestamps = true;

    protected function casts(): array
    {
        return [
            'discount_amount' => 'decimal:2',
            'discount_rate' => 'decimal:2',
            'gross_amount' => 'decimal:2',
            'net_amount' => 'decimal:2',
            'quantity' => 'decimal:3',
            'unit_price_net' => 'decimal:2',
            'vat_amount' => 'decimal:2',
            'vat_rate' => 'decimal:2',
        ];
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class, 'quote_id', 'id');
    }

    public function vatType(): BelongsTo
    {
        return $this->belongsTo(VatType::class, 'vat_type_id', 'id');
    }
}
