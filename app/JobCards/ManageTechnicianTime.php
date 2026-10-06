<?php

namespace App\JobCards;

use App\Models\JobCard;
use App\Models\ScheduleTimeLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ManageTechnicianTime
{
    public function __construct(private JobCardActivityLogger $activity) {}

    public function save(JobCard $job, User $actor, array $data, ?int $logId = null): void
    {
        $previousUserId = $logId ? $job->technicianTimeLogs()->findOrFail($logId)->user_id : null;
        DB::transaction(function () use ($job, $actor, $data, $logId, $previousUserId): void {
            $users = User::query()->where('dealer_id', $actor->dealer_id)->whereIn('id', array_filter([$previousUserId, $data['user_id']]))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $technician = $users->get($data['user_id']);
            abort_unless($technician && $technician->status === 'active', 404);
            if ($technician->operationalRole() !== 'technician') {
                throw ValidationException::withMessages(['user_id' => 'Choose an active technician in this dealer.']);
            }
            $job = JobCard::query()->forDealer($actor->dealer_id)->lockForUpdate()->findOrFail($job->id);
            Gate::forUser($actor)->authorize('manageTime', $job);
            $log = $logId ? $job->technicianTimeLogs()->lockForUpdate()->findOrFail($logId) : new ScheduleTimeLog;
            if ($log->exists && (! $log->end || (int) $log->user_id !== (int) $previousUserId)) {
                throw ValidationException::withMessages(['user_id' => 'Stop a running timer before editing. Reload if another user has corrected this interval.']);
            }
            $start = CarbonImmutable::parse($data['start'], config('h2o.display_timezone'))->utc();
            $end = CarbonImmutable::parse($data['end'], config('h2o.display_timezone'))->utc();
            if ($end->lte($start) || $end->gt(now()) || $start->diffInHours($end) > 24) {
                throw ValidationException::withMessages(['end' => 'Use a completed interval of up to 24 hours, ending after its start and no later than now.']);
            }
            if (ScheduleTimeLog::query()->where('user_id', $technician->id)->where('id', '!=', $logId ?? 0)
                ->whereHas('jobCard', fn ($query) => $query->where('dealer_id', $actor->dealer_id))
                ->where('start', '<', $end)->where(fn ($query) => $query->whereNull('end')->orWhere('end', '>', $start))->exists()) {
                throw ValidationException::withMessages(['start' => 'This interval overlaps another recorded or running timer.']);
            }
            $before = $log->exists ? $log->toArray() : null;
            $status = $log->exists && (int) $log->user_id === (int) $technician->id ? $log->status : 'paused';
            $log->fill(['job_card_id' => $job->id, 'user_id' => $technician->id, 'start' => $start, 'end' => $end, 'status' => $status, 'updated_by_id' => $actor->id])->save();
            $this->activity->record($job, $actor, $before ? 'time_corrected' : 'time_added', 'technician', 'Technician time '.($before ? 'corrected' : 'added').' for '.$technician->name,
                [['field' => 'Time log', 'before' => $before, 'after' => $log->toArray()]], ['reason' => $data['reason']]);
        }, 3);
    }

    public function delete(JobCard $job, User $actor, int $id, string $reason): void
    {
        $log = $job->technicianTimeLogs()->findOrFail($id);
        DB::transaction(function () use ($job, $actor, $log, $reason): void {
            User::query()->where('dealer_id', $actor->dealer_id)->whereKey($log->user_id)->lockForUpdate()->firstOrFail();
            $job = JobCard::query()->forDealer($actor->dealer_id)->lockForUpdate()->findOrFail($job->id);
            Gate::forUser($actor)->authorize('manageTime', $job);
            $log = $job->technicianTimeLogs()->lockForUpdate()->findOrFail($log->id);
            if (! $log->end) {
                throw ValidationException::withMessages(['reason' => 'Stop a running timer before removing its interval.']);
            }
            $this->activity->record($job, $actor, 'time_removed', 'technician', 'Technician time removed', [['field' => 'Time log', 'before' => $log->toArray(), 'after' => null]], ['reason' => $reason]);
            $log->delete();
        }, 3);
    }
}
