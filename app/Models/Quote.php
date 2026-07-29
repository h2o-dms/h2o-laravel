<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Quote extends LegacyModel
{
    protected $table = 'quotes';

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'lead_id', 'id');
    }

    public function partSales(): HasMany
    {
        return $this->hasMany(PartSale::class, 'quote_id', 'id');
    }

    public function quoteLines(): HasMany
    {
        return $this->hasMany(QuoteLine::class, 'quote_id', 'id');
    }
}
