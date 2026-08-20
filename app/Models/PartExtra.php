<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartExtra extends LegacyModel
{
    protected $table = 'parts_extras';

    public $timestamps = true;

    protected function casts(): array
    {
        return [
            'cost_price' => 'decimal:2',
            'custom' => 'array',
            'price' => 'decimal:2',
            'retail_price' => 'decimal:2',
            'retail_vat' => 'decimal:2',
            'service_vat' => 'decimal:2',
        ];
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class, 'id', 'id');
    }
}
