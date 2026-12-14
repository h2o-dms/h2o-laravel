<?php

namespace App\Jobs;

use App\Automations\AutomationRunner;
use App\Models\Automation;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class RefreshWorkshopMessages implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $dealerId, public readonly int $automationId, public readonly int $actorId)
    {
        $this->afterCommit();
    }

    public function handle(AutomationRunner $runner): void
    {
        $automation = Automation::query()->forDealer($this->dealerId)->where('section', 'workshop scheduler')
            ->where('status', 'active')->find($this->automationId);
        $actor = User::query()->forDealer($this->dealerId)->find($this->actorId);
        if ($automation && $actor) {
            $runner->refreshScheduledMessages($automation, $actor);
        }
    }
}
