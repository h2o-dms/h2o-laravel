<?php

namespace App\Automations;

use App\Costs\SaveAppliedVehicleCost;
use App\Integrations\DealerIntegrationSettings;
use App\Integrations\Sendmode;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\AutomationScheduledAction;
use App\Models\Cost;
use App\Models\EmailTemplate;
use App\Models\JobCardTemplate;
use App\Models\ScheduleEntry;
use App\Models\User;
use App\Models\Vehicle;
use App\Sales\Financials\RecalculateVehicleSaleFinancials;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final class AutomationRunner
{
    public function __construct(
        private readonly SaveAppliedVehicleCost $saveCost,
        private readonly CreateJobCardFromTemplate $createJobCard,
        private readonly RecalculateVehicleSaleFinancials $recalculate,
    ) {}

    /** @return array<int,array<string,mixed>> */
    public function vehicleCreated(Vehicle $vehicle, User $actor): array
    {
        $vehicle->loadMissing(['extra', 'vehicleType']);

        return Automation::query()->where('dealer_id', $vehicle->dealer_id)->where('section', 'stock')
            ->where('status', 'active')->orderBy('id')->get()
            ->map(fn (Automation $automation): array => $this->run(
                $automation,
                'vehicle.created',
                'vehicle',
                (int) $vehicle->getKey(),
                "vehicle:{$vehicle->getKey()}:created",
                fn (): array => $this->runVehicleAutomation($automation, $vehicle, $actor),
            ))->all();
    }

    public function bookingChannels(ScheduleEntry $entry, Sendmode $sms, DealerIntegrationSettings $settings): array
    {
        $entry->loadMissing('jobCard.contact');
        $job = $entry->jobCard;
        if (! $job) {
            return [];
        }

        $hasEmail = filter_var($job->contact_email, FILTER_VALIDATE_EMAIL);
        $senders = Sendmode::jobMobile($job) && $settings->sendmodeKey($entry->dealer_id)
            ? array_column($sms->senders($entry->dealer_id), 'value')
            : [];
        $channels = [];
        foreach ($this->scheduleAutomations($entry) as $automation) {
            if (! $this->scheduleMatches($automation, $entry)[0]) {
                continue;
            }

            foreach ($automation->actions ?? [] as $action) {
                if ($hasEmail && ($action['title'] ?? null) === 'Send Email') {
                    $channels['email'] = true;
                }
                if (($action['title'] ?? null) === 'Send Text Message' && in_array($action['sender'] ?? null, $senders, true)) {
                    $channels['sms'] = true;
                }
            }
        }

        return array_keys($channels);
    }

    /** @return array<int,array<string,mixed>> */
    public function scheduleSaved(ScheduleEntry $entry, User $actor, string $trigger = 'schedule.updated', ?string $channel = null, bool $scheduledOnly = false): array
    {
        $entry->loadMissing(['jobCard.contact', 'user']);
        if ($entry->status !== 'active') {
            $this->cancelPendingForSchedule($entry);

            return [];
        }
        $fingerprint = hash('sha256', implode('|', [
            $entry->start?->toIso8601String(), $entry->length, $entry->status, $entry->jobCard?->status,
        ]));

        $scope = $scheduledOnly ? 'scheduled' : ($channel ?? 'all');

        return $this->scheduleAutomations($entry)->map(fn (Automation $automation): array => $this->run(
                $automation,
                $trigger,
                'schedule',
                (int) $entry->getKey(),
                "schedule:{$entry->getKey()}:{$fingerprint}:{$scope}",
                fn (): array => $this->runScheduleAutomation($automation, $entry, $actor, $channel, $scheduledOnly),
            ))->all();
    }

    public function refreshScheduledMessages(Automation $automation, User $actor): void
    {
        ScheduleEntry::query()->forDealer($automation->dealer_id)->where('status', 'active')->where('start', '>=', now('UTC'))
            ->whereHas('jobCard', fn ($query) => $query->where('dealer_id', $automation->dealer_id)->where('archived', false))
            ->with('jobCard.contact')->chunkById(100, function ($entries) use ($automation, $actor): void {
                foreach ($entries as $entry) {
                    DB::transaction(fn () => $this->runScheduleAutomation($automation, $entry, $actor, null, true), 3);
                }
            });
    }

    public function cancelPendingForSchedule(ScheduleEntry $entry, ?int $automationId = null, bool $scheduledOnly = false): void
    {
        AutomationScheduledAction::query()->where('dealer_id', $entry->dealer_id)
            ->where('subject_type', 'schedule')->where('subject_id', $entry->getKey())
            ->when($automationId, fn ($query) => $query->where('automation_id', $automationId))
            ->when($scheduledOnly, fn ($query) => $query->where('dedupe_key', 'not like', '%:immediate:template:%'))
            ->where('status', 'pending')->update([
                'status' => 'cancelled',
                'last_error' => 'The appointment changed or was archived before delivery.',
                'updated_at' => now('UTC'),
            ]);
    }

    private function runVehicleAutomation(Automation $automation, Vehicle $vehicle, User $actor): array
    {
        [$matched, $warnings] = $this->matches($automation, function (array $rule) use ($vehicle): ?bool {
            $title = strtolower(trim((string) ($rule['title'] ?? '')));
            $actual = match ($title) {
                'purchase price', 'purchase price including vat' => (float) $vehicle->purchase_price,
                'marked ready for sale' => strtolower((string) $vehicle->ready_for_sale),
                'vehicle category' => (string) $vehicle->type_id,
                'type' => is_numeric($rule['value'] ?? null)
                    ? (string) $vehicle->type_id
                    : strtolower(trim((string) ($vehicle->vehicleType?->type ?: $vehicle->vehicleType?->name ?: $vehicle->type))),
                default => null,
            };

            return $actual === null ? null : $this->compare($actual, $rule['value'] ?? null, (string) ($rule['option'] ?? '='));
        });

        if (! $matched) {
            return ['matched' => false, 'warnings' => $warnings, 'actions' => []];
        }

        $actions = [];
        $costApplied = false;
        foreach ((array) ($automation->actions ?? []) as $index => $action) {
            if (! is_array($action)) {
                throw new \RuntimeException('Action '.($index + 1).' is invalid.');
            }
            $title = trim((string) ($action['title'] ?? ''));
            if ($title === 'Add Cost') {
                $cost = Cost::query()->where('dealer_id', $vehicle->dealer_id)->where('status', 'active')
                    ->find((int) ($action['value'] ?? 0));
                if (! $cost) {
                    throw new \RuntimeException('Cost #'.(int) ($action['value'] ?? 0).' is unavailable.');
                }
                $applied = $this->saveCost->handle(
                    vehicle: $vehicle,
                    cost: $cost,
                    user: $actor,
                    netAmount: (string) $cost->default_amount,
                    dateApplied: ($vehicle->date_bought ?: now('UTC'))->clone()
                        ->setTimezone(config('h2o.display_timezone'))->toDateString(),
                    description: 'Added by automation: '.$automation->title,
                );
                $actions[] = ['action' => 'add_cost', 'cost_id' => (int) $cost->getKey(), 'applied_cost_id' => (int) $applied->getKey()];
                $costApplied = true;
            } elseif ($title === 'Add Job Card') {
                $templateId = filter_var($action['value'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                $template = $templateId ? JobCardTemplate::query()->forDealer($vehicle->dealer_id)->where('status', 'active')->find($templateId) : null;
                if (! $template) {
                    $warnings[] = 'Skipped Add Job Card at position '.($index + 1).' because its template is unavailable.';

                    continue;
                }
                $jobCard = $this->createJobCard->handle($vehicle, $template, $actor, $automation->title);
                $actions[] = ['action' => 'add_job_card', 'template_id' => (int) $template->getKey(), 'job_card_id' => (int) $jobCard->getKey()];
            } else {
                throw new \RuntimeException("Unsupported stock action: {$title}.");
            }
        }

        if ($costApplied) {
            $this->recalculate->handle($vehicle);
        }

        return ['matched' => true, 'warnings' => $warnings, 'actions' => $actions];
    }

    private function scheduleAutomations(ScheduleEntry $entry): Collection
    {
        return Automation::query()->forDealer($entry->dealer_id)->where('section', 'workshop scheduler')
            ->where('status', 'active')->orderBy('id')->get();
    }

    private function scheduleMatches(Automation $automation, ScheduleEntry $entry): array
    {
        return $this->matches($automation, function (array $rule) use ($entry): ?bool {
            return strtolower(trim((string) ($rule['title'] ?? ''))) === 'job status'
                ? $this->compare(strtolower((string) $entry->jobCard?->status), strtolower((string) ($rule['value'] ?? '')), (string) ($rule['option'] ?? '='))
                : null;
        });
    }

    private function runScheduleAutomation(Automation $automation, ScheduleEntry $entry, User $actor, ?string $selectedChannel, bool $scheduledOnly): array
    {
        if ($selectedChannel === null) {
            $this->cancelPendingForSchedule($entry, (int) $automation->id, $scheduledOnly);
        }

        [$matched, $warnings] = $this->scheduleMatches($automation, $entry);
        if (! $matched) {
            return ['matched' => false, 'warnings' => $warnings, 'actions' => []];
        }
        if (! $entry->jobCard) {
            throw new \RuntimeException('The scheduled appointment has no job card.');
        }

        $actions = [];
        foreach ((array) ($automation->actions ?? []) as $index => $action) {
            $channel = match ($action['title'] ?? '') {
                'Send Email' => 'email',
                'Send Text Message' => 'sms',
                default => throw new \RuntimeException('Unsupported workshop scheduler action at position '.($index + 1).'.'),
            };
            $timing = (string) ($action['timing'] ?? '');
            if (($selectedChannel !== null && $channel !== $selectedChannel) || ($scheduledOnly && $timing === 'immediately')) {
                continue;
            }

            $sms = $channel === 'sms';
            $sender = $sms ? trim((string) ($action['sender'] ?? '')) : null;
            if ($sms ? ! Sendmode::jobMobile($entry->jobCard) : ! filter_var($entry->jobCard->contact_email, FILTER_VALIDATE_EMAIL)) {
                $warnings[] = $sms ? 'The customer has no valid mobile for SMS.' : 'The customer has no valid email address.';
                continue;
            }
            $template = EmailTemplate::query()->forDealer($entry->dealer_id)->where('status', 'active')->where('channel', $channel)
                ->find((int) ($action['value'] ?? 0));
            if (! $template) {
                throw new \RuntimeException('Message template #'.(int) ($action['value'] ?? 0).' is unavailable.');
            }
            $dueAt = $this->emailDueAt($entry, $timing);
            if ($timing !== 'immediately' && $dueAt->lt(now('UTC'))) {
                continue;
            }
            $startFingerprint = $timing === 'immediately' ? 'immediate' : ($entry->start?->utc()->format('YmdHis') ?? 'unscheduled');
            $actionType = $sms ? 'send_sms' : 'send_email';
            $dedupe = "automation:{$automation->getKey()}:schedule:{$entry->getKey()}:{$startFingerprint}:template:{$template->getKey()}";
            $existing = AutomationScheduledAction::query()->where('dedupe_key', $dedupe)->first();
            if ($timing === 'immediately') {
                $existing = AutomationScheduledAction::query()->where('dealer_id', $entry->dealer_id)->where('automation_id', $automation->id)
                    ->where('subject_type', 'schedule')->where('subject_id', $entry->id)->where('action', $actionType)->where('payload->email_template_id', $template->id)
                    ->whereIn('status', ['sent', 'processing'])->first() ?? $existing;
            }
            if ($existing && in_array($existing->status, ['sent', 'processing'], true)) {
                $actions[] = ['action' => $actionType, 'scheduled_action_id' => (int) $existing->getKey(), 'status' => $existing->status];

                continue;
            }
            $scheduled = AutomationScheduledAction::query()->updateOrCreate(
                ['dedupe_key' => $dedupe],
                [
                    'dealer_id' => $entry->dealer_id,
                    'automation_id' => $automation->getKey(),
                    'action' => $actionType,
                    'subject_type' => 'schedule',
                    'subject_id' => $entry->getKey(),
                    'payload' => [
                        'schedule_entry_id' => (int) $entry->getKey(),
                        'job_card_id' => (int) $entry->job_id,
                        'email_template_id' => (int) $template->getKey(),
                        'sms_sender' => $sender,
                        'queued_by_user_id' => (int) $actor->getKey(),
                    ],
                    'due_at' => $dueAt,
                    'status' => 'pending',
                    'attempts' => 0,
                    'executed_at' => null,
                    'last_error' => null,
                ],
            );
            $actions[] = ['action' => $actionType, 'scheduled_action_id' => (int) $scheduled->getKey(), 'status' => 'pending'];
        }

        return ['matched' => true, 'warnings' => $warnings, 'actions' => $actions];
    }

    private function matches(Automation $automation, callable $evaluate): array
    {
        $rules = collect((array) ($automation->rules ?? []))->filter(fn (mixed $rule): bool => is_array($rule))->values();
        if ($rules->isEmpty()) {
            return [true, []];
        }
        $matched = null;
        $warnings = [];
        foreach ($rules as $index => $rule) {
            $current = $evaluate($rule);
            if ($current === null) {
                $warnings[] = 'Unmapped rule: '.((string) ($rule['title'] ?? 'Rule '.($index + 1)));
                $current = false;
            }
            $matched = $matched === null
                ? $current
                : (strtolower((string) ($rule['condition'] ?? 'and')) === 'or' ? $matched || $current : $matched && $current);
        }

        return [(bool) $matched, array_values(array_unique($warnings))];
    }

    private function compare(mixed $actual, mixed $expected, string $operator): bool
    {
        if (is_numeric($actual) && is_numeric($expected)) {
            $actual = (float) $actual;
            $expected = (float) $expected;
        } else {
            $actual = strtolower(trim((string) $actual));
            $expected = strtolower(trim((string) $expected));
        }

        return match ($operator) {
            '=' => $actual == $expected,
            '!=' => $actual != $expected,
            '<' => $actual < $expected,
            '<=' => $actual <= $expected,
            '>' => $actual > $expected,
            '>=' => $actual >= $expected,
            default => false,
        };
    }

    private function emailDueAt(ScheduleEntry $entry, string $timing): CarbonImmutable
    {
        $start = CarbonImmutable::instance($entry->start)->setTimezone(config('h2o.display_timezone'));
        $local = match ($timing) {
            'immediately' => null,
            'morning of' => $start->setTime(9, 0),
            'day before' => $start->subDay()->setTime(9, 0),
            '2 days before' => $start->subDays(2)->setTime(9, 0),
            '1 week before' => $start->subWeek()->setTime(9, 0),
            default => $start,
        };

        return $local?->utc() ?? CarbonImmutable::now('UTC');
    }

    private function run(
        Automation $automation,
        string $trigger,
        string $subjectType,
        int $subjectId,
        string $dedupeKey,
        callable $callback,
    ): array {
        $run = AutomationRun::query()->firstOrCreate([
            'automation_id' => $automation->getKey(),
            'dedupe_key' => Str::limit($dedupeKey, 190, ''),
        ], [
            'dealer_id' => $automation->dealer_id,
            'trigger' => $trigger,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'status' => 'running',
            'started_at' => now('UTC'),
        ]);
        if (! $run->wasRecentlyCreated) {
            return ['automation_id' => (int) $automation->getKey(), 'status' => 'duplicate'];
        }

        try {
            $result = DB::transaction(fn (): array => $callback(), 3);
            collect($result['actions'] ?? [])->pluck('scheduled_action_id')->filter()->each(
                fn (mixed $id) => AutomationScheduledAction::query()->whereKey((int) $id)
                    ->update(['automation_run_id' => $run->getKey()]),
            );
            $run->update([
                'matched' => (bool) ($result['matched'] ?? false),
                'status' => ($result['matched'] ?? false) ? 'completed' : 'skipped',
                'result' => $result,
                'finished_at' => now('UTC'),
            ]);
            $automation->update(['last_run_at' => now('UTC'), 'last_error' => null]);

            return ['automation_id' => (int) $automation->getKey(), 'status' => $run->status, ...$result];
        } catch (Throwable $exception) {
            report($exception);
            $run->update(['status' => 'failed', 'error' => $exception->getMessage(), 'finished_at' => now('UTC')]);
            $automation->update(['last_run_at' => now('UTC'), 'last_error' => $exception->getMessage()]);

            return ['automation_id' => (int) $automation->getKey(), 'status' => 'failed', 'error' => $exception->getMessage()];
        }
    }
}
