<?php

namespace App\JobCards;

use App\Models\JobCard;
use App\Models\ScheduleTimeLog;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class TechnicianTimerManager
{
    /** @return array{total_seconds:int,running:bool,running_since:?string,status:string} */
    public function state(JobCard $jobCard, User $technician): array
    {
        $logs = $this->logs($jobCard, $technician);
        $running = $logs->first(fn (ScheduleTimeLog $log): bool => $log->end === null);

        return [
            'total_seconds' => $logs->sum(fn (ScheduleTimeLog $log): int => $this->duration($log)),
            'running' => $running !== null,
            'running_since' => $running?->start?->toIso8601String(),
            'status' => (string) ($logs->last()?->status ?: 'pending'),
        ];
    }

    /** @return array{total_seconds:int,running:bool,running_since:?string,status:string} */
    public function update(JobCard $jobCard, User $technician, string $action): array
    {
        DB::transaction(function () use ($jobCard, $technician, $action): void {
            User::query()->where('dealer_id', $technician->dealer_id)->whereKey($technician->id)->lockForUpdate()->firstOrFail();
            $jobCard = JobCard::query()->forDealer($technician->dealer_id)->lockForUpdate()->findOrFail($jobCard->id);
            abort_if($jobCard->archived, 422, 'Restore this job card before changing technician time.');
            $now = now('UTC');
            $openLogs = ScheduleTimeLog::query()
                ->where('user_id', $technician->getKey())
                ->whereHas('jobCard', fn ($query) => $query->where('dealer_id', $technician->dealer_id))
                ->whereNull('end')
                ->lockForUpdate()
                ->get();

            foreach ($openLogs as $openLog) {
                $openLog->update([
                    'end' => $now,
                    'updated_by_id' => $technician->getKey(),
                    'status' => $action === 'complete'
                        && (int) $openLog->job_card_id === (int) $jobCard->getKey()
                            ? 'completed'
                            : 'paused',
                ]);
            }

            if ($action === 'start') {
                ScheduleTimeLog::query()->create([
                    'job_card_id' => $jobCard->getKey(),
                    'user_id' => $technician->getKey(),
                    'start' => $now,
                    'end' => null,
                    'updated_by_id' => $technician->getKey(),
                    'status' => 'in_progress',
                ]);
            }

            if ($action === 'pause' && $openLogs
                ->where('job_card_id', $jobCard->getKey())->isEmpty()) {
                $this->recordState($jobCard, $technician, 'paused', $now);
            }

            if ($action === 'complete') {
                if ($openLogs->where('job_card_id', $jobCard->getKey())->isEmpty()) {
                    $this->recordState($jobCard, $technician, 'completed', $now);
                }

                $jobCard->scheduleEntries()
                    ->where('user_id', $technician->getKey())
                    ->where('status', 'active')
                    ->update([
                        'status' => 'completed',
                        'completed_by_id' => $technician->getKey(),
                    ]);
            }
        });

        return $this->state($jobCard, $technician);
    }

    /** @param Collection<int, int> $technicianIds */
    public function reopenCompletedAssignments(JobCard $jobCard, Collection $technicianIds): void
    {
        $now = now('UTC');

        foreach ($technicianIds as $technicianId) {
            $latest = ScheduleTimeLog::query()
                ->where('job_card_id', $jobCard->getKey())
                ->where('user_id', $technicianId)
                ->latest('id')
                ->first();

            if ($latest?->status === 'completed') {
                ScheduleTimeLog::query()->create([
                    'job_card_id' => $jobCard->getKey(),
                    'user_id' => $technicianId,
                    'start' => $now,
                    'end' => $now,
                    'updated_by_id' => $technicianId,
                    'status' => 'pending',
                ]);
            }
        }
    }

    /** @return Collection<int, ScheduleTimeLog> */
    private function logs(JobCard $jobCard, User $technician): Collection
    {
        return ScheduleTimeLog::query()
            ->where('job_card_id', $jobCard->getKey())
            ->where('user_id', $technician->getKey())
            ->orderBy('id')
            ->get();
    }

    private function duration(ScheduleTimeLog $log): int
    {
        if (! $log->end || ! $log->start) {
            return 0;
        }

        return max(0, $log->start->diffInSeconds($log->end));
    }

    private function recordState(JobCard $jobCard, User $technician, string $status, mixed $now): void
    {
        ScheduleTimeLog::query()->create([
            'job_card_id' => $jobCard->getKey(),
            'user_id' => $technician->getKey(),
            'start' => $now,
            'end' => $now,
            'updated_by_id' => $technician->getKey(),
            'status' => $status,
        ]);
    }
}
