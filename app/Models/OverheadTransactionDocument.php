<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OverheadTransactionDocument extends LegacyModel
{
    protected $table = 'overheads_transactions_documents';

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(OverheadTransaction::class, 'transaction_id', 'id');
    }
}
