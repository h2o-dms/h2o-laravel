<?php

namespace App\Policies;

use App\Models\PartSale;
use App\Models\User;
use App\Parts\Sales\PartSaleDocumentType;

final class PartSalePolicy
{
    private const ACCESS_LEVELS = [
        'accounts',
        'parts advisor',
        'service advisor',
        'service manager',
    ];

    public function viewAny(User $user): bool
    {
        return $user->hasOperationalPermission(self::ACCESS_LEVELS);
    }

    public function view(User $user, PartSale $sale): bool
    {
        return $this->viewAny($user)
            && $sale->belongsToDealer((int) $user->dealer_id);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function createCreditNote(User $user, PartSale $sale): bool
    {
        return $this->view($user, $sale)
            && $sale->document_type === PartSaleDocumentType::Invoice
            && $sale->status === 'posted';
    }
}
