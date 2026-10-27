<?php

namespace App\Policies;

use App\Models\JobCard;
use App\Models\User;

final class JobCardPolicy
{
    private const EDIT_LEVELS = [
        'parts advisor', 'parts manager',
        'service advisor',
        'service manager',
    ];

    public function viewAny(User $user): bool
    {
        return $user->hasOperationalPermission([
            'accounts',
            'parts advisor', 'parts manager',
            'service advisor',
            'service manager',
        ]);
    }

    public function view(User $user, JobCard $jobCard): bool
    {
        return ($this->viewAny($user) || $user->hasOperationalPermission('sales manager'))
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
            && ! $jobCard->archived
            && strtolower(trim((string) $jobCard->status)) === 'active';
    }

    public function submitForApproval(User $user, JobCard $jobCard): bool
    {
        return $this->create($user)
            && $this->view($user, $jobCard)
            && ! $jobCard->archived
            && strtolower(trim((string) $jobCard->status)) === 'active';
    }

    public function approve(User $user, JobCard $jobCard): bool
    {
        return $user->hasOperationalPermission('service manager')
            && $this->view($user, $jobCard)
            && ! $jobCard->archived
            && strtolower(trim((string) $jobCard->status)) === 'awaiting approval';
    }

    public function createCreditNote(User $user, JobCard $jobCard): bool
    {
        return $user->hasOperationalPermission('service manager')
            && $this->view($user, $jobCard)
            && strtolower(trim((string) $jobCard->status)) === 'closed'
            && (int) $jobCard->financial_document_id > 0;
    }

    public function archive(User $user, JobCard $jobCard): bool
    {
        return $this->view($user, $jobCard) && $user->hasOperationalPermission('service manager');
    }

    public function manageTime(User $user, JobCard $jobCard): bool
    {
        return $this->archive($user, $jobCard) && ! $jobCard->archived;
    }
}
