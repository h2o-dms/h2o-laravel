<?php

namespace App\Scheduler;

use App\Models\JobCard;
use App\Models\ScheduleEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SaveScheduleEntry
{
    /** @param array<string, mixed> $data */
    public function handle(array $data, User $actor, ?ScheduleEntry $entry = null): ScheduleEntry
    {
        return DB::transaction(function () use ($data, $actor, $entry): ScheduleEntry {
            $dealerId = (int) $actor->dealer_id;
            $jobCard = JobCard::query()->forDealer($dealerId)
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

            return $entry->fresh(['jobCard.extra', 'jobCard.jobCardFaults', 'user']);
        });
    }
}
