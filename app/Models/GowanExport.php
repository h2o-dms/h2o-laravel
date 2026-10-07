<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class GowanExport extends Model
{
    public const DATASETS = ['customers', 'parts', 'labour', 'time'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['settings_snapshot' => 'array', 'from_date' => 'date', 'to_date' => 'date', 'delivered_at' => 'datetime'];
    }
}
