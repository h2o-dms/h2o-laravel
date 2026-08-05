<?php

namespace App\Models\Concerns;

use App\Models\Dealer;
use App\Tenancy\DealerContext;
use Illuminate\Database\Eloquent\Builder;

trait BelongsToDealer
{
    public function scopeForDealer(Builder $query, Dealer|int $dealer): Builder
    {
        $dealerId = $dealer instanceof Dealer ? $dealer->getKey() : $dealer;

        return $query->where($this->qualifyColumn('dealer_id'), $dealerId);
    }

    public function scopeForCurrentDealer(Builder $query): Builder
    {
        return $this->scopeForDealer($query, app(DealerContext::class)->id());
    }

    public function belongsToDealer(Dealer|int $dealer): bool
    {
        $dealerId = $dealer instanceof Dealer ? $dealer->getKey() : $dealer;

        return (int) $this->getAttribute('dealer_id') === (int) $dealerId;
    }
}
