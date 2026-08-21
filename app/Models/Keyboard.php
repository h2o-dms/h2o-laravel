<?php

namespace App\Models;

use App\Models\Concerns\BelongsToDealer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Keyboard extends LegacyModel
{
    use BelongsToDealer;

    protected $table = 'keyboards';

    protected function casts(): array
    {
        return [
            'positions' => 'integer',
        ];
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function vehicleExtras(): HasMany
    {
        return $this->hasMany(VehicleExtra::class, 'key_location', 'id');
    }
}
