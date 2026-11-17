<?php

namespace App\Models;

use App\Models\Concerns\BelongsToDealer;
use Illuminate\Database\Eloquent\Builder;

class LeadPipeline extends LegacyModel
{
    use BelongsToDealer;

    protected $table = 'job_card_pipelines';

    protected $attributes = ['entity' => 'lead'];

    protected static function booted(): void
    {
        static::addGlobalScope('lead', fn (Builder $query) => $query->where('job_card_pipelines.entity', 'lead'));
    }

    public function scopeForBoard(Builder $query, int $dealerId, string $board): Builder
    {
        return $query->forDealer($dealerId)->where('board', $board)->where('status', 'active')->orderBy('display_order')->orderBy('id');
    }

    public static function defaultFor(int $dealerId, string $board): ?int
    {
        return static::query()->forBoard($dealerId, $board)->where('is_default', true)->value('id');
    }
}
