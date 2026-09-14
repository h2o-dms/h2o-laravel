<?php

namespace App\JobCards;

use App\Models\JobCard;
use App\Models\JobCardActivity;
use App\Models\User;

final class JobCardActivityLogger
{
    /**
     * @param  array<int, array{field:string,before:mixed,after:mixed}>  $changes
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        JobCard $jobCard,
        ?User $actor,
        string $action,
        string $category,
        string $summary,
        array $changes = [],
        array $metadata = [],
    ): JobCardActivity {
        return $jobCard->activities()->create([
            'dealer_id' => $jobCard->dealer_id,
            'actor_user_id' => $actor?->getKey(),
            'actor_name_snapshot' => trim((string) $actor?->name) ?: 'System',
            'action' => $action,
            'category' => $category,
            'summary' => $summary,
            'changes' => $changes ?: null,
            'metadata' => $metadata ?: null,
            'created_at' => now('UTC'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array<int, array{field:string,before:mixed,after:mixed}>
     */
    public function changes(array $before, array $after): array
    {
        return collect(array_unique([...array_keys($before), ...array_keys($after)]))
            ->filter(fn (string $field): bool => $this->normalise($before[$field] ?? null) !== $this->normalise($after[$field] ?? null))
            ->map(fn (string $field): array => [
                'field' => $field,
                'before' => $before[$field] ?? null,
                'after' => $after[$field] ?? null,
            ])->values()->all();
    }

    private function normalise(mixed $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
    }
}
