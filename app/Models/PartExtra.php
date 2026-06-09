<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartExtra extends LegacyModel
{
    protected $table = 'parts_extras';

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class, 'id', 'id');
    }
}
