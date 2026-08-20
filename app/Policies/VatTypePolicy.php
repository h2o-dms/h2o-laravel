<?php

namespace App\Policies;

use App\Models\User;
use App\Models\VatType;

final class VatTypePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAccessApp()
            && ($user->isDealerAdministrator() || $user->isSuperAdmin());
    }

    public function view(User $user, VatType $vatType): bool
    {
        return $this->viewAny($user)
            && $vatType->belongsToDealer((int) $user->dealer_id)
            && $vatType->status !== 'deleted';
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, VatType $vatType): bool
    {
        return $this->view($user, $vatType)
            && $vatType->status === 'active'
            && ! $vatType->isInUse();
    }

    public function archive(User $user, VatType $vatType): bool
    {
        return $this->view($user, $vatType) && $vatType->status === 'active';
    }

    public function restore(User $user, VatType $vatType): bool
    {
        return $this->view($user, $vatType)
            && in_array($vatType->status, ['archived', 'inactive'], true)
            && ! $vatType->hasActiveReplacement();
    }

    public function replace(User $user, VatType $vatType): bool
    {
        return $this->view($user, $vatType)
            && ! $vatType->hasActiveReplacement();
    }
}
