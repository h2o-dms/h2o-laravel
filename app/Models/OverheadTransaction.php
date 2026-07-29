<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OverheadTransaction extends LegacyModel
{
    protected $table = 'overheads_transactions';

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id', 'id');
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function overheadTransactionDocuments(): HasMany
    {
        return $this->hasMany(OverheadTransactionDocument::class, 'transaction_id', 'id');
    }

    public function overheadTransactionLines(): HasMany
    {
        return $this->hasMany(OverheadTransactionLine::class, 'transaction_id', 'id');
    }
}
