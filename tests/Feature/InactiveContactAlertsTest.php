<?php

namespace Tests\Feature;

use App\Contacts\ContactActivity;
use App\Events\UserNotificationCreated;
use App\Models\AutomationScheduledAction;
use App\Models\Contact;
use App\Models\Dealer;
use App\Models\JobCard;
use App\Models\JobCardActivity;
use App\Models\Lead;
use App\Models\LeadEmail;
use App\Models\OutboundEmail;
use App\Models\ScheduleEntry;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

final class InactiveContactAlertsTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
        $this->createTestSchedules();
        config()->set('h2o.display_timezone', 'Europe/Dublin');
        $this->travelTo(now('Europe/Dublin')->setDate(2026, 11, 12)->setTime(8, 0));
    }

    public function test_only_active_customers_without_recent_activity_require_review(): void
    {
        $dealer = Dealer::factory()->create();
        $other = Dealer::factory()->create();
        $actor = User::factory()->forDealer($dealer)->create(['permissions' => 'sales manager']);
        $inactive = $this->contact($dealer);
        $emailed = $this->contact($dealer, ['alt_email' => 'Alt@Example.test']);
        $booking = $this->contact($dealer);
        $enquiry = $this->contact($dealer);
        $estimate = $this->contact($dealer);
        $reminder = $this->contact($dealer);
        $mailshot = $this->contact($dealer, ['last_mailshot_on' => '2026-08-13']);
        $this->contact($dealer, ['created_date' => '2026-10-01']);
        $this->contact($dealer, ['type' => 'supplier']);
        $this->contact($dealer, ['status' => 'archived']);
        $this->contact($other);

        $this->sentEmail($dealer, 'alt@example.test');
        $this->sentEmail($other, $inactive->email);
        $this->sentEmail($dealer, $inactive->email, 'error');
        $this->sentEmail($dealer, $inactive->email, date: '2026-08-11 23:00:00');
        $job = JobCard::create(['dealer_id' => $dealer->id, 'contact_id' => $booking->id, 'created_date' => '2026-07-01']);
        ScheduleEntry::create([
            'dealer_id' => $dealer->id, 'job_id' => $job->id, 'user_id' => $actor->id,
            'created_date' => '2026-10-01', 'start' => '2026-11-15', 'length' => 60,
        ]);
        $lead = Lead::create(['dealer_id' => $dealer->id, 'email' => $enquiry->email, 'created_date' => '2026-07-01']);
        LeadEmail::create(['dealer_id' => $dealer->id, 'lead_id' => $lead->id, 'status' => 'processed', 'received_at' => '2026-10-01']);
        Lead::create(['dealer_id' => $other->id, 'email' => $inactive->email, 'created_date' => '2026-11-01']);
        JobCardActivity::create([
            'dealer_id' => $dealer->id, 'job_card_id' => $job->id, 'actor_name_snapshot' => 'Service advisor',
            'action' => 'estimate_emailed', 'category' => 'communication', 'summary' => 'Repair estimate emailed',
            'changes' => [['field' => 'Recipient', 'before' => null, 'after' => $estimate->email]], 'created_at' => '2026-10-01',
        ]);
        $oldJob = JobCard::create(['dealer_id' => $dealer->id, 'contact_id' => $reminder->id, 'created_date' => '2026-07-01']);
        $oldBooking = ScheduleEntry::create([
            'dealer_id' => $dealer->id, 'job_id' => $oldJob->id, 'user_id' => $actor->id,
            'created_date' => '2026-07-01', 'start' => '2026-10-01', 'length' => 60,
        ]);
        AutomationScheduledAction::create([
            'dealer_id' => $dealer->id, 'automation_id' => 1, 'action' => 'send_email', 'status' => 'sent',
            'subject_type' => 'schedule', 'subject_id' => $oldBooking->id, 'dedupe_key' => 'test-reminder',
            'payload' => [], 'due_at' => '2026-10-01', 'executed_at' => '2026-10-01',
        ]);

        $this->actingAs($actor)->get(route('app.contacts.index', ['inactivity' => 'review']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('contacts.data', 1)->where('contacts.data.0.id', $inactive->id));
        $this->get(route('app.contacts.show', $inactive))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('contact_review_required', true));
        $this->get(route('app.correspondence.show', ['contact', $inactive->id]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('contact_review_required', true));
        $this->get(route('app.contacts.show', $mailshot))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('contact_review_required', false));
    }

    public function test_alert_is_daily_and_recording_a_mailshot_clears_live_review(): void
    {
        Event::fake([UserNotificationCreated::class]);
        $dealer = Dealer::factory()->create();
        $other = Dealer::factory()->create();
        $actor = User::factory()->forDealer($dealer)->create(['permissions' => 'service advisor']);
        $technician = User::factory()->forDealer($dealer)->create(['permissions' => 'technician', 'type' => 'technician']);
        $otherActor = User::factory()->forDealer($other)->create(['permissions' => 'sales manager']);
        $contact = $this->contact($dealer);
        $url = route('app.contacts.mailshot.store', $contact);

        $this->artisan('contacts:notify-inactive')->assertSuccessful();
        $this->artisan('contacts:notify-inactive')->assertSuccessful();
        $notification = UserNotification::query()->sole();
        $this->assertSame($actor->id, $notification->user_id);
        $this->assertSame('/app/contacts?inactivity=review', $notification->link);
        $this->assertSame(['count' => 1], $notification->data);
        Event::assertDispatchedTimes(UserNotificationCreated::class, 1);

        $this->actingAs($otherActor)->post($url, ['sent_on' => '2026-11-11'])->assertNotFound();
        $this->actingAs($technician)->post($url, ['sent_on' => '2026-11-11'])->assertForbidden();
        $this->actingAs($actor)->post($url, ['sent_on' => '2026-11-13'])->assertSessionHasErrors('sent_on');
        $this->post($url, ['sent_on' => '2026-11-11'])->assertSessionHasNoErrors();
        $this->post($url, ['sent_on' => '2026-08-01'])->assertSessionHasNoErrors();
        $this->get(route('app.contacts.show', $contact))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('contact_review_required', false)->where('last_mailshot_on', '2026-11-11'));

        $this->travel(1)->day();
        $this->artisan('contacts:notify-inactive')->assertSuccessful();
        $this->assertDatabaseCount('user_notifications', 1);
    }

    public function test_recording_customer_email_activity_uses_recipient_and_dealer(): void
    {
        $dealer = Dealer::factory()->create();
        $other = Dealer::factory()->create();
        $contact = $this->contact($dealer, ['alt_email' => 'alt@example.test']);
        $foreign = $this->contact($other, ['alt_email' => 'alt@example.test']);
        $activity = app(ContactActivity::class);
        $activity->recordEmail($dealer->id, ' Alt@Example.test ');

        $this->assertNotNull($contact->fresh()->last_customer_email_at);
        $this->assertNull($foreign->fresh()->last_customer_email_at);
        $this->assertFalse($activity->requiringReview($activity->customers($dealer->id), $dealer->id)->exists());
    }

    private function contact(Dealer $dealer, array $attributes = []): Contact
    {
        return Contact::factory()->forDealer($dealer)->create($attributes + ['created_date' => '2026-07-01']);
    }

    private function sentEmail(Dealer $dealer, string $to, string $status = 'sent', string $date = '2026-10-01'): void
    {
        OutboundEmail::create(['dealer_id' => $dealer->id, 'person_type' => 'contact', 'to' => $to, 'to_name' => 'Customer',
            'subject' => 'Correspondence', 'content' => 'Test', 'status' => $status, 'sent_at' => $date, 'unique' => (string) Str::uuid()]);
    }
}
