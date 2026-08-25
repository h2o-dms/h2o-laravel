<?php

namespace App\Policies;

use App\Models\JobCard;
use App\Models\User;

final class JobCardPolicy
{
    private const EDIT_LEVELS = [
        'parts advisor',
        'service advisor',
        'service manager',
    ];

    public function viewAny(User $user): bool
    {
        return $user->hasOperationalPermission([
            'accounts',
            'parts advisor',
            'service advisor',
            'service manager',
        ]);
    }

    public function view(User $user, JobCard $jobCard): bool
    {
        return $this->viewAny($user)
            && (int) $jobCard->dealer_id === (int) $user->dealer_id;
    }

    public function create(User $user): bool
    {
        return $user->hasOperationalPermission(self::EDIT_LEVELS);
    }

    public function update(User $user, JobCard $jobCard): bool
    {
        return $this->create($user)
            && $this->view($user, $jobCard)
            && in_array(strtolower(trim((string) $jobCard->status)), ['active', 'awaiting approval'], true);
    }
}
