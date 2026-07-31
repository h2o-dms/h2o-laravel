<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Reminder extends LegacyModel
{
    protected $table = 'reminders';

    protected function casts(): array
    {
        return [
            'due_at' => 'datetime',
            'email_notifications' => 'boolean',
            'email_sent_at' => 'datetime',
        ];
    }

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id', 'id');
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function forUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'for_user_id', 'id');
    }

    public function linkedObject(): MorphTo
    {
        return $this->morphTo(
            'linkedObject',
            'linked_object_type',
            'linked_object_id',
        );
    }
}
