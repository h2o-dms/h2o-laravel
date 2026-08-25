<?php

namespace App\Models;

use App\Models\Concerns\BelongsToDealer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentPartner extends LegacyModel
{
    use BelongsToDealer;

    protected $table = 'payment_partners';

    public $timestamps = true;

    protected function casts(): array
    {
        return [
            'address' => 'array',
            'archived_at' => 'datetime',
            'supports_sales_finance' => 'boolean',
            'supports_warranty_claims' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    public function scopeSalesFinance(Builder $query): Builder
    {
        return $query->active()->where('supports_sales_finance', true);
    }

    public function scopeWarrantyProviders(Builder $query): Builder
    {
        return $query->active()->where('supports_warranty_claims', true);
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function jobCardsAsWarrantyProvider(): HasMany
    {
        return $this->hasMany(JobCard::class, 'warranty_partner_id', 'id');
    }

    public function vehicleSales(): HasMany
    {
        return $this->hasMany(Sale::class, 'payment_partner_id', 'id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id', 'id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id', 'id');
    }

    public function archivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archived_by_user_id', 'id');
    }
}
