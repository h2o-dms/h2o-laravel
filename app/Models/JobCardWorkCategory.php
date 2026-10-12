<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobCardWorkCategory extends LegacyModel
{
    /** @var array<int, string> */
    public const CANONICAL_NAMES = [
        'Internal Work',
        'Manufacturer Warranty',
        '3rd Party Warranty',
        'Internal Warranty',
        'Retail Work',
        'Other',
    ];

    protected $table = 'job_card_work_categories';

    public function scopeCanonical(Builder $query): Builder
    {
        return $query->whereIn('name', self::CANONICAL_NAMES);
    }

    public function scopeAvailableToDealer(Builder $query, int $dealerId): Builder
    {
        return $query->where(fn ($scope) => $scope->where('dealer_id', $dealerId)->orWhere(fn ($global) => $global
            ->where(fn ($owner) => $owner->whereNull('dealer_id')->orWhere('dealer_id', 0))
            ->whereIn('name', self::CANONICAL_NAMES)));
    }

    public function scopeClosedPipelines(Builder $query): Builder
    {
        // Legacy jobClosedPipeline uses active global catDealer=0 categories,
        // independently of catJobStatus. Older rebuild data used NULL for globals.
        return $query->where('status', 'active')->where(fn ($global) => $global->where('dealer_id', 0)
            ->orWhere(fn ($legacy) => $legacy->whereNull('dealer_id')->whereIn('name', self::CANONICAL_NAMES)));
    }

    public function billingCategory(): string
    {
        return $this->billing_category ?: (in_array($this->name, self::CANONICAL_NAMES, true) ? $this->name : 'Other');
    }

    public function jobCards(): HasMany
    {
        return $this->hasMany(JobCard::class, 'job_card_work_category_id', 'id');
    }
}
