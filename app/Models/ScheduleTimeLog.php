<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScheduleTimeLog extends LegacyModel
{
    protected $table = 'schedule_time_logs';

    public function event(): BelongsTo
    {
        return $this->belongsTo(ScheduleEntry::class, 'event_id', 'id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_id', 'id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
