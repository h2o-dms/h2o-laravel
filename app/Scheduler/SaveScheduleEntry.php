<?php

namespace App\Scheduler;

use App\JobCards\JobCardActivityLogger;
use App\Models\Dealer;
use App\Models\JobCard;
use App\Models\ScheduleEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class SaveScheduleEntry
{
    public function __construct(private readonly JobCardActivityLogger $activity) {}

    /** @param array<string, mixed> $data */
    public function handle(array $data, User $actor, ?ScheduleEntry $entry = null): ScheduleEntry
    {
        return DB::transaction(function () use ($data, $actor, $entry): ScheduleEntry {
            $dealerId = (int) $actor->dealer_id;
            Dealer::query()->whereKey($dealerId)->lockForUpdate()->firstOrFail();
            if ($entry) {
                $entry = ScheduleEntry::query()->forDealer($dealerId)->lockForUpdate()->findOrFail($entry->id);
                Gate::forUser($actor)->authorize('update', $entry);
                if (! empty($data['expected_start']) && $entry->start->clone()->setTimezone(config('h2o.display_timezone'))->format('Y-m-d\TH:i') !== $data['expected_start']) {
                    throw ValidationException::withMessages(['start' => 'This appointment moved since you opened it. Reload the scheduler before saving.']);
                }
            }
            $existing = $entry?->exists === true;
            $entry?->loadMissing(['jobCard', 'user']);
            $previousJobCard = $entry?->jobCard;
            $before = $entry ? $this->snapshot($entry) : [];
            $jobCard = JobCard::query()->forDealer($dealerId)
                ->where('archived', false)
                ->whereIn('status', ['active', 'awaiting approval', 'closed'])
                ->find($data['job_card_id']);
            $technician = User::query()->forDealer($dealerId)
                ->where('status', 'active')
                ->whereKey($data['technician_id'])
                ->where(function (Builder $query): void {
                    $query->whereRaw("LOWER(TRIM(COALESCE(type, ''))) = ?", ['technician'])
                        ->orWhereRaw("LOWER(TRIM(COALESCE(permissions, ''))) = ?", ['technician']);
                })->first();

            if (! $jobCard) {
                throw ValidationException::withMessages(['job_card_id' => 'The selected job card is not available for this dealer.']);
            }

            if (! $technician) {
                throw ValidationException::withMessages(['technician_id' => 'The selected technician is not available for this dealer.']);
            }

            $firstBooking = ! $existing && ! $jobCard->scheduleEntries()->where('dealer_id', $dealerId)
                ->whereIn('status', ['active', 'complete'])->exists();
            $entry ??= new ScheduleEntry([
                'dealer_id' => $dealerId,
                'created_date' => now('UTC'),
            ]);
            $entry->fill([
                'job_id' => $jobCard->getKey(),
                'user_id' => $technician->getKey(),
                'start' => CarbonImmutable::createFromFormat(
                    'Y-m-d\TH:i',
                    (string) $data['start'],
                    config('h2o.display_timezone'),
                )->utc(),
                'length' => (int) $data['length'],
                'details' => filled($data['details'] ?? null) ? trim((string) $data['details']) : null,
                'status' => $data['status'],
                'completed_by_id' => $data['status'] === 'complete' ? $actor->getKey() : null,
            ])->save();

            $entry = $entry->fresh(['jobCard.extra', 'jobCard.jobCardFaults', 'user']);
            $entry->firstBooking = $firstBooking;
            $after = $this->snapshot($entry);

            if ($existing && $previousJobCard && $previousJobCard->isNot($jobCard)) {
                $this->activity->record(
                    $previousJobCard,
                    $actor,
                    'appointment_moved',
                    'scheduler',
                    'Appointment moved to another job card',
                    $this->activity->changes($before, []),
                    ['schedule_entry_id' => $entry->getKey(), 'new_job_card_id' => $jobCard->getKey()],
                );
            }

            $this->activity->record(
                $jobCard,
                $actor,
                $existing ? 'appointment_updated' : 'appointment_created',
                'scheduler',
                $existing ? 'Technician appointment updated' : 'Technician appointment created',
                $this->activity->changes($existing && $previousJobCard?->is($jobCard) ? $before : [], $after),
                ['schedule_entry_id' => $entry->getKey()],
            );

            return $entry;
        });
    }

    private function snapshot(ScheduleEntry $entry): array
    {
        return collect([
            'Technician' => $entry->user?->name,
            'Appointment start' => $entry->start?->clone()->setTimezone(config('h2o.display_timezone'))->format('Y-m-d H:i'),
            'Duration' => $entry->length ? "{$entry->length} minutes" : null,
            'Appointment details' => $entry->details,
            'Appointment status' => $entry->status ? ucfirst((string) $entry->status) : null,
        ])->reject(fn (mixed $value): bool => $value === null || $value === '')->all();
    }
}
