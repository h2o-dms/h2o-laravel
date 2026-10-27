<?php

namespace App\Policies;

use App\Models\FinancialDocument;
use App\Models\Quote;
use App\Models\User;
use App\Quotes\QuoteConversion;

final class QuotePolicy
{
    private const ACCESS_LEVELS = [
        'sales executive',
        'sales manager',
        'accounts',
        'parts advisor', 'parts manager',
        'service advisor',
        'service manager',
    ];

    public function viewAny(User $user): bool
    {
        return $user->hasOperationalPermission(self::ACCESS_LEVELS);
    }

    public function view(User $user, Quote $quote): bool
    {
        return ($this->viewAny($user) || $user->can('viewAny', FinancialDocument::class))
            && $quote->belongsToDealer((int) $user->dealer_id);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Quote $quote): bool
    {
        return $this->viewAny($user) && $this->view($user, $quote)
            && QuoteConversion::target($quote) === null;
    }
}
