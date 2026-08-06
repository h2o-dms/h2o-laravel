<?php

namespace App\Policies;

use App\Models\SavedView;
use App\Models\User;

class SavedViewPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAccessApp();
    }

    public function view(User $user, SavedView $savedView): bool
    {
        if (! $user->canAccessApp() || (int) $savedView->dealer_id !== (int) $user->dealer_id) {
            return false;
        }

        return $savedView->is_system
            || $savedView->visibility === 'dealer'
            || (int) $savedView->owner_id === (int) $user->getKey()
            || ($savedView->visibility === 'selected'
                && $savedView->sharedUsers()->whereKey($user->getKey())->exists());
    }

    public function create(User $user): bool
    {
        return $user->canAccessApp();
    }

    public function update(User $user, SavedView $savedView): bool
    {
        return $this->canManage($user, $savedView);
    }

    public function delete(User $user, SavedView $savedView): bool
    {
        return $this->canManage($user, $savedView);
    }

    private function canManage(User $user, SavedView $savedView): bool
    {
        if (! $user->canAccessApp()
            || $savedView->is_system
            || (int) $savedView->dealer_id !== (int) $user->dealer_id) {
            return false;
        }

        return (int) $savedView->owner_id === (int) $user->getKey()
            || $user->isDealerAdministrator()
            || $user->isSuperAdmin();
    }
}
