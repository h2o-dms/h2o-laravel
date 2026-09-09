<?php

namespace App\Models;

use App\Models\Concerns\BelongsToDealer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Report extends LegacyModel
{
    use BelongsToDealer;

    protected $table = 'reports';

    protected function casts(): array
    {
        return [
            'created_date' => 'datetime',
            'fields' => 'array',
            'is_system' => 'boolean',
            'rules' => 'array',
            'share' => 'array',
            'updated_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id', 'id');
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }
}
