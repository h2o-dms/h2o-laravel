<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class TargetField extends LegacyModel
{
    protected $table = 'target_fields';

    public function targets(): HasMany
    {
        return $this->hasMany(Target::class, 'field_id', 'id');
    }
}
