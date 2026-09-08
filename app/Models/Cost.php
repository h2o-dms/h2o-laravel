<?php

namespace App\Models;

use App\Costs\CostCategory;
use App\Models\Concerns\BelongsToDealer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cost extends LegacyModel
{
    use BelongsToDealer;

    protected $table = 'costs';

    public $timestamps = true;

    protected $attributes = [
        'is_internal_warranty' => false,
    ];

    protected function casts(): array
    {
        return [
            'category_key' => CostCategory::class,
            'default_amount' => 'decimal:2',
            'is_internal_warranty' => 'boolean',
            'vat_rate' => 'decimal:2',
        ];
    }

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

    public function vatType(): BelongsTo
    {
        return $this->belongsTo(VatType::class, 'vat_type_id', 'id');
    }
}
