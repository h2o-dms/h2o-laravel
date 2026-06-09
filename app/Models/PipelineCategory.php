<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PipelineCategory extends LegacyModel
{
    protected $table = 'pipelines_categories';

    public function closedJobCards(): HasMany
    {
        return $this->hasMany(JobCard::class, 'closed_pipeline_id', 'id');
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function dealers(): HasMany
    {
        return $this->hasMany(Dealer::class, 'closed_pipeline_id', 'id');
    }

    public function openingTimes(): HasMany
    {
        return $this->hasMany(OpeningTime::class, 'group_id', 'id');
    }

    public function targetHours(): HasMany
    {
        return $this->hasMany(TargetHour::class, 'group_id', 'id');
    }

    public function typedJobCards(): HasMany
    {
        return $this->hasMany(JobCard::class, 'type_id', 'id');
    }
}
