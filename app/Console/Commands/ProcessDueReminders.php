<?php

namespace App\Console\Commands;

use App\Jobs\SendReminderDueEmail;
use App\Models\Reminder;
use App\Models\ReminderEmailDelivery;
use App\Notifications\UserNotificationPublisher;
use Illuminate\Console\Command;

class ProcessDueReminders extends Command
{
    protected $signature = 'reminders:process-due';

    protected $description = 'Create in-app notifications and queue emails for due reminders';

    public function handle(UserNotificationPublisher $notifications): int
    {
        Reminder::query()
            ->where('status', 'active')
            ->whereNotNull('due_at')
            ->where('due_at', '<=', now('UTC'))
            ->with(['assignedUsers', 'dealer'])
            ->chunkById(100, function ($reminders) use ($notifications): void {
                foreach ($reminders as $reminder) {
                    foreach ($reminder->assignedUsers as $user) {
                        $notifications->publish(
                            $user,
                            'reminder.due',
                            'Reminder due',
                            $reminder->title,
                            route('app.reminders.index'),
                            ['reminder_id' => $reminder->getKey()],
                            'reminder-due:'.$reminder->getKey().':'.$user->getKey(),
                        );

                        if (! $reminder->email_notifications || blank($user->email)) {
                            continue;
                        }

                        $delivery = ReminderEmailDelivery::query()->firstOrCreate([
                            'reminder_id' => $reminder->getKey(),
                            'user_id' => $user->getKey(),
                        ]);

                        if ($delivery->status !== 'sent' && $delivery->attempts === 0) {
                            SendReminderDueEmail::dispatch($delivery->getKey());
                        }
                    }
                }
            });

        return self::SUCCESS;
    }
}
