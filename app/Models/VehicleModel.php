<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class VehicleModel extends LegacyModel
{
    protected $table = 'models';

    public static function matchNames(string $make, string $name): ?self
    {
        $normalize = fn ($value) => trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower((string) $value)));
        $make = $normalize($make);
        $name = $normalize($name);
        if ($make === '' || $name === '') {
            return null;
        }
        $candidates = self::query()->selectable()->get()->filter(fn ($model) => in_array($make,
            [$normalize($model->make), $normalize($model->motorcheck_make)], true));
        $exact = $candidates->first(fn ($model) => in_array($name,
            [$normalize($model->name), $normalize($model->motorcheck_model)], true));

        return $exact ?? $candidates->sortByDesc(fn ($model) => strlen($normalize($model->name)))
            ->first(fn ($model) => $normalize($model->name) !== '' && str_starts_with($name, $normalize($model->name).' '));
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class, 'model_id', 'id');
    }

    public function scopeSelectable(Builder $query): Builder
    {
        return Schema::hasColumn($this->getTable(), 'status') ? $query->where('status', 'active') : $query;
    }
}
