<?php

namespace App\Policies;

use App\Models\FinancialDocument;
use App\Models\User;

final class FinancialDocumentPolicy
{
    private const ACCESS_LEVELS = [
        'accounts',
        'sales manager',
        'service manager',
        'service advisor',
        'parts advisor', 'parts manager',
    ];

    public function viewAny(User $user): bool
    {
        return $user->hasOperationalPermission(self::ACCESS_LEVELS);
    }

    public function view(User $user, FinancialDocument $document): bool
    {
        return $this->viewAny($user)
            && $document->belongsToDealer((int) $user->dealer_id);
    }
}
