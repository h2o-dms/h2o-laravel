<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\JobCards\JobCardActivityLogger;
use App\JobCards\ManageTechnicianTime;
use App\Models\JobCard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class JobCardMaintenanceController extends Controller
{
    public function archive(Request $request, int $jobCard, JobCardActivityLogger $activity)
    {
        $data = $request->validate(['archived' => ['required', 'boolean']]);
        DB::transaction(function () use ($jobCard, $data, $request, $activity): void {
            $job = JobCard::query()->forCurrentDealer()->lockForUpdate()->findOrFail($jobCard);
            Gate::authorize('archive', $job);
            if ($data['archived'] && $job->technicianTimeLogs()->whereNull('end')->exists()) {
                throw ValidationException::withMessages(['archived' => 'Stop running timers before archiving this job card.']);
            }
            if ($job->archived !== (bool) $data['archived']) {
                $job->update(['archived' => $data['archived']]);
                $activity->record($job, $request->user(), $data['archived'] ? 'archived' : 'restored', 'workflow', $data['archived'] ? 'Job card archived' : 'Job card restored');
            }
        });

        return back()->with('status', $data['archived'] ? 'Job card archived. Financial records are retained.' : 'Job card restored.');
    }

    public function saveTime(Request $request, int $jobCard, ManageTechnicianTime $time, ?int $timeLog = null)
    {
        $job = JobCard::query()->forCurrentDealer()->findOrFail($jobCard);
        Gate::authorize('manageTime', $job);
        $data = $request->validate(['user_id' => ['required', 'integer', 'min:1'], 'start' => ['required', 'date_format:Y-m-d\TH:i'], 'end' => ['required', 'date_format:Y-m-d\TH:i'], 'reason' => ['required', 'string', 'max:1000']]);
        $time->save($job, $request->user(), $data, $timeLog);

        return back()->with('status', 'Technician time saved.');
    }

    public function deleteTime(Request $request, int $jobCard, int $timeLog, ManageTechnicianTime $time)
    {
        $job = JobCard::query()->forCurrentDealer()->findOrFail($jobCard);
        Gate::authorize('manageTime', $job);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $time->delete($job, $request->user(), $timeLog, $data['reason']);

        return back()->with('status', 'Technician interval removed and correction recorded.');
    }
}
