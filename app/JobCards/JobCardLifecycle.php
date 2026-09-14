<?php

namespace App\JobCards;

use App\Models\JobCard;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class JobCardLifecycle
{
    public function __construct(private readonly JobCardActivityLogger $activity) {}

    public function submitForApproval(JobCard $jobCard, User $actor): JobCard
    {
        return DB::transaction(function () use ($jobCard, $actor): JobCard {
            $jobCard = $this->locked($jobCard);

            if ($this->status($jobCard) !== 'active') {
                throw ValidationException::withMessages([
                    'job_card' => 'Only active job cards can be submitted for approval.',
                ]);
            }

            if (! $jobCard->job_card_work_category_id) {
                throw ValidationException::withMessages([
                    'job_card_work_category_id' => 'Select the work category before submitting this job card.',
                ]);
            }

            $now = now('UTC');
            $jobCard->update([
                'status' => 'awaiting approval',
                'submitted_for_approval_at' => $now,
            ]);
            $jobCard->extra()->updateOrCreate(['id' => $jobCard->getKey()], [
                'send_to_approval_by_id' => $actor->getKey(),
            ]);
            $this->activity->record(
                $jobCard,
                $actor,
                'submitted_for_approval',
                'workflow',
                'Job card submitted for approval',
                [['field' => 'Status', 'before' => 'Active', 'after' => 'Awaiting approval']],
            );

            return $jobCard->fresh();
        }, 3);
    }

    public function returnToActive(JobCard $jobCard, User $actor): JobCard
    {
        return DB::transaction(function () use ($jobCard, $actor): JobCard {
            $jobCard = $this->locked($jobCard);

            if ($this->status($jobCard) !== 'awaiting approval') {
                throw ValidationException::withMessages([
                    'job_card' => 'Only job cards awaiting approval can be returned to active.',
                ]);
            }

            $jobCard->update([
                'status' => 'active',
                'submitted_for_approval_at' => null,
            ]);
            $jobCard->extra()->updateOrCreate(['id' => $jobCard->getKey()], [
                'approved_by_id' => null,
            ]);
            $this->activity->record(
                $jobCard,
                $actor,
                'returned_to_active',
                'workflow',
                'Job card returned to active',
                [['field' => 'Status', 'before' => 'Awaiting approval', 'after' => 'Active']],
            );

            return $jobCard->fresh();
        }, 3);
    }

    private function locked(JobCard $jobCard): JobCard
    {
        return JobCard::query()
            ->where('dealer_id', $jobCard->dealer_id)
            ->lockForUpdate()
            ->findOrFail($jobCard->getKey());
    }

    private function status(JobCard $jobCard): string
    {
        return strtolower(trim((string) $jobCard->status));
    }
}
