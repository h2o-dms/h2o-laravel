<?php

namespace App\Policies;

use App\Models\Cost;
use App\Models\User;

final class CostPolicy
{
    private const ACCESS_LEVELS = ['accounts'];

    public function viewAny(User $user): bool
    {
        return $user->hasOperationalPermission(self::ACCESS_LEVELS);
    }

    public function view(User $user, Cost $cost): bool
    {
        return $this->viewAny($user)
            && $cost->belongsToDealer((int) $user->dealer_id)
            && $cost->status !== 'deleted';
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Cost $cost): bool
    {
        return $this->view($user, $cost) && $cost->status === 'active';
    }

    public function archive(User $user, Cost $cost): bool
    {
        return $this->update($user, $cost);
    }

    public function restore(User $user, Cost $cost): bool
    {
        return $this->view($user, $cost) && $cost->status === 'archived';
    }
}
