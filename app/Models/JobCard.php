<?php

namespace App\Models;

use App\Models\Concerns\BelongsToDealer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class JobCard extends LegacyModel
{
    use BelongsToDealer;

    protected $table = 'job_cards';

    protected function casts(): array
    {
        return [
            'created_date' => 'datetime',
            'date' => 'datetime',
            'date_first_reg' => 'date',
            'archived' => 'boolean',
            'closed_at' => 'datetime',
            'closure_document_date' => 'date',
            'closure_gross_total' => 'decimal:2',
            'closure_net_total' => 'decimal:2',
            'closure_parts_cost_net' => 'decimal:2',
            'closure_vat_total' => 'decimal:2',
            'number' => 'integer',
            'priority' => 'integer',
            'total' => 'decimal:2',
            'submitted_for_approval_at' => 'datetime',
        ];
    }

    public function carriedOutNotes(): HasMany
    {
        return $this->hasMany(JobCardNoteCarriedOut::class, 'job_id', 'id');
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(JobCardCreditNote::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id', 'id');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_user_id', 'id');
    }

    public function closedWorkCategory(): BelongsTo
    {
        return $this->belongsTo(JobCardWorkCategory::class, 'closed_work_category_id', 'id');
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function extra(): HasOne
    {
        return $this->hasOne(JobCardExtra::class, 'id', 'id');
    }

    public function financialDocument(): BelongsTo
    {
        return $this->belongsTo(FinancialDocument::class, 'financial_document_id', 'id');
    }

    public function jobCardDocuments(): HasMany
    {
        return $this->hasMany(JobCardDocument::class, 'job_card_id', 'id');
    }

    public function jobCardFaults(): HasMany
    {
        return $this->hasMany(JobCardFault::class, 'job_card_id', 'id');
    }

    public function jobCardLines(): HasMany
    {
        return $this->hasMany(JobCardLine::class, 'job_card_id', 'id');
    }

    public function jobCardLogs(): HasMany
    {
        return $this->hasMany(JobCardLog::class, 'job_card_id', 'id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(JobCardActivity::class, 'job_card_id', 'id');
    }

    public function outstandingNotes(): HasMany
    {
        return $this->hasMany(JobCardNoteOutstanding::class, 'job_id', 'id');
    }

    public function pipeline(): BelongsTo
    {
        return $this->belongsTo(JobCardPipeline::class, 'job_card_pipeline_id', 'id');
    }

    public function reminders(): MorphMany
    {
        return $this->morphMany(
            Reminder::class,
            'linkedObject',
            'linked_object_type',
            'linked_object_id',
            'id',
        );
    }

    public function scheduleEntries(): HasMany
    {
        return $this->hasMany(ScheduleEntry::class, 'job_id', 'id');
    }

    public function technicianTimeLogs(): HasMany
    {
        return $this->hasMany(ScheduleTimeLog::class, 'job_card_id', 'id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id', 'id');
    }

    public function vehicleDetail(): HasOne
    {
        return $this->hasOne(JobCardVehicleDetail::class, 'job_card_id', 'id');
    }

    public function warrantyPartner(): BelongsTo
    {
        return $this->belongsTo(PaymentPartner::class, 'warranty_partner_id', 'id');
    }

    public function workCategory(): BelongsTo
    {
        return $this->belongsTo(JobCardWorkCategory::class, 'job_card_work_category_id', 'id');
    }
}
