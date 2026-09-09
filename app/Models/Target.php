<?php

namespace App\Models;

use App\Models\Concerns\BelongsToDealer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Target extends LegacyModel
{
    use BelongsToDealer;

    protected $table = 'targets';

    protected $guarded = ['user_dimension_key'];

    protected function casts(): array
    {
        return [
            'field_id' => 'integer',
            'month' => 'integer',
            'split_id' => 'integer',
            'user_id' => 'integer',
            'value' => 'decimal:2',
            'year' => 'integer',
        ];
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function field(): BelongsTo
    {
        return $this->belongsTo(TargetField::class, 'field_id', 'id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
