<?php

namespace App\Policies;

use App\Models\User;

final class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAccessApp()
            && ($user->isDealerAdministrator() || $user->isSuperAdmin());
    }

    public function view(User $user, User $managedUser): bool
    {
        return $this->viewAny($user)
            && $managedUser->belongsToDealer((int) $user->dealer_id)
            && $managedUser->status !== 'deleted'
            && (! $managedUser->isSuperAdmin() || $user->isSuperAdmin());
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, User $managedUser): bool
    {
        return $this->view($user, $managedUser)
            && $managedUser->status === 'active';
    }

    public function archive(User $user, User $managedUser): bool
    {
        return $this->update($user, $managedUser)
            && ! $user->is($managedUser);
    }

    public function restore(User $user, User $managedUser): bool
    {
        return $this->view($user, $managedUser)
            && in_array($managedUser->status, ['archived', 'inactive'], true);
    }

    public function resetPassword(User $user, User $managedUser): bool
    {
        return $this->update($user, $managedUser)
            && ! $user->is($managedUser);
    }

    public function reorderTechnicians(User $user): bool
    {
        return $this->viewAny($user);
    }
}
