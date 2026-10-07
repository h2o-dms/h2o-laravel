<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class VehicleModel extends LegacyModel
{
    protected $table = 'models';

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class, 'model_id', 'id');
    }

    public function scopeSelectable(Builder $query): Builder
    {
        return Schema::hasColumn($this->getTable(), 'status') ? $query->where('status', 'active') : $query;
    }
}
