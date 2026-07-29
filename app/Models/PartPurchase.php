<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PartPurchase extends LegacyModel
{
    protected $table = 'parts_purchases';

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id', 'id');
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function partPurchaseLines(): HasMany
    {
        return $this->hasMany(PartPurchaseLine::class, 'purchase_id', 'id');
    }
}
