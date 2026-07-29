<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Content extends LegacyModel
{
    protected $table = 'contents';

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id', 'id');
    }
}
