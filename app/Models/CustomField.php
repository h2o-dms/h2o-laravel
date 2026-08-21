<?php

namespace App\Models;

use App\Models\Concerns\BelongsToDealer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomField extends LegacyModel
{
    use BelongsToDealer;

    protected $table = 'custom_fields';

    protected function casts(): array
    {
        return [
            'options' => 'array',
        ];
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }
}
