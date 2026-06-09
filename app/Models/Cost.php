<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cost extends LegacyModel
{
    protected $table = 'costs';

    public function appliedCosts(): HasMany
    {
        return $this->hasMany(AppliedCost::class, 'cost_id', 'id');
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function overheadTransactionLines(): HasMany
    {
        return $this->hasMany(OverheadTransactionLine::class, 'overhead_id', 'id');
    }
}
