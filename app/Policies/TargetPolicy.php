<?php

namespace App\Policies;

use App\Models\Target;
use App\Models\User;

class TargetPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canManage($user);
    }

    public function view(User $user, Target $target): bool
    {
        return $this->canManage($user)
            && (int) $target->dealer_id === (int) $user->dealer_id;
    }

    public function create(User $user): bool
    {
        return $this->canManage($user);
    }

    public function update(User $user, Target $target): bool
    {
        return $this->view($user, $target);
    }

    public function delete(User $user, Target $target): bool
    {
        return $this->view($user, $target);
    }

    private function canManage(User $user): bool
    {
        return $user->canAccessApp()
            && ($user->isDealerAdministrator() || $user->isSuperAdmin());
    }
}
