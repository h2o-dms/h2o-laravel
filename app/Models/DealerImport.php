<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class DealerImport extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['preview' => 'array', 'result' => 'array', 'started_at' => 'datetime', 'completed_at' => 'datetime'];
    }
}
