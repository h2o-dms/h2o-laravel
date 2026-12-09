<?php

namespace App\Notifications;

use App\Events\UserNotificationCreated;
use App\Jobs\SendBrowserPush;
use App\Models\User;
use App\Models\UserNotification;

class UserNotificationPublisher
{
    public function publish(
        User $user,
        string $type,
        string $title,
        ?string $body = null,
        ?string $link = null,
        array $data = [],
        ?string $dedupeKey = null,
    ): UserNotification {
        $attributes = [
            'dealer_id' => $user->dealer_id,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'link' => $link,
            'data' => $data,
        ];

        $notification = $dedupeKey
            ? UserNotification::query()->firstOrCreate([
                'user_id' => $user->getKey(),
                'dedupe_key' => $dedupeKey,
            ], $attributes)
            : UserNotification::query()->create([
                ...$attributes,
                'user_id' => $user->getKey(),
            ]);

        if ($notification->wasRecentlyCreated) {
            if (in_array($type, ['lead.imported', 'lead.assigned', 'lead.enquiry'], true)) {
                SendBrowserPush::notify($user, 'leads', $title, $link ?? '/app/leads');
            } elseif ($type === 'reminder.due') {
                SendBrowserPush::notify($user, 'reminders', 'Reminder due', $link ?? '/app/reminders');
            }

            event(new UserNotificationCreated($notification));
        }

        return $notification;
    }
}
