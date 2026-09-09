<?php

namespace App\Policies;

use App\Models\Automation;
use App\Models\User;

final class AutomationPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->manage($user);
    }

    public function view(User $user, Automation $automation): bool
    {
        return $this->manage($user)
            && $automation->belongsToDealer((int) $user->dealer_id);
    }

    public function create(User $user): bool
    {
        return $this->manage($user);
    }

    public function update(User $user, Automation $automation): bool
    {
        return $this->view($user, $automation);
    }

    public function delete(User $user, Automation $automation): bool
    {
        return $this->view($user, $automation);
    }

    private function manage(User $user): bool
    {
        return $user->canAccessApp()
            && ($user->isDealerAdministrator() || $user->isSuperAdmin());
    }
}
