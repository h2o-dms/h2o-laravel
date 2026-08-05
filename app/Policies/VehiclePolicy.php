<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Vehicle;
use App\Vehicles\VehicleStatus;

class VehiclePolicy
{
    private const VIEW_ACCESS_LEVELS = [
        'accounts',
        'parts advisor',
        'sales executive',
        'sales manager',
        'salesperson',
        'service advisor',
        'service manager',
        'technician',
    ];

    private const WRITE_ACCESS_LEVELS = [
        'accounts',
        'sales executive',
        'sales manager',
        'salesperson',
    ];

    public function viewAny(User $user): bool
    {
        return $user->hasOperationalPermission(self::VIEW_ACCESS_LEVELS);
    }

    public function view(User $user, Vehicle $vehicle): bool
    {
        return $this->viewAny($user)
            && $vehicle->belongsToDealer((int) $user->dealer_id)
            && $vehicle->status !== 'deleted';
    }

    public function create(User $user): bool
    {
        return $user->hasOperationalPermission(self::WRITE_ACCESS_LEVELS);
    }

    public function update(User $user, Vehicle $vehicle): bool
    {
        return $this->create($user)
            && $this->view($user, $vehicle)
            && in_array($vehicle->status, VehicleStatus::activeValues(), true);
    }
}
