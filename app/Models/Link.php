<?php

namespace App\Models;

use App\Models\Concerns\BelongsToDealer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Link extends LegacyModel
{
    use BelongsToDealer;

    protected function casts(): array
    {
        return ['saved' => 'datetime'];
    }

    protected $table = 'links';

    public function scopeForRegistration(Builder $query, string $registration): Builder
    {
        return $query->whereRaw("REPLACE(REPLACE(UPPER(TRIM(registration)), ' ', ''), '-', '') = ?", [$registration]);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id', 'id');
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id', 'id');
    }
}
