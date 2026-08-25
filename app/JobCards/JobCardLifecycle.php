<?php

namespace App\JobCards;

use App\Models\JobCard;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class JobCardLifecycle
{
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
            $this->log($jobCard, $actor, 'Submitted for Approval');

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
            $this->log($jobCard, $actor, 'Returned to Active');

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

    private function log(JobCard $jobCard, User $actor, string $event): void
    {
        $jobCard->jobCardLogs()->create([
            'user' => $actor->name,
            'event' => $event,
            'date' => now('UTC'),
            'new_data' => json_encode(['status' => $jobCard->status], JSON_THROW_ON_ERROR),
            'updated_data' => '{}',
            'dealer_id' => $jobCard->dealer_id,
        ]);
    }
}
