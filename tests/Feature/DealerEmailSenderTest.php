<?php

namespace Tests\Feature;

use App\Leads\InboundEmail\ParsedInboundLead;
use App\Leads\LeadSource;
use App\Mail\AutomationTemplateMail;
use App\Mail\ConversationMessageMail;
use App\Mail\DealerMailSender;
use App\Mail\JobCardEstimateMail;
use App\Mail\ReminderAssignedMail;
use App\Mail\ReminderDueMail;
use App\Mail\UnassignedInboundLeadMail;
use App\Models\AutomationScheduledAction;
use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\Dealer;
use App\Models\EmailTemplate;
use App\Models\JobCard;
use App\Models\Lead;
use App\Models\Reminder;
use App\Models\ScheduleEntry;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesJobCardWorkflowSchema;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

final class DealerEmailSenderTest extends TestCase
{
    use CreatesJobCardWorkflowSchema, CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
        $this->createWorkflowSchema();
        config(['mail.default' => 'array', 'mail.from.address' => 'system@example.test', 'mail.from.name' => 'H2O System']);
    }

    public static function senderModes(): array
    {
        return [
            'dealer' => ['dealer', 'Example Motors'],
            'user' => ['user', 'Nora Kelly'],
            'combined' => ['user_dealer', 'Nora Kelly — Example Motors'],
        ];
    }

    #[DataProvider('senderModes')]
    public function test_correspondence_preview_and_actual_headers_use_the_sending_user_and_keep_the_central_address(string $mode, string $name): void
    {
        $dealer = Dealer::factory()->create(['name' => 'Example Motors', 'email_sender_mode' => $mode]);
        $actor = User::factory()->forDealer($dealer)->create(['name' => 'Nora Kelly', 'type' => 'administrator', 'permissions' => 'administrator']);
        $recipient = User::factory()->forDealer($dealer)->create(['name' => 'Recipient User']);

        $this->actingAs($actor)->get(route('app.correspondence.show', ['user', $recipient->id]))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('sender.name', $name)->where('sender.address', 'system@example.test'));
        $this->post(route('app.correspondence.send', ['user', $recipient->id]), [
            'to' => $recipient->email, 'reply_to' => 'reply@example.test', 'cc' => '',
            'subject' => 'Booking update', 'content' => 'Your booking is ready.', 'request_uuid' => (string) Str::uuid(),
        ])->assertSessionHasNoErrors();

        $message = Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $this->assertSame('system@example.test', $message->getFrom()[0]->getAddress());
        $this->assertSame($name, $message->getFrom()[0]->getName());
        $this->assertSame('reply@example.test', $message->getReplyTo()[0]->getAddress());
    }

    public function test_manual_estimate_uses_the_actor_name_and_preserves_dealer_reply_to(): void
    {
        Mail::fake();
        $dealer = Dealer::factory()->create(['name' => 'Example Motors', 'email_sender_mode' => 'user', 'reply_to_email' => 'service@example.test']);
        $actor = User::factory()->forDealer($dealer)->create(['name' => 'Nora Kelly', 'type' => 'service advisor', 'permissions' => 'service advisor']);
        $job = JobCard::query()->create(['dealer_id' => $dealer->id, 'number' => 12]);

        $this->actingAs($actor)->post(route('app.job-cards.email-estimate', $job), [
            'recipient' => 'customer@example.test', 'subject' => 'Your estimate', 'message' => 'Please review.',
        ])->assertSessionHasNoErrors();

        Mail::assertSent(JobCardEstimateMail::class, function (JobCardEstimateMail $mail): bool {
            $envelope = $mail->envelope();

            return $envelope->from->name === 'Nora Kelly'
                && $envelope->from->address === 'system@example.test'
                && $envelope->replyTo[0]->address === 'service@example.test';
        });
    }

    public function test_missing_or_foreign_senders_and_invalid_modes_fall_back_without_changing_global_mail_settings(): void
    {
        $dealer = Dealer::factory()->create(['name' => " Example\r\n Motors ", 'email_sender_mode' => 'user_dealer']);
        $foreign = User::factory()->forDealer(Dealer::factory()->create())->create(['name' => 'Foreign User']);
        $blank = User::factory()->forDealer($dealer)->create(['name' => '  ']);
        $senders = app(DealerMailSender::class);
        foreach ([null, $foreign, $blank] as $actor) {
            $this->assertSame('Example Motors', $senders->address($dealer, $actor)->name);
        }
        $dealer->email_sender_mode = 'invalid';
        $blank->name = 'Nora Kelly';
        $this->assertSame('Example Motors', $senders->address($dealer, $blank)->name);
        $dealer->name = '';
        $this->assertSame('H2O System', $senders->address($dealer)->name);
        $this->assertSame('H2O System', config('mail.from.name'));
        $this->assertSame('system@example.test', config('mail.from.address'));
    }

    public function test_notifications_and_queued_reminders_use_the_dealer_instead_of_the_recipient_or_logged_in_user(): void
    {
        $dealer = Dealer::factory()->create(['name' => 'Example Motors', 'email_sender_mode' => 'user']);
        $recipient = User::factory()->forDealer($dealer)->create(['name' => 'Recipient User']);
        $this->actingAs(User::factory()->forDealer(Dealer::factory()->create())->create(['name' => 'Unrelated User']));
        $reminder = Reminder::query()->create(['dealer_id' => $dealer->id, 'created_by_user_id' => $recipient->id, 'title' => 'Call customer']);
        $conversation = (new Conversation)->setRelation('dealer', $dealer);
        $message = (new ConversationMessage)->setRelation('conversation', $conversation)->setRelation('author', $recipient);
        $details = new ParsedInboundLead(LeadSource::Email, 'Customer', 'Name', 'customer@example.test', '', '', '', '', '');
        $mails = [
            unserialize(serialize(new ReminderAssignedMail($reminder, $recipient))),
            unserialize(serialize(new ReminderDueMail($reminder, $recipient))),
            new ConversationMessageMail($message, $recipient),
            new AutomationTemplateMail($dealer, 'Your booking', 'Booking reminder'),
            new UnassignedInboundLeadMail($dealer, new Lead, $details),
        ];
        foreach ($mails as $mail) {
            $this->assertSame('Example Motors', $mail->envelope()->from->name);
            $this->assertSame('system@example.test', $mail->envelope()->from->address);
        }
    }

    public function test_automation_command_sends_for_multiple_dealers_without_leaking_the_sender_name(): void
    {
        Mail::fake();
        foreach (['First Motors', 'Second Motors'] as $name) {
            $dealer = Dealer::factory()->create(['name' => $name, 'email_sender_mode' => 'user_dealer']);
            $user = User::factory()->forDealer($dealer)->create();
            $job = JobCard::query()->create(['dealer_id' => $dealer->id, 'contact_email' => 'customer@example.test']);
            $entry = ScheduleEntry::query()->create(['dealer_id' => $dealer->id, 'job_id' => $job->id, 'user_id' => $user->id, 'created_date' => now(), 'start' => now(), 'length' => 60]);
            $template = EmailTemplate::query()->create(['dealer_id' => $dealer->id, 'name' => 'Booking', 'subject' => '[DEALER] booking', 'content' => 'Your booking']);
            AutomationScheduledAction::query()->create([
                'dealer_id' => $dealer->id, 'automation_id' => 1, 'action' => 'send_email', 'dedupe_key' => (string) Str::uuid(), 'due_at' => now()->subMinute(),
                'payload' => ['schedule_entry_id' => $entry->id, 'job_card_id' => $job->id, 'email_template_id' => $template->id],
            ]);
        }
        $this->artisan('automations:process-due')->assertSuccessful();
        Mail::assertSent(AutomationTemplateMail::class, 2);
        foreach (['First Motors', 'Second Motors'] as $name) {
            Mail::assertSent(AutomationTemplateMail::class, fn ($mail) => $mail->envelope()->from->name === $name);
        }
        $this->assertSame(2, AutomationScheduledAction::query()->where('status', 'sent')->count());
        $this->assertSame('H2O System', config('mail.from.name'));
    }
}
