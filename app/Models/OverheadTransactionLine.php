<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OverheadTransactionLine extends LegacyModel
{
    protected $table = 'overheads_transactions_lines';

    public $timestamps = true;

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'gross_amount' => 'decimal:2',
            'net_amount' => 'decimal:2',
            'qty' => 'decimal:3',
            'total' => 'decimal:2',
            'vat_amount' => 'decimal:2',
            'vat_rate' => 'decimal:2',
        ];
    }

    public function creditedTransactionLine(): BelongsTo
    {
        return $this->belongsTo(self::class, 'credited_transaction_line_id', 'id');
    }

    public function overhead(): BelongsTo
    {
        return $this->belongsTo(Cost::class, 'overhead_id', 'id');
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(OverheadTransaction::class, 'transaction_id', 'id');
    }

    public function vatType(): BelongsTo
    {
        return $this->belongsTo(VatType::class, 'vat_type_id', 'id');
    }
}
