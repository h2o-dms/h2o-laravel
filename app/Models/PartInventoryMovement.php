<?php

namespace App\Models;

use App\Models\Concerns\BelongsToDealer;
use App\Parts\PartMovementType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartInventoryMovement extends Model
{
    use BelongsToDealer;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'balance_after' => 'decimal:3',
            'movement_type' => PartMovementType::class,
            'occurred_at' => 'datetime',
            'quantity' => 'decimal:3',
            'unit_cost_gross' => 'decimal:2',
            'unit_cost_net' => 'decimal:2',
            'unit_cost_vat' => 'decimal:2',
            'unit_cost_vat_rate' => 'decimal:2',
        ];
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class, 'part_id', 'id');
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by_user_id', 'id');
    }
}
