<?php

namespace Tests\Feature;

use App\Contacts\ContactData;
use App\Contacts\SaleDepositData;
use App\Documents\InvoiceData;
use App\Http\Middleware\HandleInertiaRequests;
use App\Mail\CustomerCorrespondenceMail;
use App\Models\Contact;
use App\Models\ContactDeposit;
use App\Models\Dealer;
use App\Models\FinancialDocument;
use App\Models\Lead;
use App\Models\Link;
use App\Models\OutboundEmail;
use App\Models\Sale;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class ClientsSalesWorkflowTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
        $this->createTestSchedules();
    }

    private function user(Dealer $dealer, string $role = 'accounts'): User
    {
        return User::factory()->forDealer($dealer)->create(['type' => $role, 'permissions' => $role]);
    }

    private function document(Dealer $dealer, ?Contact $contact = null, string $type = 'invoice'): FinancialDocument
    {
        return FinancialDocument::query()->create(['dealer_id' => $dealer->id, 'family' => $type === 'credit_note' ? 'credit_note' : 'invoice',
            'document_type' => $type, 'direction' => 'receivable', 'number' => 12, 'status' => 'posted', 'document_date' => '2026-10-01',
            'counterparty_id' => $contact?->id, 'counterparty_name_snapshot' => 'Original customer', 'counterparty_email_snapshot' => 'original@example.test',
            'counterparty_address_snapshot' => ['line_1' => 'Original address'], 'currency' => 'EUR', 'net_total' => '100.00', 'vat_total' => '23.00', 'gross_total' => '123.00', 'source_type' => 'vehicle_sale', 'source_id' => random_int(1000, 999999)]);
    }

    public function test_merge_moves_related_records_preserves_invoice_snapshots_and_prevents_restoring_source(): void
    {
        $dealer = Dealer::factory()->create();
        $xeroId = (string) Str::uuid();
        $source = Contact::factory()->forDealer($dealer)->create(['mobile' => '0871234567', 'xero_id' => $xeroId]);
        $target = Contact::factory()->forDealer($dealer)->create(['mobile' => null, 'gdpr' => ['email' => 'no'], 'xero_id' => null]);
        $document = $this->document($dealer, $source);
        $lead = Lead::query()->create(['dealer_id' => $dealer->id, 'customer_id' => $source->id, 'status' => 'active']);
        $link = Link::query()->create(['dealer_id' => $dealer->id, 'contact_id' => $source->id, 'registration' => '162D1234', 'status' => 'active']);
        $this->actingAs($this->user($dealer))->post(route('app.contacts.merge', $source), ['target_id' => $target->id])->assertRedirectToRoute('app.contacts.show', $target);
        self::assertEquals($target->id, $document->refresh()->counterparty_id);
        self::assertSame('Original customer', $document->counterparty_name_snapshot);
        self::assertSame('123.00', $document->gross_total);
        self::assertEquals($target->id, $lead->refresh()->customer_id);
        self::assertEquals($target->id, $link->refresh()->contact_id);
        self::assertSame('0871234567', $target->refresh()->mobile);
        self::assertSame($xeroId, $target->xero_id);
        self::assertNull($source->refresh()->xero_id);
        self::assertSame('no', $target->gdpr['email']);
        self::assertSame('archived', $source->refresh()->status);
        $this->actingAs($this->user($dealer, 'administrator'))->patch(route('app.contacts.restore', $source))->assertForbidden();
        $this->get(route('app.contacts.show', $target))->assertOk()->assertInertia(fn (Assert $page) => $page->has('workspace.notes.data', 1)->has('workspace.links.data', 1));
    }

    public function test_merge_rejects_foreign_dealer_and_non_manager(): void
    {
        $dealer = Dealer::factory()->create();
        $source = Contact::factory()->forDealer($dealer)->create(['xero_id' => 'first']);
        $target = Contact::factory()->forDealer($dealer)->create(['xero_id' => 'second']);
        $other = Contact::factory()->forDealer(Dealer::factory()->create())->create();
        $this->actingAs($this->user($dealer))->post(route('app.contacts.merge', $source), ['target_id' => $other->id])->assertNotFound();
        $this->actingAs($this->user($dealer, 'sales executive'))->post(route('app.contacts.merge', $source), ['target_id' => $target->id])->assertForbidden();
        self::assertSame('active', $source->refresh()->status);
    }

    public function test_merge_keeps_selected_contact_and_its_xero_id_when_both_ids_differ(): void
    {
        $dealer = Dealer::factory()->create();
        $sourceId = (string) Str::uuid();
        $targetId = (string) Str::uuid();
        $source = Contact::factory()->forDealer($dealer)->create(['xero_id' => $sourceId]);
        $target = Contact::factory()->forDealer($dealer)->create(['xero_id' => $targetId]);
        $document = $this->document($dealer, $source);
        $this->actingAs($this->user($dealer))
            ->withHeaders([
                'X-Inertia' => 'true',
                'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
            ])
            ->post(route('app.contacts.merge', $source), ['target_id' => $target->id])
            ->assertSessionHasNoErrors()
            ->assertRedirectToRoute('app.contacts.show', $target);

        self::assertSame('active', $target->refresh()->status);
        self::assertSame($targetId, $target->xero_id);
        self::assertSame('archived', $source->refresh()->status);
        self::assertEquals($target->id, $source->merged_into_contact_id);
        self::assertNull($source->xero_id);
        self::assertEquals($target->id, $document->refresh()->counterparty_id);
        self::assertSame('Original customer', $document->counterparty_name_snapshot);
        self::assertSame('123.00', $document->gross_total);
        $audit = $target->notes()->sole()->content;
        self::assertStringContainsString($sourceId, $audit);
        self::assertStringContainsString($targetId, $audit);
        $this->get(route('app.contacts.show', $target))->assertOk()
            ->assertJsonPath('component', 'App/Contacts/Show')
            ->assertJsonPath('props.contact.id', $target->id)->assertJsonPath('props.contact.xero_id', $targetId);
    }

    public function test_merge_keeps_target_xero_id_with_unlinked_source_and_accepts_identical_ids(): void
    {
        $dealer = Dealer::factory()->create();
        $xeroId = (string) Str::uuid();
        $target = Contact::factory()->forDealer($dealer)->create(['xero_id' => $xeroId]);
        $this->actingAs($this->user($dealer));
        foreach ([null, $xeroId] as $sourceXeroId) {
            $source = Contact::factory()->forDealer($dealer)->create(['xero_id' => $sourceXeroId]);
            $this->post(route('app.contacts.merge', $source), ['target_id' => $target->id])
                ->assertSessionHasNoErrors()->assertRedirectToRoute('app.contacts.show', $target);
            self::assertSame($xeroId, $target->refresh()->xero_id);
            self::assertSame('archived', $source->refresh()->status);
        }
    }

    public function test_merge_validation_redirect_preserves_contacts_and_exposes_error(): void
    {
        $dealer = Dealer::factory()->create();
        $source = Contact::factory()->forDealer($dealer)->create();
        $archived = Contact::factory()->forDealer($dealer)->create(['status' => 'archived']);
        $this->actingAs($this->user($dealer))->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
        ]);
        foreach ([$source->id, $archived->id] as $targetId) {
            $this->from(route('app.contacts.show', $source))
                ->post(route('app.contacts.merge', $source), ['target_id' => $targetId])
                ->assertRedirectToRoute('app.contacts.show', $source)->assertSessionHasErrors('target_id');
            $this->withCookie(config('session.cookie'), session()->getId())
                ->get(route('app.contacts.show', $source))->assertOk()
                ->assertJsonPath('props.errors.target_id', 'Choose a different active contact.')
                ->assertJsonPath('props.contact.id', $source->id);
            self::assertSame('active', $source->refresh()->status);
            self::assertNull($source->merged_into_contact_id);
        }
        self::assertSame('archived', $archived->refresh()->status);
    }

    public function test_merge_search_returns_xero_id_for_preview_and_only_active_dealer_contacts(): void
    {
        $dealer = Dealer::factory()->create();
        $target = Contact::factory()->forDealer($dealer)->create(['first_name' => 'MergePreview', 'xero_id' => (string) Str::uuid()]);
        Contact::factory()->forDealer($dealer)->create(['first_name' => 'MergePreview', 'status' => 'archived']);
        Contact::factory()->forDealer(Dealer::factory()->create())->create(['first_name' => 'MergePreview']);
        $this->actingAs($this->user($dealer))->getJson('/app/contacts/matches?search=MergePreview')
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $target->id)->assertJsonPath('0.xero_id', $target->xero_id);
    }

    public function test_merge_search_handles_full_names_company_names_and_empty_queries(): void
    {
        $dealer = Dealer::factory()->create();
        $contact = Contact::factory()->forDealer($dealer)->create(['first_name' => 'Rafael', 'last_name' => 'Maeda', 'address' => []]);
        $company = Contact::factory()->forDealer($dealer)->create(['name' => 'Garage Supplies Ltd', 'first_name' => '', 'last_name' => '', 'address' => []]);
        $this->actingAs($this->user($dealer))->getJson('/app/contacts/matches?search=Rafael%20%20Maeda')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $contact->id);
        $this->getJson('/app/contacts/matches?search=Garage%20Supplies')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $company->id);
        $this->getJson('/app/contacts/matches?search=')->assertOk()->assertJsonCount(0);
    }

    public function test_associations_require_confirmed_reassignment_and_keep_history(): void
    {
        $dealer = Dealer::factory()->create();
        $first = Contact::factory()->forDealer($dealer)->create();
        $second = Contact::factory()->forDealer($dealer)->create();
        $this->actingAs($this->user($dealer));
        $payload = ['registration' => ' 162 d 1234 ', 'make' => 'Ford', 'reassign' => false];
        $this->post(route('app.contacts.links.store', $first), $payload)->assertSessionHasNoErrors();
        $this->post(route('app.contacts.links.store', $second), $payload)->assertSessionHasErrors('registration');
        $this->post(route('app.contacts.links.store', $second), [...$payload, 'reassign' => true])->assertSessionHasNoErrors();
        self::assertSame('archived', Link::query()->where('contact_id', $first->id)->sole()->status);
        self::assertSame('162D1234', Link::query()->where('contact_id', $second->id)->sole()->registration);
        $this->delete(route('app.contacts.links.destroy', [$first, Link::query()->where('contact_id', $second->id)->sole()]))->assertNotFound();
    }

    public function test_notes_are_scoped_and_archived_contacts_are_read_only(): void
    {
        $dealer = Dealer::factory()->create();
        $contact = Contact::factory()->forDealer($dealer)->create();
        $other = Contact::factory()->forDealer(Dealer::factory()->create())->create();
        $this->actingAs($this->user($dealer))->post(route('app.contacts.notes.store', $contact), ['content' => 'Customer called'])->assertSessionHasNoErrors();
        $note = $contact->notes()->sole();
        $this->delete(route('app.contacts.notes.destroy', [$other, $note]))->assertNotFound();
        $this->delete(route('app.contacts.notes.destroy', [$contact, $note]))->assertSessionHasNoErrors();
        self::assertSame('deleted', $note->refresh()->status);
        $contact->update(['status' => 'archived']);
        $this->post(route('app.contacts.notes.store', $contact), ['content' => 'Changed'])->assertForbidden();
    }

    public function test_email_is_logged_once_and_header_cc_and_tenant_validation_precede_sending(): void
    {
        Mail::fake();
        $dealer = Dealer::factory()->create();
        $contact = Contact::factory()->forDealer($dealer)->create();
        $this->actingAs($this->user($dealer));
        $payload = ['to' => 'customer@example.test', 'reply_to' => 'dealer@example.test', 'cc' => 'accounts@example.test', 'subject' => 'Booking update', 'content' => 'Your booking is ready.', 'request_uuid' => (string) Str::uuid()];
        $url = route('app.correspondence.send', ['contact', $contact->id]);
        $this->post($url, $payload)->assertSessionHasNoErrors();
        $this->post($url, $payload)->assertSessionHasNoErrors();
        $this->post($url, [...$payload, 'subject' => 'Different'])->assertSessionHasErrors('request_uuid');
        $this->post($url, [...$payload, 'request_uuid' => (string) Str::uuid(), 'cc' => 'bad address'])->assertSessionHasErrors();
        $this->post($url, [...$payload, 'subject' => "Subject\r\nBcc: someone@example.test"])->assertSessionHasErrors('subject');
        $this->get(route('app.correspondence.show', ['contact', $contact->id]))->assertOk()->assertInertia(fn (Assert $page) => $page->has('history.data', 1)->where('history.data.0.status', 'sent'));
        $other = Contact::factory()->forDealer(Dealer::factory()->create())->create();
        $this->post(route('app.correspondence.send', ['contact', $other->id]), $payload)->assertNotFound();
        Mail::assertSent(CustomerCorrespondenceMail::class, 1);
        self::assertSame('sent', OutboundEmail::query()->sole()->status);
        self::assertSame(ContactData::forIndex($contact)['display_name'], OutboundEmail::query()->sole()->to_name);
    }

    public function test_unconfirmed_email_delivery_is_recorded_and_the_same_request_cannot_send_again(): void
    {
        $dealer = Dealer::factory()->create();
        $contact = Contact::factory()->forDealer($dealer)->create();
        $this->actingAs($this->user($dealer));
        $payload = ['to' => 'customer@example.test', 'reply_to' => 'dealer@example.test', 'cc' => '', 'subject' => 'Booking', 'content' => 'Your booking.', 'request_uuid' => (string) Str::uuid()];
        $attempts = 0;
        Event::listen(MessageSending::class, function () use (&$attempts): void {
            $attempts++;
            self::assertSame('sending', OutboundEmail::query()->sole()->status);
            throw new \RuntimeException('Simulated mail transport failure.');
        });
        $url = route('app.correspondence.send', ['contact', $contact->id]);
        $this->post($url, $payload)->assertRedirect()->assertSessionHasErrors('content');
        self::assertSame('unconfirmed', OutboundEmail::query()->sole()->status);
        $this->post($url, $payload)->assertRedirect()->assertSessionHasErrors('request_uuid');
        self::assertSame(1, $attempts);
        self::assertSame(1, OutboundEmail::query()->count());
    }

    public function test_pdf_batch_is_real_pdf_and_rejects_foreign_or_unissued_documents_atomically(): void
    {
        $dealer = Dealer::factory()->create();
        $document = $this->document($dealer);
        $credit = $this->document($dealer, type: 'credit_note');
        $this->actingAs($this->user($dealer));
        $response = $this->get(route('app.invoice-pdf.show', ['document', $document->id]));
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        self::assertStringStartsWith('%PDF-', $response->getContent());
        $this->get(route('app.invoice-pdf.batch', ['items' => [['type' => 'document', 'id' => $document->id], ['type' => 'document', 'id' => $credit->id]]]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $foreign = $this->document(Dealer::factory()->create());
        $this->getJson(route('app.invoice-pdf.batch', ['items' => [['type' => 'document', 'id' => $document->id], ['type' => 'document', 'id' => $foreign->id]]]))->assertNotFound();
        $document->update(['status' => 'draft']);
        $this->get(route('app.invoice-pdf.show', ['document', $document->id]))->assertUnprocessable();
    }

    public function test_sale_receipts_support_multiple_payments_dates_idempotency_and_keep_invoice_totals(): void
    {
        $dealer = Dealer::factory()->create();
        $contact = Contact::factory()->forDealer($dealer)->create();
        $vehicle = Vehicle::query()->create(['dealer_id' => $dealer->id, 'status' => 'reserved', 'make_name' => 'Ford', 'model_name' => 'Focus', 'registration' => '162D1234']);
        $sale = Sale::query()->create(['dealer_id' => $dealer->id, 'vehicle_id' => $vehicle->id, 'customer_id' => $contact->id, 'customer_name' => 'Original customer', 'status' => 'awaiting invoice', 'retail_price' => '12500.00']);
        $this->actingAs($this->user($dealer, 'sales executive'));
        $payload = ['amount' => '500.50', 'note' => 'Booking payment', 'cost_code' => '210', 'bank_code' => '090', 'bank_name' => 'Current account', 'received_at' => now()->subDay()->format('Y-m-d\TH:i'), 'request_uuid' => (string) Str::uuid()];
        $url = route('app.vehicle-sales.deposits.store', $sale);
        $this->post($url, $payload)->assertSessionHasNoErrors();
        $this->post($url, $payload)->assertSessionHasNoErrors();
        $this->post($url, [...$payload, 'request_uuid' => (string) Str::uuid(), 'amount' => '250.00'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('contact_deposits', 2);
        self::assertSame('12500.00', $sale->refresh()->retail_price);
        self::assertCount(2, $sale->extra->deposit_payments);
        self::assertEquals($sale->id, $contact->contactDeposits()->first()->sale_id);
        $sale->update(['status' => 'cancelled']);
        $this->post($url, [...$payload, 'request_uuid' => (string) Str::uuid()])->assertSessionHasErrors('amount');
    }

    public function test_contact_vehicle_associations_are_reusable_outside_stock_and_dealer_scoped(): void
    {
        $dealer = Dealer::factory()->create();
        $contact = Contact::factory()->forDealer($dealer)->create();
        Link::query()->create(['dealer_id' => $dealer->id, 'contact_id' => $contact->id, 'registration' => '162D1234', 'make' => 'Ford', 'model' => 'Focus', 'status' => 'active']);
        Link::query()->create(['dealer_id' => Dealer::factory()->create()->id, 'contact_id' => $contact->id, 'registration' => 'Foreign', 'status' => 'active']);
        $this->actingAs($this->user($dealer, 'service advisor'))->getJson(route('app.contacts.vehicles', $contact))
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.registration', '162D1234')->assertJsonPath('0.id', null)->assertJsonPath('0.make', 'Ford');
        $foreign = Contact::factory()->forDealer(Dealer::factory()->create())->create();
        $this->getJson(route('app.contacts.vehicles', $foreign))->assertNotFound();
    }

    public function test_margin_invoice_and_its_credit_hide_vat_in_pdf_presentation_and_keep_snapshot_totals(): void
    {
        $dealer = Dealer::factory()->create(['invoice' => ['Footer Text' => 'Dealer invoice terms']]);
        $vehicle = Vehicle::query()->create(['dealer_id' => $dealer->id, 'registration' => '162D1234', 'make_name' => 'Ford', 'model_name' => 'Focus', 'registration' => '162D1234']);
        $sale = Sale::query()->create(['dealer_id' => $dealer->id, 'vehicle_id' => $vehicle->id, 'status' => 'sold']);
        $sale->extra()->create(['id' => $sale->id, 'vat_scheme' => 'margin']);
        $document = $this->document($dealer);
        $document->update(['source_id' => $sale->id]);
        $credit = $this->document($dealer, type: 'credit_note');
        $credit->update(['credited_document_id' => $document->id]);
        foreach ([$document, $credit] as $record) {
            $invoice = app(InvoiceData::class)->data($record);
            self::assertTrue($invoice['margin_scheme']);
            $html = view('documents.commercial-invoice', compact('invoice'))->render();
            self::assertStringContainsString('Margin scheme', $html);
            self::assertStringContainsString('Dealer invoice terms', $html);
            self::assertStringNotContainsString('<td>VAT</td>', $html);
            self::assertStringContainsString('123.00', $html);
            self::assertSame('23.00', $record->refresh()->vat_total);
        }
        $sale->extra->update(['vat_scheme' => 'qualifying']);
        $invoice = app(InvoiceData::class)->data($document->fresh());
        self::assertStringContainsString('<td>VAT</td>', view('documents.commercial-invoice', compact('invoice'))->render());
    }

    public function test_invoice_correspondence_attaches_a_real_pdf_and_logs_the_canonical_document(): void
    {
        Mail::fake();
        $dealer = Dealer::factory()->create();
        $document = $this->document($dealer);
        $payload = ['to' => 'customer@example.test', 'reply_to' => 'dealer@example.test', 'cc' => '', 'subject' => 'Your invoice', 'content' => 'Please find your invoice attached.', 'request_uuid' => (string) Str::uuid()];
        $this->actingAs($this->user($dealer))->post(route('app.correspondence.send', ['document', $document->id]), $payload)->assertSessionHasNoErrors();
        Mail::assertSent(CustomerCorrespondenceMail::class, function ($mail): bool {
            $mail->build();

            return count($mail->rawAttachments) === 1 && str_starts_with($mail->rawAttachments[0]['data'], '%PDF-');
        });
        self::assertEquals($document->id, OutboundEmail::query()->sole()->financial_document_id);
    }

    public function test_sale_history_reads_only_matching_legacy_deposits_without_reassigning_receipts(): void
    {
        $dealer = Dealer::factory()->create();
        $contact = Contact::factory()->forDealer($dealer)->create();
        $vehicle = Vehicle::query()->create(['dealer_id' => $dealer->id, 'make_name' => 'Ford', 'model_name' => 'Focus', 'registration' => '162D1234']);
        $sale = Sale::query()->create(['dealer_id' => $dealer->id, 'vehicle_id' => $vehicle->id, 'customer_id' => $contact->id]);
        $receipt = ContactDeposit::query()->create(['dealer_id' => $dealer->id, 'contact_id' => $contact->id, 'amount' => '250.00', 'status' => 'active', 'user_id' => $this->user($dealer)->id, 'cost_code' => '210']);
        $foreign = ContactDeposit::query()->create(['dealer_id' => Dealer::factory()->create()->id, 'contact_id' => $contact->id, 'amount' => '999.00', 'status' => 'active', 'user_id' => 999, 'cost_code' => '210']);
        $sale->extra()->create(['id' => $sale->id, 'deposit_payments' => [['depositId' => $receipt->id], ['depositId' => $foreign->id]]]);
        $this->actingAs($this->user($dealer));
        $data = SaleDepositData::forShow($sale);
        self::assertEquals(250, $data['total']);
        self::assertCount(1, $data['deposits']);
        self::assertNull($receipt->refresh()->sale_id);
    }

    public function test_manual_user_correspondence_requires_dealer_administration_and_preserves_history(): void
    {
        Mail::fake();
        $dealer = Dealer::factory()->create();
        $recipient = $this->user($dealer, 'technician');
        $payload = ['to' => $recipient->email, 'reply_to' => 'dealer@example.test', 'cc' => '', 'subject' => 'Workshop update', 'content' => 'Workshop booking information.', 'request_uuid' => (string) Str::uuid()];
        $url = route('app.correspondence.send', ['user', $recipient->id]);
        $this->actingAs($this->user($dealer))->post($url, $payload)->assertForbidden();
        $this->actingAs($this->user($dealer, 'administrator'))->post($url, $payload)->assertSessionHasNoErrors();
        $this->get(route('app.correspondence.show', ['user', $recipient->id]))->assertOk()->assertInertia(fn (Assert $page) => $page->has('history.data', 1));
        $foreign = $this->user(Dealer::factory()->create());
        $this->get(route('app.correspondence.show', ['user', $foreign->id]))->assertNotFound();
        Mail::assertSent(CustomerCorrespondenceMail::class, 1);
    }
}
