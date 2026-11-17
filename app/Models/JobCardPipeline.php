<?php

namespace App\Models;

use App\Models\Concerns\BelongsToDealer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobCardPipeline extends LegacyModel
{
    use BelongsToDealer;

    protected $table = 'job_card_pipelines';

    protected static function booted(): void
    {
        static::addGlobalScope('jobcard', fn (Builder $query) => $query->where('job_card_pipelines.entity', 'jobcard'));
    }

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
        ];
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function jobCards(): HasMany
    {
        return $this->hasMany(JobCard::class, 'job_card_pipeline_id', 'id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
