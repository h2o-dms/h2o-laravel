<?php

namespace App\Console\Commands;

use App\Contacts\ContactActivity;
use App\Models\Contact;
use App\Models\Dealer;
use App\Notifications\UserNotificationPublisher;
use Illuminate\Console\Command;

final class NotifyInactiveContacts extends Command
{
    protected $signature = 'contacts:notify-inactive';

    protected $description = 'Notify dealer users of customer contacts that need an inactivity review';

    public function handle(ContactActivity $activity, UserNotificationPublisher $notifications): int
    {
        $day = today(config('h2o.display_timezone'))->toDateString();

        foreach (Dealer::query()->where('status', 'active')->lazyById() as $dealer) {
            $users = $dealer->users()->where('status', 'active')->get()->filter(fn ($user) => $user->setRelation('dealer', $dealer)->can('viewAny', Contact::class));
            if ($users->isEmpty()) {
                continue;
            }

            $count = $activity->requiringReview($activity->customers($dealer->id), $dealer->id)->count();
            if ($count === 0) {
                continue;
            }

            foreach ($users as $user) {
                $notifications->publish(
                    $user,
                    'contacts.inactive',
                    'Customer contacts need review',
                    "{$count} customer contact(s) have no recorded activity in the past three months. Review their details and permissions before contacting them.",
                    route('app.contacts.index', ['inactivity' => 'review'], false),
                    ['count' => $count],
                    "inactive-contacts:{$dealer->id}:{$day}",
                );
            }
        }

        return self::SUCCESS;
    }
}
