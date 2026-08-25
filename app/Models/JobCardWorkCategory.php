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

    public function jobCards(): HasMany
    {
        return $this->hasMany(JobCard::class, 'job_card_work_category_id', 'id');
    }
}
