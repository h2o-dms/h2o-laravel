<?php

namespace App\Policies;

use App\Models\PaymentPartner;
use App\Models\User;

final class PaymentPartnerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAccessApp()
            && ($user->isDealerAdministrator() || $user->isSuperAdmin());
    }

    public function view(User $user, PaymentPartner $partner): bool
    {
        return $this->viewAny($user)
            && $partner->belongsToDealer((int) $user->dealer_id)
            && $partner->status !== 'deleted';
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, PaymentPartner $partner): bool
    {
        return $this->view($user, $partner) && $partner->status === 'active';
    }

    public function archive(User $user, PaymentPartner $partner): bool
    {
        return $this->view($user, $partner) && $partner->status === 'active';
    }

    public function restore(User $user, PaymentPartner $partner): bool
    {
        return $this->view($user, $partner)
            && in_array($partner->status, ['archived', 'inactive'], true);
    }
}
