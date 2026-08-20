<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VatType extends LegacyModel
{
    protected $table = 'vat_types';

    protected function casts(): array
    {
        return [
            'include_in_tax_report' => 'boolean',
        ];
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function saleExtras(): HasMany
    {
        return $this->hasMany(SaleExtra::class, 'vat_type_id', 'id');
    }

    public function saleCharges(): HasMany
    {
        return $this->hasMany(SaleCharge::class, 'vat_type_id', 'id');
    }

    public function saleFinancials(): HasMany
    {
        return $this->hasMany(SaleFinancial::class, 'vat_type_id', 'id');
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class, 'vat_type_id', 'id');
    }
}
