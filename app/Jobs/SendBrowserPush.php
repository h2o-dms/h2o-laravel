<?php

namespace App\Jobs;

use App\Models\DealerPushSubscription;
use App\Models\User;
use GuzzleHttp\Client;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Str;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use RuntimeException;
use Throwable;

class SendBrowserPush implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120];

    public function __construct(
        public int $subscriptionId,
        public int $userId,
        public int $dealerId,
        public string $topic,
        public string $title,
        public string $path,
    ) {}

    public static function notify(User $user, string $topic, string $title, string $path): void
    {
        if (! $user->dealer_id || ! config('services.browser_push.public_key') || ! config('services.browser_push.private_key')) {
            return;
        }

        $parts = parse_url($path);
        $path = $parts['path'] ?? null;
        if (! is_string($path) || ! Str::startsWith($path, '/app/')) {
            $path = '/app';
        }

        if (isset($parts['query'])) {
            $path .= '?'.$parts['query'];
        }

        try {
            DealerPushSubscription::query()->where('user_id', $user->id)->where('dealer_id', $user->dealer_id)
                ->whereJsonContains('topics', $topic)->pluck('id')->each(
                    fn ($id) => self::dispatch($id, $user->id, $user->dealer_id, $topic, $title, $path)->afterCommit(),
                );
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    public function handle(): void
    {
        $subscription = DealerPushSubscription::query()->whereKey($this->subscriptionId)
            ->where('user_id', $this->userId)->where('dealer_id', $this->dealerId)->first();
        $user = User::query()->whereKey($this->userId)->where('dealer_id', $this->dealerId)->where('status', 'active')->first();
        $config = config('services.browser_push');
        if (! $subscription || ! $user?->canAccessApp() || ! in_array($this->topic, $subscription->topics, true)
            || blank($config['public_key']) || blank($config['private_key'])) {
            return;
        }

        $data = $subscription->subscription;
        if (! DealerPushSubscription::acceptsEndpoint($data['endpoint'])) {
            return;
        }

        $push = new WebPush(['VAPID' => [
            'subject' => $config['subject'],
            'publicKey' => $config['public_key'],
            'privateKey' => $config['private_key'],
        ]], ['TTL' => 3600], new Client(['timeout' => 8, 'connect_timeout' => 4]));
        try {
            $result = $push->sendOneNotification(Subscription::create($data), json_encode([
                'title' => $this->title, 'path' => $this->path,
            ], JSON_THROW_ON_ERROR));
        } catch (Throwable) {
            throw new RuntimeException('Browser push delivery failed.');
        }

        if ($result->isSubscriptionExpired()) {
            DealerPushSubscription::query()->whereKey($this->subscriptionId)
                ->where('user_id', $this->userId)->where('dealer_id', $this->dealerId)->delete();
        } elseif (! $result->isSuccess()) {
            throw new RuntimeException('Browser push service rejected the message.');
        }
    }
}
