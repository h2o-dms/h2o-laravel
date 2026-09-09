<?php

namespace App\Models;

use App\Models\Concerns\BelongsToDealer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Automation extends LegacyModel
{
    use BelongsToDealer;

    protected $table = 'automations';

    public $timestamps = true;

    protected function casts(): array
    {
        return [
            'actions' => 'array',
            'created_at' => 'datetime',
            'last_run_at' => 'datetime',
            'rules' => 'array',
            'updated_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id', 'id');
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(AutomationRun::class);
    }

    public function latestRun(): HasOne
    {
        return $this->hasOne(AutomationRun::class)->latestOfMany();
    }
}
