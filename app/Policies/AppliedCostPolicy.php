<?php

namespace App\Policies;

use App\Models\AppliedCost;
use App\Models\User;
use App\Models\Vehicle;

final class AppliedCostPolicy
{
    private const WRITE_ACCESS_LEVELS = ['accounts'];

    public function view(User $user, AppliedCost $appliedCost): bool
    {
        return $appliedCost->belongsToDealer((int) $user->dealer_id)
            && $appliedCost->vehicle !== null
            && $user->can('view', $appliedCost->vehicle);
    }

    public function create(User $user, Vehicle $vehicle): bool
    {
        return $user->hasOperationalPermission(self::WRITE_ACCESS_LEVELS)
            && $vehicle->belongsToDealer((int) $user->dealer_id)
            && $vehicle->status !== 'deleted'
            && ! $vehicle->archive;
    }

    public function update(User $user, AppliedCost $appliedCost): bool
    {
        return $this->view($user, $appliedCost)
            && $appliedCost->status === 'active'
            && $appliedCost->vehicle !== null
            && $this->create($user, $appliedCost->vehicle);
    }

    public function reverse(User $user, AppliedCost $appliedCost): bool
    {
        return $this->update($user, $appliedCost);
    }
}
