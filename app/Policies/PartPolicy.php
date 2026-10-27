<?php

namespace App\Policies;

use App\Models\Part;
use App\Models\User;

final class PartPolicy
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

    public function view(User $user, Part $part): bool
    {
        return $this->viewAny($user)
            && $part->belongsToDealer((int) $user->dealer_id)
            && $part->status !== 'deleted';
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Part $part): bool
    {
        return $this->view($user, $part) && $part->status === 'active';
    }

    public function archive(User $user, Part $part): bool
    {
        return $this->update($user, $part);
    }

    public function restore(User $user, Part $part): bool
    {
        return $this->view($user, $part) && $part->status === 'archived';
    }

    public function adjustInventory(User $user, Part $part): bool
    {
        return $this->view($user, $part)
            && $part->status === 'active'
            && ($user->isDealerAdministrator() || $user->isSuperAdmin());
    }
}
