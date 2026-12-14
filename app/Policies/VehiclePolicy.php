<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Vehicle;
use App\Vehicles\VehicleStatus;

class VehiclePolicy
{
    private const VIEW_ACCESS_LEVELS = [
        'accounts',
        'parts advisor', 'parts manager',
        'sales executive',
        'sales manager',
        'salesperson',
        'service advisor',
        'service manager',
        'technician',
    ];

    private const WRITE_ACCESS_LEVELS = [
        'accounts',
        'sales executive',
        'sales manager',
        'salesperson',
    ];

    private const ARCHIVE_ACCESS_LEVELS = [
        'sales manager',
    ];

    private const FINANCIAL_ACCESS_LEVELS = [
        'accounts',
        'sales manager',
    ];

    private const INVOICE_ACCESS_LEVELS = [
        'accounts',
        'sales executive',
        'sales manager',
        'salesperson',
    ];

    public function viewAny(User $user): bool
    {
        return $user->hasOperationalPermission(self::VIEW_ACCESS_LEVELS);
    }

    public function view(User $user, Vehicle $vehicle): bool
    {
        return $this->viewAny($user)
            && $vehicle->belongsToDealer((int) $user->dealer_id)
            && $vehicle->status !== 'deleted';
    }

    public function create(User $user): bool
    {
        return $user->hasOperationalPermission(self::WRITE_ACCESS_LEVELS);
    }

    public function viewUploader(User $user): bool
    {
        return $user->hasOperationalPermission(array_diff(self::VIEW_ACCESS_LEVELS, ['technician']));
    }

    public function manageUploader(User $user, Vehicle $vehicle): bool
    {
        return $this->viewUploader($user) && $this->view($user, $vehicle)
            && ! $vehicle->archive && in_array($vehicle->status, VehicleStatus::activeValues(), true);
    }

    public function viewInvoice(User $user, Vehicle $vehicle): bool
    {
        return $this->view($user, $vehicle)
            && $user->hasOperationalPermission(self::INVOICE_ACCESS_LEVELS);
    }

    public function viewPurchaseAccounting(User $user, Vehicle $vehicle): bool
    {
        return $this->view($user, $vehicle)
            && $user->hasOperationalPermission(self::FINANCIAL_ACCESS_LEVELS);
    }

    public function prepareSupplierInvoice(User $user, Vehicle $vehicle): bool
    {
        return $this->sendSupplierInvoiceToXero($user, $vehicle)
            || ($this->demo($user, $vehicle) && (int) $vehicle->extra?->demo_source_id > 0);
    }

    public function sendSupplierInvoiceToXero(User $user, Vehicle $vehicle): bool
    {
        return $this->viewPurchaseAccounting($user, $vehicle)
            && ! $vehicle->archive
            && ! in_array($vehicle->status, ['archived', 'credited', 'deleted'], true);
    }

    public function viewWebsiteMargin(User $user, Vehicle $vehicle): bool
    {
        return $this->view($user, $vehicle) && $user->hasOperationalPermission(['sales manager']);
    }

    public function update(User $user, Vehicle $vehicle): bool
    {
        return $this->create($user)
            && $this->view($user, $vehicle)
            && in_array($vehicle->status, VehicleStatus::activeValues(), true);
    }

    public function demo(User $user, Vehicle $vehicle): bool
    {
        return $this->create($user) && $this->view($user, $vehicle) && ! $vehicle->archive && $vehicle->status === 'stock'
            && strtolower((string) $vehicle->dealer?->subscription?->plan?->nickname) !== 'tap';
    }

    public function updatePriceCheck(User $user, Vehicle $vehicle): bool
    {
        return $this->view($user, $vehicle)
            && in_array($vehicle->status, VehicleStatus::activeValues(), true)
            && $user->hasOperationalPermission(['accounts', 'sales manager']);
    }

    public function archive(User $user, Vehicle $vehicle): bool
    {
        return $this->view($user, $vehicle)
            && $vehicle->status === VehicleStatus::Stock->value
            && ! $vehicle->archive
            && $user->hasOperationalPermission(self::ARCHIVE_ACCESS_LEVELS);
    }

    public function createSupplierCreditNote(User $user, Vehicle $vehicle): bool
    {
        return $this->view($user, $vehicle)
            && $user->hasOperationalPermission(self::FINANCIAL_ACCESS_LEVELS)
            && $vehicle->status === VehicleStatus::Stock->value
            && ! $vehicle->archive
            && $vehicle->isNewVehicle()
            && (int) $vehicle->supplier_id > 0
            && (int) $vehicle->vat_type_id > 0
            && $vehicle->extra?->trade_in !== 'yes'
            && ! $vehicle->extra?->demo_source_id
            && ! $vehicle->sales()->whereNotIn('status', ['cancelled', 'credited', 'deleted'])->exists()
            && ! $vehicle->supplierCreditNote()->exists();
    }
}
