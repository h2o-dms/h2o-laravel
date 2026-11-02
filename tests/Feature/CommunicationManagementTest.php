<?php

namespace Tests\Feature;

use App\Communications\ConversationManager;
use App\Jobs\SendReminderDueEmail;
use App\Mail\ConversationMessageMail;
use App\Mail\ReminderAssignedMail;
use App\Models\Conversation;
use App\Models\Dealer;
use App\Models\Reminder;
use App\Models\User;
use Illuminate\Contracts\Mail\Factory;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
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

    public function test_chat_email_is_cancelled_if_read_or_replaced_before_delivery(): void
    {
        Event::fake();
        Mail::fake();
        $dealer = Dealer::factory()->create();
        $author = User::factory()->forDealer($dealer)->create();
        $recipient = User::factory()->forDealer($dealer)->create(['chat_email_notifications' => true]);
        $conversation = app(ConversationManager::class)->create($author, 'direct', [$recipient->id], null);
        $message = $conversation->messages()->create(['author_id' => $author->id, 'content' => 'First', 'type' => 'text', 'created_at' => now('UTC')]);
        $mail = new ConversationMessageMail($message, $recipient);
        self::assertTrue($mail->shouldSend());
        $conversation->participants()->updateExistingPivot($recipient->id, ['last_read_at' => now('UTC')->addSecond()]);
        self::assertFalse($mail->shouldSend());
        $conversation->participants()->updateExistingPivot($recipient->id, ['last_read_at' => null]);
        $conversation->messages()->create(['author_id' => $author->id, 'content' => 'Second', 'type' => 'text', 'created_at' => now('UTC')->addSecond()]);
        self::assertFalse($mail->shouldSend());
        $mail->send(app(Factory::class));
        Mail::assertNothingSent();
    }

    public function test_reminders_are_scoped_and_assignees_receive_internal_notifications(): void
    {
        Event::fake();
        Mail::fake();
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
        Mail::assertQueued(ReminderAssignedMail::class, fn (ReminderAssignedMail $mail): bool => $mail->recipient->is($assignee));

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
        Mail::fake();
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

    public function test_chat_email_is_queued_only_for_inactive_participants_who_opted_in(): void
    {
        Event::fake();
        Mail::fake();
        $dealer = Dealer::factory()->create();
        $author = User::factory()->forDealer($dealer)->create();
        $recipient = User::factory()->forDealer($dealer)->create(['chat_email_notifications' => true]);
        $optedOut = User::factory()->forDealer($dealer)->create(['chat_email_notifications' => false]);
        $recentReader = User::factory()->forDealer($dealer)->create(['chat_email_notifications' => true]);
        $conversation = Conversation::query()->create([
            'title' => 'Sales team', 'type' => 'group', 'dealer_id' => $dealer->id,
            'created_by_user_id' => $author->id, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $conversation->participants()->attach([
            $author->id => ['last_read_at' => now()],
            $recipient->id => ['last_read_at' => now()->subMinutes(4)],
            $optedOut->id => ['last_read_at' => now()->subMinutes(4)],
            $recentReader->id => ['last_read_at' => now()->subMinute()],
        ]);

        app(ConversationManager::class)->send($conversation, $author, 'Vehicle is ready.', null);

        Mail::assertQueued(ConversationMessageMail::class, 1);
        Mail::assertQueued(ConversationMessageMail::class, fn (ConversationMessageMail $mail): bool => $mail->recipient->is($recipient));
        Mail::assertNotQueued(ConversationMessageMail::class, fn (ConversationMessageMail $mail): bool => $mail->recipient->is($optedOut) || $mail->recipient->is($recentReader));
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

    public function test_due_reminder_has_one_job_while_the_queue_is_waiting(): void
    {
        Event::fake();
        Mail::fake();
        Queue::fake();
        $dealer = Dealer::factory()->create();
        $user = User::factory()->forDealer($dealer)->create();
        $reminder = Reminder::query()->create([
            'dealer_id' => $dealer->id, 'created_by_user_id' => $user->id, 'title' => 'Waiting reminder',
            'status' => 'active', 'due_at' => now()->subMinute(), 'email_notifications' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $reminder->assignedUsers()->attach($user);
        $this->artisan('reminders:process-due')->assertSuccessful();
        Queue::assertPushed(SendReminderDueEmail::class, 1);
        $this->artisan('reminders:process-due')->assertSuccessful();
        $this->artisan('reminders:process-due')->assertSuccessful();
        Queue::assertPushed(SendReminderDueEmail::class, 1);
        Mail::assertNothingSent();
    }
}
