<?php

namespace Tests\Feature;

use App\Leads\InboundEmail\ImapAccount;
use App\Leads\InboundEmail\InboundEmailMessage;
use App\Leads\InboundEmail\LeadMailboxClient;
use App\Mail\UnassignedInboundLeadMail;
use App\Models\Conversation;
use App\Models\Dealer;
use App\Models\Integration;
use App\Models\Lead;
use App\Models\LeadEmail;
use App\Models\User;
use Closure;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class InboundLeadEmailImportTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
    }

    public function test_administrator_can_save_and_test_an_encrypted_dealer_inbox(): void
    {
        $dealer = Dealer::factory()->create();
        $administrator = User::factory()->forDealer($dealer)->create([
            'permissions' => 'administrator',
            'type' => 'administrator',
        ]);
        $mailbox = new FakeLeadMailboxClient;
        $this->app->instance(LeadMailboxClient::class, $mailbox);

        $this->actingAs($administrator)->put(route('app.integrations.imap.update'), [
            'status' => 'active',
            'host' => 'imap.example.ie',
            'port' => 993,
            'mailbox' => 'INBOX',
            'username' => 'leads@example.ie',
            'password' => 'inbox-secret',
        ])->assertSessionHasNoErrors();

        $stored = Integration::query()
            ->where('dealer_id', $dealer->id)
            ->where('name', 'intImapPassword')
            ->value('value');

        self::assertStringStartsWith('encrypted:', $stored);
        self::assertSame('inbox-secret', Crypt::decryptString(substr($stored, 10)));

        $this->actingAs($administrator)
            ->post(route('app.integrations.imap.test'))
            ->assertSessionHas('status', 'IMAP connection successful.');

        self::assertSame([$dealer->id], $mailbox->testedDealerIds);
    }

    public function test_command_imports_a_lead_once_and_alerts_managers_when_unassigned(): void
    {
        Mail::fake();
        $dealer = Dealer::factory()->create();
        $manager = User::factory()->forDealer($dealer)->create([
            'permissions' => 'sales manager',
            'type' => 'sales manager',
        ]);
        $this->imapSettings($dealer);

        $message = new InboundEmailMessage(
            messageId: '<lead-123@example.ie>',
            from: 'leads@donedeal.ie',
            replyTo: 'customer@example.ie',
            subject: 'DoneDeal customer enquired on a vehicle',
            textBody: "Full Name: Aoife Murphy\nPhone: 0871112222\n261-D-1234\ninterested in: Is this available?",
            htmlBody: '',
        );
        $mailbox = new FakeLeadMailboxClient([$message, $message]);
        $this->app->instance(LeadMailboxClient::class, $mailbox);

        $this->artisan('leads:import-emails', ['--dealer' => $dealer->id])->assertSuccessful();

        $lead = Lead::query()->sole();
        self::assertSame('donedeal', $lead->source);
        self::assertSame('customer@example.ie', $lead->email);
        self::assertNull($lead->salesperson_id);
        self::assertSame('processed', LeadEmail::query()->sole()->status);
        $this->assertDatabaseCount('lead_emails', 1);
        $this->assertDatabaseHas('notes', ['notable_type' => 'lead', 'notable_id' => $lead->id, 'author_name' => 'System']);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $manager->id, 'type' => 'lead.imported']);
        self::assertSame('system', Conversation::query()->sole()->type);
        Mail::assertQueued(UnassignedInboundLeadMail::class);
    }

    public function test_a_second_enquiry_alerts_the_existing_owner_once(): void
    {
        Mail::fake();
        $dealer = Dealer::factory()->create();
        $owner = User::factory()->forDealer($dealer)->create(['type' => 'sales executive', 'permissions' => 'sales executive']);
        $this->imapSettings($dealer);
        $messages = fn ($id) => new InboundEmailMessage(
            messageId: $id,
            from: 'leads@donedeal.ie',
            replyTo: 'customer@example.ie',
            subject: 'DoneDeal customer enquired on a vehicle',
            textBody: "Full Name: Aoife Murphy\nPhone: 0871112222\ninterested in: Is this available?",
            htmlBody: '',
        );
        $this->app->instance(LeadMailboxClient::class, new FakeLeadMailboxClient([$messages('first')]));
        $this->artisan('leads:import-emails', ['--dealer' => $dealer->id])->assertSuccessful();
        Lead::query()->sole()->update(['salesperson_id' => $owner->id]);
        $second = $messages('second');
        $this->app->instance(LeadMailboxClient::class, new FakeLeadMailboxClient([$second, $second]));
        $this->artisan('leads:import-emails', ['--dealer' => $dealer->id])->assertSuccessful();

        $this->assertDatabaseCount('leads', 1);
        $this->assertDatabaseCount('lead_emails', 2);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $owner->id, 'type' => 'lead.enquiry']);
        self::assertSame(1, DB::table('user_notifications')->where('type', 'lead.enquiry')->count());
        Mail::assertQueued(UnassignedInboundLeadMail::class, fn ($mail) => $mail->hasTo($owner->email) && $mail->heading === 'New enquiry on lead');
    }

    public function test_command_records_old_and_unrelated_messages_without_creating_leads(): void
    {
        $dealer = Dealer::factory()->create();
        $this->imapSettings($dealer);
        $messages = [
            new InboundEmailMessage(
                messageId: '<newsletter@example.ie>',
                from: 'news@donedeal.ie',
                replyTo: 'customer@example.ie',
                subject: 'DoneDeal weekly stock digest',
                textBody: "Full Name: Aoife Murphy\nPhone: 0871112222",
                htmlBody: '',
                receivedAt: CarbonImmutable::now('UTC'),
            ),
            new InboundEmailMessage(
                messageId: '<old-lead@example.ie>',
                from: 'leads@donedeal.ie',
                replyTo: 'customer@example.ie',
                subject: 'DoneDeal customer enquired on a vehicle',
                textBody: "Full Name: Aoife Murphy\nPhone: 0871112222",
                htmlBody: '',
                receivedAt: CarbonImmutable::now('UTC')->subDays(8),
            ),
        ];
        $this->app->instance(LeadMailboxClient::class, new FakeLeadMailboxClient($messages));

        $this->artisan('leads:import-emails', ['--dealer' => $dealer->id])->assertSuccessful();

        self::assertSame(0, Lead::query()->count());
        self::assertSame(2, LeadEmail::query()->where('status', 'ignored')->count());
        self::assertSame(
            ['Message is older than seven days.', 'Message subject is not a recognised lead enquiry.'],
            LeadEmail::query()->orderBy('failure_reason')->pluck('failure_reason')->all(),
        );
    }

    private function imapSettings(Dealer $dealer): void
    {
        foreach ([
            'intImapStatus' => 'active',
            'intImapHost' => 'imap.example.ie',
            'intImapPort' => '993',
            'intImapMailbox' => 'INBOX',
            'intImapUsername' => 'leads@example.ie',
            'intImapPassword' => 'encrypted:'.Crypt::encryptString('secret'),
        ] as $name => $value) {
            Integration::query()->create(['dealer_id' => $dealer->id, 'name' => $name, 'value' => $value]);
        }
    }
}

final class FakeLeadMailboxClient implements LeadMailboxClient
{
    /** @var array<int, int> */
    public array $testedDealerIds = [];

    /** @param array<int, InboundEmailMessage> $messages */
    public function __construct(private readonly array $messages = []) {}

    public function test(ImapAccount $account): void
    {
        $this->testedDealerIds[] = $account->dealerId;
    }

    public function consume(ImapAccount $account, Closure $handler, int $limit = 100): int
    {
        $processed = 0;
        foreach (array_slice($this->messages, 0, $limit) as $message) {
            if ($handler($message)) {
                $processed++;
            }
        }

        return $processed;
    }
}
