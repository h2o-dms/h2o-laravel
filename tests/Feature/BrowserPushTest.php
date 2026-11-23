<?php

namespace Tests\Feature;

use App\Jobs\SendBrowserPush;
use App\Models\Dealer;
use App\Models\DealerPushSubscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Minishlink\WebPush\VAPID;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class BrowserPushTest extends TestCase
{
    use CreatesTenantTestSchema;

    public function test_push_subscription_preferences_are_private_and_dealer_scoped(): void
    {
        $this->createTenantTestSchema();
        (require database_path('migrations/2026_11_23_090000_create_dealer_push_subscriptions.php'))->up();
        $keys = VAPID::createVapidKeys();
        config([
            'services.browser_push.public_key' => $keys['publicKey'],
            'services.browser_push.private_key' => $keys['privateKey'],
        ]);
        $dealer = Dealer::factory()->create();
        $recipient = User::factory()->forDealer($dealer)->create(['type' => 'administrator', 'permissions' => 'administrator']);
        $otherDealer = Dealer::factory()->create();
        $other = User::factory()->forDealer($otherDealer)->create(['type' => 'administrator', 'permissions' => 'administrator']);
        $url = '/app/notifications/browser-push';
        $endpoint = 'https://fcm.googleapis.com/fcm/send/browser-subscription';
        $payload = ['endpoint' => $endpoint, 'keys' => ['p256dh' => $keys['publicKey'], 'auth' => str_repeat('a', 22)], 'topics' => ['reminders']];
        $hash = hash('sha256', $endpoint);

        $this->actingAs($recipient)->postJson($url, [...$payload, 'endpoint' => 'https://localhost/push'])->assertUnprocessable();
        $this->postJson($url, $payload)->assertOk();
        $this->assertStringNotContainsString($endpoint, DB::table('dealer_push_subscriptions')->value('subscription'));
        $this->assertSame($endpoint, DealerPushSubscription::query()->firstOrFail()->subscription['endpoint']);
        $this->getJson($url.'?endpoint_hash='.$hash)
            ->assertExactJson(['public_key' => $keys['publicKey'], 'topics' => ['reminders']]);
        $this->actingAs($other)->deleteJson($url, ['endpoint_hash' => $hash])->assertNoContent();

        Queue::fake();
        SendBrowserPush::notify($other, 'reminders', 'Reminder due', '/app/reminders');
        SendBrowserPush::notify($recipient, 'chat', 'New chat message', '/app/chat');
        SendBrowserPush::notify($recipient, 'reminders', 'Reminder due', '/app/reminders');
        Queue::assertPushed(SendBrowserPush::class, 1);

        $this->actingAs($recipient)->deleteJson($url, ['endpoint_hash' => $hash])->assertNoContent();
        $this->assertDatabaseEmpty('dealer_push_subscriptions');
    }
}
