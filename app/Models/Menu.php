<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Menu extends LegacyModel
{
    protected $table = 'menus';

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id', 'id');
    }
}
