<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class Apr extends LegacyModel
{
    protected $table = 'aprs';

    protected function casts(): array
    {
        return [
            'periods' => 'array',
        ];
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class, 'apr_id', 'id');
    }

    public function scopeSelectable(Builder $query): Builder
    {
        return Schema::hasColumn($this->getTable(), 'status') ? $query->where('status', 'active') : $query;
    }
}
