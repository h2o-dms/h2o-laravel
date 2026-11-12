<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class VehicleModel extends LegacyModel
{
    protected $table = 'models';

    public static function matchNames(string $make, string $name, ?int $dealerId = null): ?self
    {
        $normalize = fn ($value) => trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii((string) $value))));
        $make = $normalize($make);
        $name = $normalize($name);
        if ($make === '' || $name === '') {
            return null;
        }
        $candidates = self::query()->availableToDealer($dealerId)->selectable()
            ->orderByRaw('CASE WHEN dealer_id IS NULL THEN 1 ELSE 0 END')->orderBy('id')->get()->filter(fn ($model) => in_array($make,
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

    public function scopeAvailableToDealer(Builder $query, ?int $dealerId): Builder
    {
        return $dealerId === null
            ? $query->whereNull('dealer_id')
            : $query->where(fn (Builder $available) => $available->whereNull('dealer_id')->orWhere('dealer_id', $dealerId));
    }
}
