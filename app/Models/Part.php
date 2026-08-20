<?php

namespace App\Models;

use App\Models\Concerns\BelongsToDealer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Part extends LegacyModel
{
    use BelongsToDealer;

    protected $table = 'parts';

    public $timestamps = true;

    protected function casts(): array
    {
        return [
            'last_bought' => 'datetime',
            'last_sold' => 'datetime',
            'stock' => 'decimal:3',
        ];
    }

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

    public function inventoryMovements(): HasMany
    {
        return $this->hasMany(PartInventoryMovement::class, 'part_id', 'id');
    }

    public function jobCardLines(): HasMany
    {
        return $this->hasMany(JobCardLine::class, 'item_id', 'id')
            ->where('item_type', 'part');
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
