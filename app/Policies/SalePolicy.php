<?php

namespace App\Policies;

use App\Models\Sale;
use App\Models\User;
use App\Sales\VehicleSaleStatus;

final class SalePolicy
{
    private const WRITE_ACCESS_LEVELS = [
        'accounts',
        'sales executive',
        'sales manager',
        'salesperson',
    ];

    public function viewAny(User $user): bool
    {
        return $user->canAccessApp();
    }

    public function view(User $user, Sale $sale): bool
    {
        return $this->viewAny($user)
            && (int) $sale->dealer_id === (int) $user->dealer_id
            && ! in_array($sale->status, ['deleted'], true);
    }

    public function create(User $user): bool
    {
        return $user->hasOperationalPermission(self::WRITE_ACCESS_LEVELS);
    }

    public function update(User $user, Sale $sale): bool
    {
        return $this->create($user)
            && $this->view($user, $sale)
            && in_array($sale->status, [
                VehicleSaleStatus::AwaitingInvoice->value,
                VehicleSaleStatus::AwaitingApproval->value,
            ], true)
            && $sale->financial?->invoice_locked_at === null;
    }

    public function advance(User $user, Sale $sale): bool
    {
        return $this->update($user, $sale)
            && $user->hasOperationalPermission('sales manager')
            && VehicleSaleStatus::tryFrom($sale->status)?->next() !== null;
    }

    public function createCreditNote(User $user, Sale $sale): bool
    {
        return $user->hasOperationalPermission(['accounts', 'sales manager'])
            && $this->view($user, $sale)
            && $sale->status === 'sold'
            && (int) $sale->financial_document_id > 0;
    }

    public function cancel(User $user, Sale $sale): bool
    {
        $canCancelStatus = in_array($sale->status, [
            VehicleSaleStatus::AwaitingInvoice->value,
            VehicleSaleStatus::AwaitingApproval->value,
        ], true) || ($sale->status === VehicleSaleStatus::Sold->value
            && (int) $sale->financial_document_id > 0);

        return $user->hasOperationalPermission('sales manager')
            && $this->view($user, $sale)
            && $canCancelStatus;
    }
}
