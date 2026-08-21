<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

abstract class DealerConfigurationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAccessApp()
            && ($user->isDealerAdministrator() || $user->isSuperAdmin());
    }

    public function view(User $user, Model $model): bool
    {
        return $this->viewAny($user)
            && (int) $model->getAttribute('dealer_id') === (int) $user->dealer_id
            && $model->getAttribute('status') !== 'deleted';
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Model $model): bool
    {
        return $this->view($user, $model) && $model->getAttribute('status') === 'active';
    }

    public function archive(User $user, Model $model): bool
    {
        return $this->update($user, $model);
    }

    public function restore(User $user, Model $model): bool
    {
        return $this->view($user, $model)
            && in_array($model->getAttribute('status'), ['archived', 'inactive'], true);
    }
}
