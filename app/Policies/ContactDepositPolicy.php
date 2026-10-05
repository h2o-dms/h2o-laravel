<?php

namespace App\Policies;

use App\Models\Contact;
use App\Models\ContactDeposit;
use App\Models\User;

final class ContactDepositPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('viewAny', Contact::class);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function view(User $user, ContactDeposit $deposit): bool
    {
        return $this->viewAny($user) && $deposit->belongsToDealer((int) $user->dealer_id);
    }
}
