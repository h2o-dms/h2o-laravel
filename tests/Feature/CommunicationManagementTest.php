<?php

namespace Tests\Feature;

use App\Communications\ConversationManager;
use App\Models\Conversation;
use App\Models\Dealer;
use App\Models\Reminder;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class CommunicationManagementTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
    }

    public function test_reminders_are_scoped_and_assignees_receive_internal_notifications(): void
    {
        Event::fake();
        $dealer = Dealer::factory()->create();
        $creator = User::factory()->forDealer($dealer)->create();
        $assignee = User::factory()->forDealer($dealer)->create();
        $outsider = User::factory()->forDealer(Dealer::factory()->create())->create();

        $this->actingAs($creator)->post(route('app.reminders.store'), [
            'title' => 'Call customer',
            'notes' => 'Discuss the vehicle quote.',
            'user_ids' => [$assignee->getKey()],
            'due_at' => '2026-08-25T09:30',
            'email_notifications' => true,
        ])->assertSessionHasNoErrors();

        $reminder = Reminder::query()->firstOrFail();
        $this->assertTrue($reminder->assignedUsers->contains($assignee));
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $assignee->getKey(),
            'type' => 'reminder.assigned',
        ]);

        $this->actingAs($outsider)->get(route('app.reminders.index'))
            ->assertInertia(fn ($page) => $page->has('reminders', 0));
    }

    public function test_only_creator_can_edit_but_assignee_can_complete_a_reminder(): void
    {
        Event::fake();
        $dealer = Dealer::factory()->create();
        $creator = User::factory()->forDealer($dealer)->create();
        $assignee = User::factory()->forDealer($dealer)->create();
        $reminder = Reminder::query()->create([
            'dealer_id' => $dealer->getKey(), 'created_by_user_id' => $creator->getKey(),
            'title' => 'Prepare handover', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $reminder->assignedUsers()->attach($assignee);

        $this->actingAs($assignee)->put(route('app.reminders.update', $reminder), [
            'title' => 'Changed', 'user_ids' => [$assignee->getKey()],
        ])->assertForbidden();

        $this->actingAs($assignee)->patch(route('app.reminders.complete', $reminder))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('reminders', [
            'id' => $reminder->getKey(),
            'status' => 'completed',
            'completed_by_user_id' => $assignee->getKey(),
        ]);
    }

    public function test_direct_conversation_is_unique_for_a_pair(): void
    {
        Event::fake();
        $dealer = Dealer::factory()->create();
        $first = User::factory()->forDealer($dealer)->create();
        $second = User::factory()->forDealer($dealer)->create();

        $payload = ['type' => 'direct', 'participant_ids' => [$second->getKey()]];
        $firstId = $this->actingAs($first)->postJson(route('app.conversations.store'), $payload)
            ->assertCreated()->json('conversation.id');
        $secondId = $this->actingAs($first)->postJson(route('app.conversations.store'), $payload)
            ->assertCreated()->json('conversation.id');

        $this->assertSame($firstId, $secondId);
        $this->assertSame(1, Conversation::query()->count());
    }

    public function test_only_participants_can_read_and_send_chat_messages(): void
    {
        Event::fake();
        $dealer = Dealer::factory()->create();
        $first = User::factory()->forDealer($dealer)->create();
        $second = User::factory()->forDealer($dealer)->create();
        $nonParticipant = User::factory()->forDealer($dealer)->create();
        $conversation = Conversation::query()->create([
            'title' => 'Direct', 'type' => 'direct', 'direct_key' => collect([$first->id, $second->id])->sort()->implode(':'),
            'dealer_id' => $dealer->id, 'created_by_user_id' => $first->id, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $conversation->participants()->attach([$first->id, $second->id]);

        $this->actingAs($nonParticipant)->getJson(route('app.conversations.messages', $conversation))->assertForbidden();
        $this->actingAs($first)->postJson(route('app.conversation-messages.store', $conversation), [
            'content' => 'Vehicle is ready.',
        ])->assertCreated();
        $this->actingAs($second)->getJson(route('app.conversations.messages', $conversation))
            ->assertOk()->assertJsonPath('messages.0.content', 'Vehicle is ready.');
    }

    public function test_system_conversation_is_read_only_and_uses_no_fake_user(): void
    {
        Event::fake();
        $dealer = Dealer::factory()->create();
        $recipient = User::factory()->forDealer($dealer)->create();

        $message = app(ConversationManager::class)->sendSystem(
            $recipient,
            json_encode(['type' => 'lead', 'id' => 42, 'text' => 'You have been assigned a lead.']),
        );

        $this->assertNull($message->author_id);
        $this->assertSame('system', $message->conversation->type);
        $this->assertTrue($message->conversation->participants->contains($recipient));
        $this->assertDatabaseMissing('conversation_user', ['user_id' => 0]);

        $this->actingAs($recipient)
            ->getJson(route('app.conversations.messages', $message->conversation))
            ->assertOk()
            ->assertJsonPath('messages.0.author.name', 'System');

        $this->actingAs($recipient)
            ->postJson(route('app.conversation-messages.store', $message->conversation), ['content' => 'Reply'])
            ->assertForbidden();
    }

    public function test_due_reminders_create_one_notification_and_queue_email_delivery(): void
    {
        Event::fake();
        Mail::fake();
        $dealer = Dealer::factory()->create();
        $creator = User::factory()->forDealer($dealer)->create();
        $assignee = User::factory()->forDealer($dealer)->create();
        $reminder = Reminder::query()->create([
            'dealer_id' => $dealer->id, 'created_by_user_id' => $creator->id, 'title' => 'Due now',
            'status' => 'active', 'due_at' => now()->subMinute(), 'email_notifications' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $reminder->assignedUsers()->attach($assignee);

        $this->artisan('reminders:process-due')->assertSuccessful();
        $this->artisan('reminders:process-due')->assertSuccessful();

        $this->assertDatabaseCount('user_notifications', 1);
        $this->assertDatabaseCount('reminder_email_deliveries', 1);
    }
}
