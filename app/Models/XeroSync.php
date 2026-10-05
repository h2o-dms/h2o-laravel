<?php

namespace App\Models;

use App\Models\Concerns\BelongsToDealer;
use Illuminate\Database\Eloquent\Relations\HasMany;

class XeroSync extends LegacyModel
{
    use BelongsToDealer;

    public $timestamps = true;

    protected function casts(): array
    {
        return ['payload' => 'array', 'remote_state' => 'array', 'first_sent_at' => 'datetime', 'checked_at' => 'datetime'];
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(XeroSyncAttempt::class);
    }
}
