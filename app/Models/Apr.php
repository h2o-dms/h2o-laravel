<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Apr extends LegacyModel
{
    protected $table = 'aprs';

    protected function casts(): array
    {
        return [
            'periods' => 'array',
        ];
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class, 'apr_id', 'id');
    }
}
