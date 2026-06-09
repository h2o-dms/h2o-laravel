<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OverheadTransactionLine extends LegacyModel
{
    protected $table = 'overheads_transactions_lines';

    public function overhead(): BelongsTo
    {
        return $this->belongsTo(Cost::class, 'overhead_id', 'id');
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(OverheadTransaction::class, 'transaction_id', 'id');
    }
}
