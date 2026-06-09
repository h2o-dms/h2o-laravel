<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartSaleLine extends LegacyModel
{
    protected $table = 'parts_sales_lines';

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class, 'part_id', 'id');
    }

    public function partSale(): BelongsTo
    {
        return $this->belongsTo(PartSale::class, 'sale_id', 'id');
    }
}
