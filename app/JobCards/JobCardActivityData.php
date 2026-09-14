<?php

namespace App\JobCards;

use App\Models\JobCard;
use App\Models\JobCardActivity;
use App\Models\JobCardLog;
use Carbon\CarbonImmutable;

final class JobCardActivityData
{
    /** @return array{items:array<int,array<string,mixed>>,total:int} */
    public static function forShow(JobCard $jobCard): array
    {
        $activities = $jobCard->activities()->with('actor:id,name')->latest('created_at')->limit(100)->get()
            ->map(fn (JobCardActivity $activity): array => [
                'id' => 'activity-'.$activity->getKey(),
                'action' => $activity->action,
                'category' => $activity->category,
                'summary' => $activity->summary,
                'actor' => $activity->actor?->name ?: $activity->actor_name_snapshot,
                'occurred_at' => $activity->created_at?->toIso8601String(),
                'changes' => $activity->changes ?? [],
                'metadata' => $activity->metadata ?? [],
                'is_legacy' => false,
            ]);
        $legacy = $jobCard->jobCardLogs()->latest('date')->limit(100)->get()
            ->map(fn (JobCardLog $log): array => self::legacy($log));
        $items = $activities->concat($legacy);

        if (! $items->contains(fn (array $item): bool => str_contains(strtolower($item['action']), 'creat'))) {
            $items->push([
                'id' => 'created-'.$jobCard->getKey(),
                'action' => 'created',
                'category' => 'general',
                'summary' => 'Job card created',
                'actor' => trim((string) $jobCard->created_by) ?: 'Unknown user',
                'occurred_at' => $jobCard->created_date?->toIso8601String(),
                'changes' => [],
                'metadata' => [],
                'is_legacy' => true,
            ]);
        }

        $visibleItems = $items->sortByDesc('occurred_at')->take(100)->values();

        return [
            'items' => $visibleItems->all(),
            'total' => max(
                $visibleItems->count(),
                $jobCard->activities()->count() + $jobCard->jobCardLogs()->count(),
            ),
        ];
    }

    /** @return array<string, mixed> */
    private static function legacy(JobCardLog $log): array
    {
        $event = trim((string) $log->event) ?: 'Legacy activity';
        $updated = self::decode($log->updated_data);
        $newData = self::decode($log->new_data);
        $changes = collect($updated)
            ->filter(fn (mixed $value): bool => is_array($value) && (array_key_exists('original', $value) || array_key_exists('updated', $value)))
            ->map(fn (array $value, string $field): array => [
                'field' => self::fieldLabel($field),
                'before' => $value['original'] ?? null,
                'after' => $value['updated'] ?? null,
            ])->values();

        if ($changes->isEmpty() && ! in_array(strtolower($event), ['create', 'edit'], true)) {
            $changes = collect($newData)->map(fn (mixed $value, string $field): array => [
                'field' => self::fieldLabel($field),
                'before' => null,
                'after' => $value,
            ])->values();
        }

        return [
            'id' => 'legacy-'.$log->getKey(),
            'action' => strtolower(str_replace(' ', '_', $event)),
            'category' => self::legacyCategory($event),
            'summary' => self::legacySummary($event),
            'actor' => trim((string) $log->user) ?: 'Unknown user',
            'occurred_at' => $log->date
                ? CarbonImmutable::parse($log->date, 'UTC')->toIso8601String()
                : null,
            'changes' => $changes->all(),
            'metadata' => [],
            'is_legacy' => true,
        ];
    }

    /** @return array<string, mixed> */
    private static function decode(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        $decoded = is_string($value) && trim($value) !== '' ? json_decode($value, true) : [];

        return is_array($decoded) ? $decoded : [];
    }

    private static function legacyCategory(string $event): string
    {
        $event = strtolower($event);

        return match (true) {
            str_contains($event, 'email') => 'communication',
            str_contains($event, 'technician') => 'workshop',
            str_contains($event, 'approval'), str_contains($event, 'closed'), str_contains($event, 'active') => 'workflow',
            str_contains($event, 'credit'), str_contains($event, 'invoice') => 'financial',
            default => 'changes',
        };
    }

    private static function legacySummary(string $event): string
    {
        return match (strtolower(trim($event))) {
            'create' => 'Job card created in the legacy system',
            'edit' => 'Job card details updated in the legacy system',
            'submitted for approval' => 'Job card submitted for approval',
            'returned to active' => 'Job card returned to active',
            'approved & invoiced' => 'Job card approved, closed and invoiced',
            'approved & closed' => 'Job card approved and closed',
            'technician update' => 'Workshop details updated by technician',
            'technician completed work' => 'Technician completed their work',
            'credit note created' => 'Credit note created',
            default => $event,
        };
    }

    private static function fieldLabel(string $field): string
    {
        return match ($field) {
            'contact_id' => 'Customer',
            'vehicle_id' => 'Vehicle',
            'date_first_reg' => 'First registration date',
            'job_card_pipeline_id' => 'Pipeline',
            'job_card_work_category_id' => 'Work category',
            'warranty_partner_id' => 'Warranty provider',
            'technician_id' => 'Technician',
            'job_description' => 'Job description',
            'advisor_notes' => 'Advisor notes',
            'document_date' => 'Document date',
            'parts_cost_net' => 'Parts acquisition cost',
            default => ucfirst(str_replace('_', ' ', $field)),
        };
    }
}
