<?php

namespace App\Models;

use App\Models\Concerns\BelongsToDealer;

final class OutboundEmail extends LegacyModel
{
    use BelongsToDealer;

    protected $table = 'emails';

    protected function casts(): array
    {
        return ['c_c' => 'array', 'sent_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
