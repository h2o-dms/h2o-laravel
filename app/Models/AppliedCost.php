<?php

namespace App\Models;

use App\Models\Concerns\BelongsToDealer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppliedCost extends LegacyModel
{
    use BelongsToDealer;

    protected $table = 'applied_costs';

    public $timestamps = true;

    protected $attributes = [
        'is_internal_warranty_snapshot' => false,
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'created_at' => 'datetime',
            'date_applied' => 'datetime',
            'gross_amount' => 'decimal:2',
            'is_internal_warranty_snapshot' => 'boolean',
            'is_supplier_invoice' => 'boolean',
            'source_id' => 'integer',
            'reversed_at' => 'datetime',
            'updated_at' => 'datetime',
            'vat' => 'decimal:2',
            'vat_rate' => 'decimal:2',
        ];
    }

    public function cost(): BelongsTo
    {
        return $this->belongsTo(Cost::class, 'cost_id', 'id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id', 'id');
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function reversedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by_user_id', 'id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id', 'id');
    }

    public function vatType(): BelongsTo
    {
        return $this->belongsTo(VatType::class, 'vat_type_id', 'id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id', 'id');
    }
}
