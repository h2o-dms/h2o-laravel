<?php

namespace App\Policies;

use App\Models\User;

class IntegrationPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canManage($user);
    }

    public function updateAny(User $user): bool
    {
        return $this->canManage($user);
    }

    private function canManage(User $user): bool
    {
        return $user->canAccessApp()
            && ($user->isDealerAdministrator() || $user->isSuperAdmin());
    }
}
