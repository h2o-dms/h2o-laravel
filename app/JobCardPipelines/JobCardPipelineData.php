<?php

namespace App\JobCardPipelines;

use App\Models\JobCardPipeline;

final class JobCardPipelineData
{
    /** @return array<string, mixed> */
    public static function forIndex(JobCardPipeline $pipeline): array
    {
        return [
            'id' => (int) $pipeline->getKey(),
            'pipeline' => $pipeline->name,
            'name' => $pipeline->name,
            'job_status' => 'Active job cards',
            'is_default' => (bool) $pipeline->is_default,
            'status' => $pipeline->status === 'active' ? 'active' : 'inactive',
            'job_cards' => (int) ($pipeline->job_cards_count ?? 0),
            'created_by' => (int) $pipeline->user?->dealer_id === (int) $pipeline->dealer_id
                ? $pipeline->user?->name
                : null,
            'custom_fields' => [],
            'url' => route('app.job-card-pipelines.edit', $pipeline),
        ];
    }

    /** @return array<string, mixed> */
    public static function forForm(JobCardPipeline $pipeline): array
    {
        return self::forIndex($pipeline);
    }
}
