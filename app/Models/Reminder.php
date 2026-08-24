<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
            'completed_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function assignedUsers(): BelongsToMany
    {
        return $this->belongsToMany(
            User::class,
            'reminder_user',
            'reminder_id',
            'user_id',
        )
            ->using(ReminderUser::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(ReminderUser::class, 'reminder_id', 'id');
    }

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id', 'id');
    }

    public function completedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by_user_id', 'id');
    }

    public function emailDeliveries(): HasMany
    {
        return $this->hasMany(ReminderEmailDelivery::class);
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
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
