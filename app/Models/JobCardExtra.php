<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobCardExtra extends LegacyModel
{
    protected $table = 'job_cards_extras';

    protected function casts(): array
    {
        return [
            'collection' => 'datetime',
            'final_check_date' => 'datetime',
            'next_service' => 'datetime',
            'sent_to_technician' => 'boolean',
            'send_to_technician_date' => 'datetime',
            'xero_tracking' => 'array',
        ];
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_id', 'id');
    }

    public function jobCard(): BelongsTo
    {
        return $this->belongsTo(JobCard::class, 'id', 'id');
    }

    public function sendToApprovalBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'send_to_approval_by_id', 'id');
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id', 'id');
    }
}
