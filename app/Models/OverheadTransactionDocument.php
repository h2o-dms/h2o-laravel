<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OverheadTransactionDocument extends LegacyModel
{
    protected $table = 'overheads_transactions_documents';

    public $timestamps = true;

    protected function casts(): array
    {
        return [
            'created' => 'datetime',
            'size' => 'integer',
        ];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id', 'id');
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(OverheadTransaction::class, 'transaction_id', 'id');
    }
}
