<?php

namespace App\Models;

use App\Models\Concerns\BelongsToDealer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Lead extends LegacyModel
{
    use BelongsToDealer;

    protected $table = 'leads';

    protected static function booted(): void
    {
        static::saving(function (Lead $lead): void {
            if ((! $lead->exists || $lead->isDirty('status')) && ! $lead->isDirty('pipeline_id')) {
                $board = $lead->status ?? 'active';
                $lead->pipeline_id = LeadPipeline::defaultFor((int) $lead->dealer_id, $board);
                $lead->pipeline_order = 0;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'address' => 'array',
            'closed_at' => 'datetime',
            'converted_at' => 'datetime',
            'created_date' => 'datetime',
            'custom' => 'array',
            'updated_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'customer_id', 'id');
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function leadVehicles(): HasMany
    {
        return $this->hasMany(LeadVehicle::class, 'lead_id', 'id');
    }

    public function leadDocuments(): HasMany
    {
        return $this->hasMany(LeadDocument::class, 'lead_id', 'id');
    }

    public function leadEmails(): HasMany
    {
        return $this->hasMany(LeadEmail::class, 'lead_id', 'id');
    }

    public function notes(): MorphMany
    {
        return $this->morphMany(Note::class, 'notable');
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class, 'lead_id', 'id');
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

    public function salesperson(): BelongsTo
    {
        return $this->belongsTo(User::class, 'salesperson_id', 'id');
    }
}
