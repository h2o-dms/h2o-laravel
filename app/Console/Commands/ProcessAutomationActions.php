<?php

namespace App\Console\Commands;

use App\Automations\AutomationTemplateRenderer;
use App\Integrations\Sendmode;
use App\Mail\AutomationTemplateMail;
use App\Models\AutomationScheduledAction;
use App\Models\EmailTemplate;
use App\Models\JobCard;
use App\Models\ScheduleEntry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

final class ProcessAutomationActions extends Command
{
    protected $signature = 'automations:process-due {--limit=50}';

    protected $description = 'Process due automation actions';

    public function handle(AutomationTemplateRenderer $renderer, Sendmode $sms): int
    {
        $stalled = AutomationScheduledAction::query()->where('status', 'processing')->where('updated_at', '<', now('UTC')->subMinutes(15));
        (clone $stalled)->where('action', 'send_sms')->update([
            'status' => 'failed', 'last_error' => 'Delivery was interrupted. Check Sendmode before sending again.',
        ]);
        $stalled->where('action', '!=', 'send_sms')->update(['status' => 'pending']);
        $ids = AutomationScheduledAction::query()->where('status', 'pending')->where('due_at', '<=', now('UTC'))
            ->orderBy('due_at')->limit(max(1, min(500, (int) $this->option('limit'))))->pluck('id');
        $sent = 0;
        $failed = 0;

        foreach ($ids as $id) {
            $action = DB::transaction(function () use ($id): ?AutomationScheduledAction {
                $action = AutomationScheduledAction::query()->lockForUpdate()->find($id);
                if (! $action || $action->status !== 'pending') {
                    return null;
                }
                if (! $action->automation()->forDealer($action->dealer_id)->where('status', 'active')->exists()) {
                    $action->update(['status' => 'cancelled', 'last_error' => 'The automation is no longer active.']);

                    return null;
                }
                $action->update(['status' => 'processing', 'attempts' => $action->attempts + 1]);

                return $action->fresh();
            });
            if (! $action) {
                continue;
            }

            try {
                $isSms = $action->action === 'send_sms';
                $payload = $action->payload;
                $entry = ScheduleEntry::query()->where('dealer_id', $action->dealer_id)
                    ->where('status', '!=', 'deleted')->findOrFail((int) ($payload['schedule_entry_id'] ?? 0));
                $jobCard = JobCard::query()->where('dealer_id', $action->dealer_id)
                    ->findOrFail((int) ($payload['job_card_id'] ?? 0));
                $template = EmailTemplate::query()->where('dealer_id', $action->dealer_id)->where('status', 'active')
                    ->where('channel', $isSms ? 'sms' : 'email')->findOrFail((int) ($payload['email_template_id'] ?? 0));
                $message = $renderer->render($template, $jobCard, $entry);
                if ($isSms) {
                    $sms->send($action->dealer_id, (string) ($payload['sms_sender'] ?? ''), Sendmode::jobMobile($jobCard), $message['content'], 'h2o-schedule-'.$action->id);
                } else {
                    if (! filter_var($message['recipient'], FILTER_VALIDATE_EMAIL)) {
                        throw new RuntimeException('The customer email address is invalid.');
                    }
                    Mail::to($message['recipient'], $message['recipient_name'])->send(new AutomationTemplateMail(
                        $jobCard->dealer, $message['subject'], $message['content'], $message['reply_to'],
                    ));
                }
                $action->update(['status' => 'sent', 'executed_at' => now('UTC'), 'last_error' => null]);
                $sent++;
            } catch (Throwable $exception) {
                report($exception);
                $status = $isSms || $action->attempts >= 3 ? 'failed' : 'pending';
                $action->update(['status' => $status, 'last_error' => $exception->getMessage()]);
                $action->automation()->update(['last_error' => $exception->getMessage()]);
                $failed++;
            }
        }

        $this->info("Automation messages sent: {$sent}; failed attempts: {$failed}.");

        return self::SUCCESS;
    }
}
