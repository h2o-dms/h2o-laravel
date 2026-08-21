<?php

namespace App\Policies;

use App\Models\Quote;
use App\Models\User;

final class QuotePolicy
{
    private const ACCESS_LEVELS = [
        'sales executive',
        'sales manager',
    ];

    public function viewAny(User $user): bool
    {
        return $user->hasOperationalPermission(self::ACCESS_LEVELS);
    }

    public function view(User $user, Quote $quote): bool
    {
        return $this->viewAny($user)
            && $quote->belongsToDealer((int) $user->dealer_id);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Quote $quote): bool
    {
        return $this->view($user, $quote);
    }
}
