<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Quote extends LegacyModel
{
    protected $table = 'quotes';

    protected function casts(): array
    {
        return [
            'apr_id' => 'integer',
            'date' => 'datetime',
            'number' => 'integer',
            'update_date' => 'datetime',
            'version' => 'integer',
        ];
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function apr(): BelongsTo
    {
        return $this->belongsTo(Apr::class, 'apr_id', 'id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'lead_id', 'id');
    }

    public function quoteLines(): HasMany
    {
        return $this->hasMany(QuoteLine::class, 'quote_id', 'id');
    }
}
