<?php

namespace App\Admin;

use App\Models\Dealer;
use App\Models\Subscription;
use Illuminate\Support\Facades\DB;

final class DealerSubscriptionManager
{
    /** @param array<string, mixed> $data */
    public function update(Dealer $dealer, array $data): ?Subscription
    {
        return DB::transaction(function () use ($data, $dealer): ?Subscription {
            if (empty($data['plan_id'])) {
                $dealer->subscription?->update([
                    'status' => 'cancelled',
                    'cancelled_at' => $dealer->subscription->cancelled_at ?? now(),
                ]);
                $dealer->update(['subscription_id' => null]);

                return null;
            }

            $subscription = $dealer->subscription
                ?? $dealer->subscriptions()->latest('id')->first()
                ?? new Subscription(['dealer_id' => $dealer->getKey()]);

            $subscription->fill([
                'dealer_id' => $dealer->getKey(),
                'plan_id' => $data['plan_id'],
                'status' => $data['subscription_status'],
                'trial_end' => $data['trial_end'] ?: null,
                'period_start' => $data['period_start'],
                'period_end' => $data['period_end'],
                'cancelled_at' => $data['subscription_status'] === 'cancelled'
                    ? ($subscription->cancelled_at ?? now())
                    : null,
                'notes' => $data['subscription_notes'] ?: null,
            ])->save();

            $dealer->update(['subscription_id' => $subscription->getKey()]);

            return $subscription;
        });
    }
}
