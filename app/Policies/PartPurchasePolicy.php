<?php

namespace App\Policies;

use App\Models\PartPurchase;
use App\Models\User;

final class PartPurchasePolicy
{
    private const ACCESS_LEVELS = [
        'accounts',
        'parts advisor', 'parts manager',
        'service advisor',
        'service manager',
    ];

    public function viewAny(User $user): bool
    {
        return $user->hasOperationalPermission(self::ACCESS_LEVELS);
    }

    public function view(User $user, PartPurchase $purchase): bool
    {
        return ($this->viewAny($user) || $user->hasOperationalPermission('sales manager'))
            && $purchase->belongsToDealer((int) $user->dealer_id);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }
}
