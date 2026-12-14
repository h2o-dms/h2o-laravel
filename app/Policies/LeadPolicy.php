<?php

namespace App\Policies;

use App\Leads\LeadStatus;
use App\Models\Lead;
use App\Models\User;

class LeadPolicy
{
    private const ACCESS_LEVELS = [
        'sales executive',
        'sales manager',
        'accounts',
        'service advisor',
        'service manager',
        'parts advisor',
        'parts manager',
    ];

    public function viewAny(User $user): bool
    {
        return $user->hasOperationalPermission(self::ACCESS_LEVELS);
    }

    public function view(User $user, Lead $lead): bool
    {
        return $this->viewAny($user)
            && $lead->belongsToDealer((int) $user->dealer_id)
            && in_array($lead->status, array_column(LeadStatus::options(), 'value'), true);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function managePipelines(User $user): bool
    {
        return $user->isDealerAdministrator() || $user->isSuperAdmin();
    }

    public function update(User $user, Lead $lead): bool
    {
        return $this->view($user, $lead)
            && $lead->status === LeadStatus::Active->value;
    }

    public function close(User $user, Lead $lead): bool
    {
        return $this->update($user, $lead);
    }

    public function convert(User $user, Lead $lead): bool
    {
        return $this->update($user, $lead);
    }
}
