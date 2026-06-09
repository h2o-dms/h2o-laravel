<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Part extends LegacyModel
{
    protected $table = 'parts';

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function extra(): HasOne
    {
        return $this->hasOne(PartExtra::class, 'id', 'id');
    }

    public function lastSupplier(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'last_supplier_id', 'id');
    }

    public function partPurchaseLines(): HasMany
    {
        return $this->hasMany(PartPurchaseLine::class, 'part_id', 'id');
    }

    public function partSaleLines(): HasMany
    {
        return $this->hasMany(PartSaleLine::class, 'part_id', 'id');
    }
}
