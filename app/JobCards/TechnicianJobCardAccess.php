<?php

namespace App\JobCards;

use App\Models\JobCard;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class TechnicianJobCardAccess
{
    public function query(User $technician, bool $includeCompleted = false): Builder
    {
        $query = JobCard::query()
            ->where('dealer_id', $technician->dealer_id)
            ->where('archived', false)
            ->whereIn('status', ['active', 'awaiting approval'])
            ->whereHas('extra', fn (Builder $query) => $query->where('sent_to_technician', true))
            ->where(function (Builder $query) use ($technician): void {
                $query->whereHas('extra', fn (Builder $query) => $query
                    ->where('technician_id', $technician->getKey()))
                    ->orWhereHas('scheduleEntries', fn (Builder $query) => $query
                        ->where('status', 'active')
                        ->where('user_id', $technician->getKey()));
            });

        if (! $includeCompleted) {
            $query->whereRaw(
                "COALESCE((SELECT status FROM schedule_time_logs
                    WHERE schedule_time_logs.job_card_id = job_cards.id
                      AND schedule_time_logs.user_id = ?
                    ORDER BY schedule_time_logs.id DESC LIMIT 1), 'pending') <> 'completed'",
                [$technician->getKey()],
            );
        }

        return $query;
    }

    public function find(User $technician, int $jobCard, bool $includeCompleted = false): JobCard
    {
        return $this->query($technician, $includeCompleted)->findOrFail($jobCard);
    }
}
