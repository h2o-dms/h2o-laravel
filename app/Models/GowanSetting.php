<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class GowanSetting extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'scheduled' => 'boolean', 'sftp_enabled' => 'boolean', 'part_franchises' => 'array'];
    }

    public function snapshot(): array
    {
        return $this->only(['dealer_code', 'dealer_name', 'part_franchises']);
    }
}
