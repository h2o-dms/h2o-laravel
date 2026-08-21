<?php

namespace App\Policies;

use App\Models\Dealer;
use App\Models\User;

final class DealerPolicy
{
    public function view(User $user, Dealer $dealer): bool
    {
        return $user->canAccessApp()
            && (int) $user->dealer_id === (int) $dealer->getKey()
            && $user->hasOperationalPermission('accounts');
    }

    public function update(User $user, Dealer $dealer): bool
    {
        return $this->view($user, $dealer);
    }
}
