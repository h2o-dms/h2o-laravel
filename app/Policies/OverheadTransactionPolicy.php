<?php

namespace App\Policies;

use App\FinancialDocuments\FinancialDocumentType;
use App\Models\OverheadTransaction;
use App\Models\User;

final class OverheadTransactionPolicy
{
    private const ACCESS_LEVELS = ['accounts'];

    public function viewAny(User $user): bool
    {
        return $user->hasOperationalPermission(self::ACCESS_LEVELS);
    }

    public function view(User $user, OverheadTransaction $transaction): bool
    {
        return $this->viewAny($user)
            && $transaction->belongsToDealer((int) $user->dealer_id);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function createCreditNote(User $user, OverheadTransaction $transaction): bool
    {
        return $this->view($user, $transaction)
            && $transaction->document_type === FinancialDocumentType::Invoice
            && $transaction->status === 'posted';
    }

    public function manageDocuments(User $user, OverheadTransaction $transaction): bool
    {
        return $this->view($user, $transaction);
    }
}
