<?php

namespace App\Models;

use App\Models\Concerns\BelongsToDealer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VatType extends LegacyModel
{
    use BelongsToDealer;

    protected $table = 'vat_types';

    public $timestamps = true;

    protected function casts(): array
    {
        return [
            'archived_at' => 'datetime',
            'applies_to_vehicles' => 'boolean',
            'cost_categories' => 'array',
            'include_in_tax_report' => 'boolean',
            'parts' => 'boolean',
            'rate' => 'decimal:2',
        ];
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function archivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archived_by_user_id', 'id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id', 'id');
    }

    public function purchaseCosts(): HasMany
    {
        return $this->hasMany(Cost::class, 'purchase_vat_type_id', 'id');
    }

    public function salesCosts(): HasMany
    {
        return $this->hasMany(Cost::class, 'sales_vat_type_id', 'id');
    }

    public function overheadCosts(): HasMany
    {
        return $this->hasMany(Cost::class, 'overhead_vat_type_id', 'id');
    }

    public function appliedCosts(): HasMany
    {
        return $this->hasMany(AppliedCost::class, 'vat_type_id', 'id');
    }

    public function replacementOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replacement_of_id', 'id');
    }

    public function replacements(): HasMany
    {
        return $this->hasMany(self::class, 'replacement_of_id', 'id');
    }

    public function saleExtras(): HasMany
    {
        return $this->hasMany(SaleExtra::class, 'vat_type_id', 'id');
    }

    public function saleCharges(): HasMany
    {
        return $this->hasMany(SaleCharge::class, 'vat_type_id', 'id');
    }

    public function saleFinancials(): HasMany
    {
        return $this->hasMany(SaleFinancial::class, 'vat_type_id', 'id');
    }

    public function overheadTransactionLines(): HasMany
    {
        return $this->hasMany(OverheadTransactionLine::class, 'vat_type_id', 'id');
    }

    public function jobCardLines(): HasMany
    {
        return $this->hasMany(JobCardLine::class, 'vat_type_id', 'id');
    }

    public function partPurchaseLines(): HasMany
    {
        return $this->hasMany(PartPurchaseLine::class, 'vat_type_id', 'id');
    }

    public function partRetailExtras(): HasMany
    {
        return $this->hasMany(PartExtra::class, 'retail_vat_type_id', 'id');
    }

    public function partSaleLines(): HasMany
    {
        return $this->hasMany(PartSaleLine::class, 'vat_type_id', 'id');
    }

    public function partServiceExtras(): HasMany
    {
        return $this->hasMany(PartExtra::class, 'service_vat_type_id', 'id');
    }

    public function quoteLines(): HasMany
    {
        return $this->hasMany(QuoteLine::class, 'vat_type_id', 'id');
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class, 'vat_type_id', 'id');
    }

    public function vehicleSupplierCreditNotes(): HasMany
    {
        return $this->hasMany(VehicleSupplierCreditNote::class, 'vat_type_id', 'id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id', 'id');
    }

    public function isInUse(): bool
    {
        return $this->vehicles()->exists()
            || $this->purchaseCosts()->exists()
            || $this->salesCosts()->exists()
            || $this->overheadCosts()->exists()
            || $this->appliedCosts()->exists()
            || $this->partRetailExtras()->exists()
            || $this->partServiceExtras()->exists()
            || $this->partPurchaseLines()->exists()
            || $this->partSaleLines()->exists()
            || $this->jobCardLines()->exists()
            || $this->quoteLines()->exists()
            || $this->saleExtras()->exists()
            || $this->saleCharges()->exists()
            || $this->saleFinancials()->exists()
            || $this->overheadTransactionLines()->exists();
    }

    public function hasActiveReplacement(): bool
    {
        return $this->replacements()->where('status', 'active')->exists();
    }

    public function usageCount(): int
    {
        return $this->vehicles()->count()
            + $this->purchaseCosts()->count()
            + $this->salesCosts()->count()
            + $this->overheadCosts()->count()
            + $this->appliedCosts()->count()
            + $this->partRetailExtras()->count()
            + $this->partServiceExtras()->count()
            + $this->partPurchaseLines()->count()
            + $this->partSaleLines()->count()
            + $this->jobCardLines()->count()
            + $this->quoteLines()->count()
            + $this->saleExtras()->count()
            + $this->saleCharges()->count()
            + $this->saleFinancials()->count()
            + $this->overheadTransactionLines()->count();
    }

    public function loadedUsageCount(): int
    {
        return (int) ($this->vehicles_count ?? 0)
            + (int) ($this->purchase_costs_count ?? 0)
            + (int) ($this->sales_costs_count ?? 0)
            + (int) ($this->overhead_costs_count ?? 0)
            + (int) ($this->applied_costs_count ?? 0)
            + (int) ($this->part_retail_extras_count ?? 0)
            + (int) ($this->part_service_extras_count ?? 0)
            + (int) ($this->part_purchase_lines_count ?? 0)
            + (int) ($this->part_sale_lines_count ?? 0)
            + (int) ($this->job_card_lines_count ?? 0)
            + (int) ($this->quote_lines_count ?? 0)
            + (int) ($this->sale_extras_count ?? 0)
            + (int) ($this->sale_charges_count ?? 0)
            + (int) ($this->sale_financials_count ?? 0)
            + (int) ($this->overhead_transaction_lines_count ?? 0);
    }
}
