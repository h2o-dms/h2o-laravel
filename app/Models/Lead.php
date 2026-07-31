<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Lead extends LegacyModel
{
    protected $table = 'leads';

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'customer_id', 'id');
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function leadVehicles(): HasMany
    {
        return $this->hasMany(LeadVehicle::class, 'lead_id', 'id');
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class, 'lead_id', 'id');
    }

    public function reminders(): MorphMany
    {
        return $this->morphMany(
            Reminder::class,
            'linkedObject',
            'linked_object_type',
            'linked_object_id',
            'id',
        );
    }

    public function salesperson(): BelongsTo
    {
        return $this->belongsTo(User::class, 'salesperson_id', 'id');
    }
}
