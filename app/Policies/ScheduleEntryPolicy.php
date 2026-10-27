<?php

namespace App\Policies;

use App\Models\ScheduleEntry;
use App\Models\User;

final class ScheduleEntryPolicy
{
    private const VIEW_LEVELS = [
        'accounts',
        'parts advisor', 'parts manager',
        'sales manager',
        'service advisor',
        'service manager',
        'technician',
    ];

    private const MANAGE_LEVELS = [
        'parts advisor', 'parts manager',
        'service advisor',
        'service manager',
    ];

    public function viewAny(User $user): bool
    {
        return $user->hasOperationalPermission(self::VIEW_LEVELS);
    }

    public function create(User $user): bool
    {
        return $user->hasOperationalPermission(self::MANAGE_LEVELS);
    }

    public function update(User $user, ScheduleEntry $entry): bool
    {
        return $this->create($user)
            && (int) $entry->dealer_id === (int) $user->dealer_id
            && $entry->status !== 'deleted';
    }

    public function delete(User $user, ScheduleEntry $entry): bool
    {
        return $this->update($user, $entry);
    }
}
