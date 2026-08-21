<?php

namespace App\Policies;

use App\Models\JobCardPipeline;
use App\Models\User;

final class JobCardPipelinePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAccessApp()
            && ($user->isDealerAdministrator() || $user->isSuperAdmin());
    }

    public function view(User $user, JobCardPipeline $pipeline): bool
    {
        return $this->viewAny($user)
            && $pipeline->belongsToDealer((int) $user->dealer_id)
            && $pipeline->status !== 'deleted';
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, JobCardPipeline $pipeline): bool
    {
        return $this->view($user, $pipeline) && $pipeline->status === 'active';
    }

    public function archive(User $user, JobCardPipeline $pipeline): bool
    {
        return $this->update($user, $pipeline);
    }

    public function restore(User $user, JobCardPipeline $pipeline): bool
    {
        return $this->view($user, $pipeline)
            && in_array($pipeline->status, ['archived', 'inactive'], true);
    }
}
