<?php

namespace App\Models;

use App\Models\Concerns\BelongsToDealer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuoteTemplate extends LegacyModel
{
    use BelongsToDealer;

    protected $table = 'quote_templates';

    protected function casts(): array
    {
        return [
            'lines' => 'array',
        ];
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }
}
