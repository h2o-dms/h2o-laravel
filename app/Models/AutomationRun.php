<?php

namespace App\Models;

use App\Models\Concerns\BelongsToDealer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AutomationRun extends Model
{
    use BelongsToDealer;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'finished_at' => 'datetime',
            'matched' => 'boolean',
            'result' => 'array',
            'started_at' => 'datetime',
        ];
    }

    public function automation(): BelongsTo
    {
        return $this->belongsTo(Automation::class);
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class);
    }

    public function scheduledActions(): HasMany
    {
        return $this->hasMany(AutomationScheduledAction::class);
    }
}
