<?php

namespace App\Models;

use App\Models\Concerns\BelongsToDealer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentSequence extends LegacyModel
{
    use BelongsToDealer;

    protected $table = 'document_sequences';

    public $timestamps = true;

    protected function casts(): array
    {
        return [
            'next_number' => 'integer',
        ];
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }
}
