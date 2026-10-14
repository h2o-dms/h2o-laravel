<?php

namespace Tests\Feature;

use App\Mail\CustomerCorrespondenceMail;
use App\Mail\EmailMessage;
use App\Models\Contact;
use App\Models\Dealer;
use App\Models\EmailTemplate;
use App\Models\JobCard;
use App\Models\OutboundEmail;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesJobCardWorkflowSchema;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

final class EmailCompositionTest extends TestCase
{
    use CreatesJobCardWorkflowSchema, CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
        $this->createWorkflowSchema();
        config(['mail.default' => 'array', 'mail.from.address' => 'system@example.test']);
    }

    private function payload(): array
    {
        return ['to' => 'customer@example.test', 'reply_to' => 'dealer@example.test', 'cc' => '', 'subject' => 'Your booking',
            'content' => '<p>Hello <strong>customer</strong>.</p><ul><li>Bring your keys</li></ul><p><a href="https://example.test/terms">Terms</a></p>',
            'request_uuid' => (string) Str::uuid()];
    }

    private function correspondence(): array
    {
        $dealer = Dealer::factory()->create();
        $actor = User::factory()->forDealer($dealer)->create(['type' => 'administrator', 'permissions' => 'administrator']);
        $contact = Contact::factory()->forDealer($dealer)->create();
        $this->actingAs($actor);

        return [$dealer, route('app.correspondence.send', ['contact', $contact->id]), $contact];
    }

    public function test_correspondence_delivers_formatted_html_plain_text_and_multiple_attachments_and_records_history(): void
    {
        [$dealer, $url, $contact] = $this->correspondence();
        $payload = [...$this->payload(), 'attachments' => [UploadedFile::fake()->createWithContent('notes.txt', 'Booking notes'), UploadedFile::fake()->createWithContent('terms.pdf', "%PDF-1.4\nTerms")]];
        $payload['content'] .= '<script>alert(1)</script><img src=x onerror="alert(2)"><a href="javascript:alert(3)">Unsafe</a>';
        $this->post($url, $payload)->assertSessionHasNoErrors();
        $message = Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $this->assertStringContainsString('<strong>customer</strong>', $message->getHtmlBody());
        $this->assertStringContainsString('<ul><li>Bring your keys</li></ul>', $message->getHtmlBody());
        $this->assertStringContainsString('https://example.test/terms', $message->getHtmlBody());
        $this->assertStringNotContainsString('<script', $message->getHtmlBody());
        $this->assertStringNotContainsString('onerror', $message->getHtmlBody());
        $this->assertStringNotContainsString('javascript:', $message->getHtmlBody());
        $this->assertStringContainsString('Hello customer.', $message->getTextBody());
        $this->assertStringNotContainsString('<strong>', $message->getTextBody());
        $this->assertSame(['notes.txt', 'terms.pdf'], array_map(fn ($file) => $file->getFilename(), $message->getAttachments()));
        $this->assertSame('Booking notes', base64_decode($message->getAttachments()[0]->bodyToString()));
        $history = OutboundEmail::query()->sole();
        $this->assertSame('sent', $history->status);
        $this->assertSame($dealer->id, $history->dealer_id);
        $this->assertSame(['notes.txt', 'terms.pdf'], array_column($history->uploaded_attachments, 'name'));
        $this->get(route('app.correspondence.show', ['contact', $contact->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('history.data.0.attachments', ['notes.txt', 'terms.pdf'])->where('history.data.0.content', $history->content));
    }

    public function test_attachment_contents_are_part_of_duplicate_send_detection(): void
    {
        [, $url] = $this->correspondence();
        $payload = $this->payload();
        foreach (range(1, 2) as $attempt) {
            $this->post($url, [...$payload, 'attachments' => [UploadedFile::fake()->createWithContent('notes.txt', 'Original notes')]])->assertSessionHasNoErrors();
        }
        $this->post($url, [...$payload, 'attachments' => [UploadedFile::fake()->createWithContent('notes.txt', 'Different notes')]])->assertSessionHasErrors('request_uuid');
        $this->assertSame(1, OutboundEmail::query()->count());
        $this->assertCount(1, Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_empty_rich_text_invalid_files_count_and_combined_size_are_rejected_before_sending(): void
    {
        Mail::fake();
        [, $url] = $this->correspondence();
        $this->post($url, [...$this->payload(), 'content' => '<p><br></p>'])->assertSessionHasErrors('content');
        $this->post($url, [...$this->payload(), 'attachments' => [UploadedFile::fake()->createWithContent('unsafe.php', '<?php echo 1;')]])->assertSessionHasErrors('attachments.0');
        $this->post($url, [...$this->payload(), 'attachments' => array_map(fn ($n) => UploadedFile::fake()->createWithContent("notes-{$n}.txt", 'Notes'), range(1, 11))])->assertSessionHasErrors('attachments');
        $this->post($url, [...$this->payload(), 'attachments' => [UploadedFile::fake()->create('large-a.txt', 6000, 'text/plain'), UploadedFile::fake()->create('large-b.txt', 6000, 'text/plain')]])->assertSessionHasErrors('attachments');
        $this->assertSame(0, OutboundEmail::query()->count());
        Mail::assertNothingSent();
    }

    public function test_estimate_delivers_rich_intro_and_attachments_with_the_job_details_in_both_bodies(): void
    {
        $dealer = Dealer::factory()->create(['name' => 'Example & Motors']);
        $actor = User::factory()->forDealer($dealer)->create(['type' => 'service advisor', 'permissions' => 'service advisor']);
        $job = JobCard::query()->create(['dealer_id' => $dealer->id, 'number' => 12, 'registration' => '26-D-123']);
        $this->actingAs($actor)->post(route('app.job-cards.email-estimate', $job), [
            'recipient' => 'customer@example.test', 'subject' => 'Your estimate', 'message' => '<p>Please <em>review</em> this estimate.</p>',
            'attachments' => [UploadedFile::fake()->createWithContent('inspection.txt', 'Inspection notes')],
        ])->assertSessionHasNoErrors();
        $message = Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $this->assertStringContainsString('<em>review</em>', $message->getHtmlBody());
        $this->assertStringContainsString('Repair estimate #12', $message->getHtmlBody());
        $this->assertStringContainsString('26-D-123', $message->getTextBody());
        $this->assertStringContainsString('Estimate total:', $message->getTextBody());
        $this->assertStringNotContainsString('<em>', $message->getTextBody());
        $this->assertStringContainsString('Example & Motors', $message->getTextBody());
        $this->assertSame('inspection.txt', $message->getAttachments()[0]->getFilename());
        $this->assertSame('Inspection notes', base64_decode($message->getAttachments()[0]->bodyToString()));
    }

    public function test_generated_invoice_pdf_and_uploaded_files_are_both_in_the_mime_message(): void
    {
        $file = UploadedFile::fake()->createWithContent('notes.txt', 'Invoice notes');
        Mail::to('customer@example.test')->send(new CustomerCorrespondenceMail(
            new Address('system@example.test', 'Dealer'), 'Invoice', '<p>Your <strong>invoice</strong>.</p>', 'dealer@example.test',
            '%PDF-1.4 generated invoice', [$file],
        ));
        $message = Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $attachments = collect($message->getAttachments())->keyBy(fn ($file) => $file->getFilename());
        $this->assertSame(['invoice.pdf', 'notes.txt'], $attachments->keys()->sort()->values()->all());
        $this->assertStringStartsWith('%PDF-', base64_decode($attachments['invoice.pdf']->bodyToString()));
        $this->assertSame('Invoice notes', base64_decode($attachments['notes.txt']->bodyToString()));
    }

    public function test_template_and_legacy_history_are_sanitized_before_being_shown_in_the_browser(): void
    {
        [$dealer, , $contact] = $this->correspondence();
        EmailTemplate::query()->create(['dealer_id' => $dealer->id, 'name' => 'Booking', 'status' => 'active', 'subject' => 'Booking', 'content' => '<p><strong>Welcome</strong></p><script>alert(1)</script>']);
        OutboundEmail::query()->create(['dealer_id' => $dealer->id, 'person_type' => 'contact', 'person' => $contact->id, 'to' => 'customer@example.test', 'to_name' => 'Customer', 'subject' => 'Legacy', 'unique' => (string) Str::uuid(), 'content' => '<p>History</p><svg onload="alert(1)"></svg>']);
        $this->get(route('app.correspondence.show', ['contact', $contact->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('templates.0.content', '<p><strong>Welcome</strong></p>')->where('history.data.0.content', '<p>History</p>')->where('history.data.0.attachments', []));
        $this->assertSame("Line one\nLine two & more", EmailMessage::plainText(EmailMessage::html("Line one\nLine two & more")));
    }
}
