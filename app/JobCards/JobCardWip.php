<?php

namespace App\JobCards;

use App\Models\JobCard;

final class JobCardWip
{
    public static function forListing(JobCard $job, bool $hasAlert): array
    {
        [$state, $label] = match (true) {
            $job->status === 'closed' => ['closed', 'Closed'],
            (bool) $job->wip_running => ['running', 'Running'],
            (bool) $job->wip_completed => ['completed', 'Completed by Tech'],
            (bool) $job->extra?->sent_to_technician && ! $hasAlert => ['sent', 'Sent to Technician'],
            $hasAlert => ['alert', 'Alert/Event'],
            default => ['none', 'No WIP status'],
        };

        return ['state' => $state, 'label' => $label];
    }
}
