<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
class JobCard extends LegacyModel
{
    protected $table = 'job_cards';

    public function carriedOutNotes(): HasMany
    {
        return $this->hasMany(JobCardNoteCarriedOut::class, 'job_id', 'id');
    }

    public function closedPipeline(): BelongsTo
    {
        return $this->belongsTo(PipelineCategory::class, 'closed_pipeline_id', 'id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id', 'id');
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function extra(): HasOne
    {
        return $this->hasOne(JobCardExtra::class, 'id', 'id');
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

    public function outstandingNotes(): HasMany
    {
        return $this->hasMany(JobCardNoteOutstanding::class, 'job_id', 'id');
    }

    public function pipeline(): BelongsTo
    {
        return $this->belongsTo(JobCardPipeline::class, 'pipeline_id', 'id');
    }

    public function scheduleEntries(): HasMany
    {
        return $this->hasMany(ScheduleEntry::class, 'job_id', 'id');
    }

    public function typeCategory(): BelongsTo
    {
        return $this->belongsTo(PipelineCategory::class, 'type_id', 'id');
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
        return $this->belongsTo(FinanceCompany::class, 'warranty_partner_id', 'id');
    }
}