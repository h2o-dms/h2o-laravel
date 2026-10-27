<?php

namespace App\Policies;

use App\Models\Report;
use App\Models\User;

final class ReportPolicy
{
    private const ACCESS_LEVELS = [
        'accounts',
        'sales executive',
        'sales manager',
        'service manager',
        'service advisor',
        'parts advisor', 'parts manager',
    ];

    public function viewAny(User $user): bool
    {
        return $user->hasOperationalPermission(self::ACCESS_LEVELS);
    }

    public function view(User $user, Report $report): bool
    {
        if (! $this->viewAny($user) || ! $report->belongsToDealer((int) $user->dealer_id)) {
            return false;
        }

        $sharedWith = collect($report->share ?? [])->map(fn (mixed $id): int => (int) $id);

        return $report->is_system
            || $sharedWith->isEmpty()
            || $sharedWith->contains((int) $user->getKey())
            || (int) $report->created_by_user_id === (int) $user->getKey()
            || $this->manage($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Report $report): bool
    {
        return $report->belongsToDealer((int) $user->dealer_id)
            && ((int) $report->created_by_user_id === (int) $user->getKey() || $this->manage($user));
    }

    public function delete(User $user, Report $report): bool
    {
        return ! $report->is_system && $this->update($user, $report);
    }

    public function viewProfitAndLoss(User $user): bool
    {
        return $user->hasOperationalPermission(['accounts']);
    }

    private function manage(User $user): bool
    {
        return $user->isDealerAdministrator() || $user->isSuperAdmin();
    }
}
