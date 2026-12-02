<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Dealer extends LegacyModel
{
    protected $table = 'dealers';

    protected function casts(): array
    {
        return [
            'address' => 'array',
            'closed_pipeline_enabled' => 'boolean',
            'created_date' => 'datetime',
            'dashboard_settings' => 'array',
            'health_check_enabled' => 'boolean',
            'invoice' => 'array',
            'multi_address' => 'array',
            'monthly_value' => 'decimal:2',
            'onboarding_pending' => 'boolean',
            'parts_depreciation' => 'array',
            'sales_sheet' => 'integer',
            'simi' => 'boolean',
            'quote' => 'array',
            'active_period_start' => 'date',
            'active_period_end' => 'date',
            'vehicle_catalogue_types' => 'array',
        ];
    }

    public function activePeriodContains(string $date): bool
    {
        $start = $this->active_period_start?->toDateString();
        $end = $this->active_period_end?->toDateString();

        return ($start === null || $date >= $start) && ($end === null || $date <= $end);
    }

    public function absences(): HasMany
    {
        return $this->hasMany(Absence::class, 'dealer_id', 'id');
    }

    public function apiLogs(): HasMany
    {
        return $this->hasMany(ApiLog::class, 'dealer_id', 'id');
    }

    public function appliedCosts(): HasMany
    {
        return $this->hasMany(AppliedCost::class, 'dealer_id', 'id');
    }

    public function automations(): HasMany
    {
        return $this->hasMany(Automation::class, 'dealer_id', 'id');
    }

    public function breakPeriods(): HasMany
    {
        return $this->hasMany(BreakPeriod::class, 'dealer_id', 'id');
    }

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class, 'dealer_id', 'id');
    }

    public function contactDeposits(): HasMany
    {
        return $this->hasMany(ContactDeposit::class, 'dealer_id', 'id');
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class, 'dealer_id', 'id');
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'dealer_id', 'id');
    }

    public function costs(): HasMany
    {
        return $this->hasMany(Cost::class, 'dealer_id', 'id');
    }

    public function customCategories(): HasMany
    {
        return $this->hasMany(CustomCategory::class, 'dealer_id', 'id');
    }

    public function customFields(): HasMany
    {
        return $this->hasMany(CustomField::class, 'dealer_id', 'id');
    }

    public function emailTemplates(): HasMany
    {
        return $this->hasMany(EmailTemplate::class, 'dealer_id', 'id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'dealer_id', 'id');
    }

    public function errorLogs(): HasMany
    {
        return $this->hasMany(ErrorLog::class, 'dealer_id', 'id');
    }

    public function paymentPartners(): HasMany
    {
        return $this->hasMany(PaymentPartner::class, 'dealer_id', 'id');
    }

    public function integrations(): HasMany
    {
        return $this->hasMany(Integration::class, 'dealer_id', 'id');
    }

    public function adminAuditLogs(): HasMany
    {
        return $this->hasMany(AdminAuditLog::class, 'dealer_id', 'id');
    }

    public function jobCardDocuments(): HasMany
    {
        return $this->hasMany(JobCardDocument::class, 'dealer_id', 'id');
    }

    public function jobCardLogs(): HasMany
    {
        return $this->hasMany(JobCardLog::class, 'dealer_id', 'id');
    }

    public function jobCardNotifications(): HasMany
    {
        return $this->hasMany(JobCardNotification::class, 'dealer_id', 'id');
    }

    public function jobCardPipelines(): HasMany
    {
        return $this->hasMany(JobCardPipeline::class, 'dealer_id', 'id');
    }

    public function jobCardTemplates(): HasMany
    {
        return $this->hasMany(JobCardTemplate::class, 'dealer_id', 'id');
    }

    public function jobCards(): HasMany
    {
        return $this->hasMany(JobCard::class, 'dealer_id', 'id');
    }

    public function keyboards(): HasMany
    {
        return $this->hasMany(Keyboard::class, 'dealer_id', 'id');
    }

    public function leadVehicles(): HasMany
    {
        return $this->hasMany(LeadVehicle::class, 'dealer_id', 'id');
    }

    public function leadDocuments(): HasMany
    {
        return $this->hasMany(LeadDocument::class, 'dealer_id', 'id');
    }

    public function leadEmails(): HasMany
    {
        return $this->hasMany(LeadEmail::class, 'dealer_id', 'id');
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class, 'dealer_id', 'id');
    }

    public function links(): HasMany
    {
        return $this->hasMany(Link::class, 'dealer_id', 'id');
    }

    public function financialDocuments(): HasMany
    {
        return $this->hasMany(FinancialDocument::class, 'dealer_id', 'id');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(Note::class, 'dealer_id', 'id');
    }

    public function openingTimes(): HasMany
    {
        return $this->hasMany(OpeningTime::class, 'dealer_id', 'id');
    }

    public function overheadTransactionDocuments(): HasMany
    {
        return $this->hasMany(OverheadTransactionDocument::class, 'dealer_id', 'id');
    }

    public function overheadTransactions(): HasMany
    {
        return $this->hasMany(OverheadTransaction::class, 'dealer_id', 'id');
    }

    public function pageChecks(): HasMany
    {
        return $this->hasMany(PageCheck::class, 'dealer_id', 'id');
    }

    public function partPurchases(): HasMany
    {
        return $this->hasMany(PartPurchase::class, 'dealer_id', 'id');
    }

    public function partInventoryMovements(): HasMany
    {
        return $this->hasMany(PartInventoryMovement::class, 'dealer_id', 'id');
    }

    public function partSales(): HasMany
    {
        return $this->hasMany(PartSale::class, 'dealer_id', 'id');
    }

    public function parts(): HasMany
    {
        return $this->hasMany(Part::class, 'dealer_id', 'id');
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class, 'dealer_id', 'id');
    }

    public function quoteTemplates(): HasMany
    {
        return $this->hasMany(QuoteTemplate::class, 'dealer_id', 'id');
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(Reminder::class, 'dealer_id', 'id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(Report::class, 'dealer_id', 'id');
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class, 'dealer_id', 'id');
    }

    public function saleCharges(): HasMany
    {
        return $this->hasMany(SaleCharge::class, 'dealer_id', 'id');
    }

    public function saleFinancials(): HasMany
    {
        return $this->hasMany(SaleFinancial::class, 'dealer_id', 'id');
    }

    public function savedViews(): HasMany
    {
        return $this->hasMany(SavedView::class, 'dealer_id', 'id');
    }

    public function scheduleEntries(): HasMany
    {
        return $this->hasMany(ScheduleEntry::class, 'dealer_id', 'id');
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class, 'subscription_id', 'id');
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'dealer_id', 'id');
    }

    public function targetHours(): HasMany
    {
        return $this->hasMany(TargetHour::class, 'dealer_id', 'id');
    }

    public function targets(): HasMany
    {
        return $this->hasMany(Target::class, 'dealer_id', 'id');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'dealer_id', 'id');
    }

    public function vatTypes(): HasMany
    {
        return $this->hasMany(VatType::class, 'dealer_id', 'id');
    }

    public function vehicleDocuments(): HasMany
    {
        return $this->hasMany(VehicleDocument::class, 'dealer_id', 'id');
    }

    public function vehicleLogs(): HasMany
    {
        return $this->hasMany(VehicleLog::class, 'dealer_id', 'id');
    }

    public function vehicleSupplierCreditNotes(): HasMany
    {
        return $this->hasMany(VehicleSupplierCreditNote::class, 'dealer_id', 'id');
    }

    public function vehicleTypes(): HasMany
    {
        return $this->hasMany(VehicleType::class, 'dealer_id', 'id');
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class, 'dealer_id', 'id');
    }
}
