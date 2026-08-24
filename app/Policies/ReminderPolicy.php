<?php

namespace App\Policies;

use App\Models\Reminder;
use App\Models\User;

class ReminderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAccessApp();
    }

    public function create(User $user): bool
    {
        return $user->canAccessApp();
    }

    public function view(User $user, Reminder $reminder): bool
    {
        return $this->sameDealer($user, $reminder)
            && ($reminder->created_by_user_id === $user->getKey()
                || $reminder->assignedUsers()->whereKey($user->getKey())->exists());
    }

    public function update(User $user, Reminder $reminder): bool
    {
        return $this->sameDealer($user, $reminder)
            && $reminder->created_by_user_id === $user->getKey();
    }

    public function complete(User $user, Reminder $reminder): bool
    {
        return $this->view($user, $reminder) && $reminder->status === 'active';
    }

    public function archive(User $user, Reminder $reminder): bool
    {
        return $this->update($user, $reminder);
    }

    private function sameDealer(User $user, Reminder $reminder): bool
    {
        return $user->canAccessApp() && (int) $user->dealer_id === (int) $reminder->dealer_id;
    }
}
