<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Layout extends LegacyModel
{
    protected $table = 'layouts';

    public function pages(): HasMany
    {
        return $this->hasMany(Page::class, 'layout_id', 'id');
    }
}
