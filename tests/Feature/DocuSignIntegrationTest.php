<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Integrations\DocuSign\DocuSignClient;
use App\Integrations\DocuSign\SignatureService;
use App\Models\Dealer;
use App\Models\DocuSignConnection;
use App\Models\JobCard;
use App\Models\SignatureEnvelope;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class DocuSignIntegrationTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
        (require database_path('migrations/2026_10_06_500000_add_signature_and_billing_integrations.php'))->up();
        if (! Route::has('app.docusign.index')) {
            Route::middleware(['web', 'auth', 'app.access', 'dealer.context'])->prefix('app')->name('app.')->group(base_path('routes/docusign.php'));
        }
        config(['services.docusign.client_id' => 'test-client', 'services.docusign.client_secret' => 'test-secret']);
        Http::preventStrayRequests();
    }

    private function user(Dealer $dealer, string $role = 'administrator'): User
    {
        return User::factory()->forDealer($dealer)->create(['type' => $role, 'permissions' => $role]);
    }

    private function connection(Dealer $dealer): DocuSignConnection
    {
        return DocuSignConnection::create(['dealer_id' => $dealer->id, 'account_id' => 'account-1', 'account_name' => 'Dealer signatures', 'base_uri' => 'https://demo.docusign.net', 'access_token' => 'access-test', 'refresh_token' => 'refresh-test', 'expires_at' => now()->addHour()]);
    }

    private function signatureData(): array
    {
        return ['request_uuid' => (string) Str::uuid(), 'recipient_email' => 'customer@example.test', 'recipient_name' => 'Customer', 'subject' => 'Service invoice'];
    }

    public function test_oauth_state_is_bound_to_the_current_dealer_and_cannot_be_replayed(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->user($dealer);
        $this->actingAs($user)->get('/app/integrations/docusign/connect')->assertRedirect();
        $state = session('docusign.oauth');
        self::assertSame($dealer->id, $state['dealer_id']);
        $this->get('/app/integrations/docusign/callback?state=wrong&code=code')->assertForbidden();
        $this->get('/app/integrations/docusign/callback?state='.$state['state'].'&code=code')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_oauth_stores_encrypted_tokens_and_uses_the_default_account(): void
    {
        $dealer = Dealer::factory()->create();
        $this->actingAs($this->user($dealer))->get('/app/integrations/docusign/connect');
        $state = session('docusign.oauth.state');
        Http::fake(['*/oauth/token' => Http::response(['access_token' => 'access-private', 'refresh_token' => 'refresh-private', 'expires_in' => 3600]), '*/oauth/userinfo' => Http::response(['accounts' => [['account_id' => 'account-2', 'account_name' => 'Chosen', 'base_uri' => 'https://demo.docusign.net', 'is_default' => true]]])]);
        $this->get('/app/integrations/docusign/callback?state='.$state.'&code=test-code')->assertRedirectToRoute('app.docusign.index');
        $c = DocuSignConnection::firstOrFail();
        self::assertSame('access-private', $c->access_token);
        self::assertNotSame('access-private', DB::table('docusign_connections')->value('access_token'));
        self::assertArrayNotHasKey('access_token', $c->toArray());
    }

    public function test_oauth_rejects_an_untrusted_api_base_without_storing_credentials(): void
    {
        $dealer = Dealer::factory()->create();
        Http::fake(['*/oauth/token' => Http::response(['access_token' => 'a', 'refresh_token' => 'r', 'expires_in' => 3600]), '*/oauth/userinfo' => Http::response(['accounts' => [['account_id' => 'bad', 'base_uri' => 'https://attacker.example', 'is_default' => true]]])]);
        $this->expectException(ValidationException::class);
        try {
            app(DocuSignClient::class)->connect($dealer->id, 'code');
        } finally {
            self::assertSame(0, DocuSignConnection::count());
        }
    }

    public function test_disconnecting_removes_only_the_current_dealer_credentials(): void
    {
        $dealer = Dealer::factory()->create();
        $other = Dealer::factory()->create();
        $this->connection($dealer);
        $this->connection($other);
        $this->actingAs($this->user($dealer))->delete('/app/integrations/docusign')->assertRedirect();
        self::assertNull(DocuSignConnection::where('dealer_id', $dealer->id)->first());
        self::assertNotNull(DocuSignConnection::where('dealer_id', $other->id)->first());
        Http::assertNothingSent();
    }

    public function test_signature_retries_reuse_the_original_envelope_even_if_pdf_bytes_differ(): void
    {
        $dealer = Dealer::factory()->create();
        $this->connection($dealer);
        $data = $this->signatureData();
        Http::fake(['*/envelopes' => Http::response(['envelopeId' => 'envelope-1', 'status' => 'sent'])]);
        $service = app(SignatureService::class);
        $first = $service->send($dealer->id, 1, 'job_card', 123, '%PDF-first', $data);
        $second = $service->send($dealer->id, 1, 'job_card', 123, '%PDF-second', [...$data, 'request_uuid' => (string) Str::uuid()]);
        self::assertSame($first->id, $second->id);
        Http::assertSentCount(1);
        self::assertNotSame(base64_encode('%PDF-first'), DB::table('signature_envelopes')->value('document_content'));
        Http::assertSent(fn ($r) => $r['transactionId'] === $data['request_uuid'] && $r['status'] === 'sent');
    }

    public function test_simi_signature_tabs_match_all_four_legacy_customer_positions(): void
    {
        $dealer = Dealer::factory()->create();
        $this->connection($dealer);
        Http::fake(['*/envelopes' => Http::response(['envelopeId' => 'simi-1', 'status' => 'sent'])]);
        app(SignatureService::class)->send($dealer->id, 1, 'simi', 123, '%PDF', $this->signatureData());
        Http::assertSent(fn ($r) => array_column($r['recipients']['signers'][0]['tabs']['signHereTabs'], 'pageNumber') === ['1', '2', '4', '5']);
    }

    public function test_ambiguous_send_is_reconciled_without_creating_a_second_envelope(): void
    {
        $dealer = Dealer::factory()->create();
        $this->connection($dealer);
        $data = $this->signatureData();
        Http::fake(['*/envelopes' => Http::response([], 503)]);
        $service = app(SignatureService::class);
        try {
            $service->send($dealer->id, 1, 'job_card', 123, '%PDF', $data);
            self::fail('Expected uncertain send.');
        } catch (ValidationException) {
        }
        self::assertSame('uncertain', SignatureEnvelope::first()->status);
        Http::fake(['*/envelopes?*' => Http::response(['envelopes' => [['envelopeId' => 'reconciled-1']]]), '*/envelopes/reconciled-1' => Http::response(['status' => 'sent'])]);
        $envelope = SignatureEnvelope::first();
        $service->refresh($envelope);
        self::assertSame('reconciled-1', $envelope->envelope_id);
        self::assertSame('sent', $envelope->status);
    }

    public function test_expired_access_token_is_refreshed_before_envelope_request(): void
    {
        $dealer = Dealer::factory()->create();
        $c = $this->connection($dealer);
        $c->update(['expires_at' => now()->subMinute()]);
        Http::fake(['*/oauth/token' => Http::response(['access_token' => 'new-access', 'refresh_token' => 'new-refresh', 'expires_in' => 3600]), '*/envelopes' => Http::response(['envelopeId' => 'env-refreshed', 'status' => 'sent'])]);
        app(SignatureService::class)->send($dealer->id, 1, 'job_card', 123, '%PDF', $this->signatureData());
        self::assertSame('new-refresh', $c->refresh()->refresh_token);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/envelopes') && $r->hasHeader('Authorization', 'Bearer new-access'));
    }

    public function test_signed_pdf_download_requires_a_completed_status_and_original_account(): void
    {
        $dealer = Dealer::factory()->create();
        $c = $this->connection($dealer);
        Http::fake(['*/envelopes' => Http::response(['envelopeId' => 'env-done', 'status' => 'sent'])]);
        $service = app(SignatureService::class);
        $e = $service->send($dealer->id, 1, 'job_card', 123, '%PDF', $this->signatureData());
        Http::fake(['*/envelopes/env-done' => Http::response(['status' => 'completed']), '*/envelopes/env-done/documents/combined' => Http::response('%PDF-signed', 200, ['Content-Type' => 'application/pdf'])]);
        self::assertSame('%PDF-signed', $service->download($e));
        self::assertNotNull($e->completed_at);
        $c->update(['account_id' => 'another-account']);
        $this->expectException(ValidationException::class);
        $service->download($e);
    }

    public function test_other_dealer_envelope_and_unissued_job_card_cannot_be_sent_or_read(): void
    {
        $dealer = Dealer::factory()->create();
        $other = Dealer::factory()->create();
        $this->connection($other);
        Http::fake(['*/envelopes' => Http::response(['envelopeId' => 'foreign', 'status' => 'sent'])]);
        $e = app(SignatureService::class)->send($other->id, 1, 'job_card', 123, '%PDF', $this->signatureData());
        $this->actingAs($this->user($dealer))->get('/app/signatures/'.$e->id.'/pdf')->assertNotFound();
        $job = JobCard::create(['dealer_id' => $dealer->id, 'status' => 'active', 'number' => 100]);
        $this->post('/app/signatures/job_card/'.$job->id, $this->signatureData())->assertUnprocessable();
        Http::assertSentCount(1);
    }

    public function test_non_administrator_cannot_manage_oauth(): void
    {
        $dealer = Dealer::factory()->create();
        $this->actingAs($this->user($dealer, 'sales executive'))->get('/app/integrations/docusign/connect')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_service_advisor_signature_history_is_scoped_and_never_exposes_credentials(): void
    {
        $this->withoutMiddleware(HandleInertiaRequests::class);
        $dealer = Dealer::factory()->create();
        $this->connection($dealer);
        Http::fake(['*/envelopes' => Http::response(['envelopeId' => 'owned', 'status' => 'sent'])]);
        app(SignatureService::class)->send($dealer->id, 1, 'job_card', 123, '%PDF-secret', $this->signatureData());
        $this->actingAs($this->user($dealer, 'service advisor'))->withHeaders(['X-Inertia' => 'true'])->get('/app/integrations/docusign')->assertOk()->assertJsonPath('props.can_manage', false)->assertJsonPath('props.envelopes.0.source_type', 'job_card')->assertDontSee('access-test')->assertDontSee('refresh-test')->assertDontSee('document_content');
    }

    public function test_issued_service_invoice_is_sent_as_pdf_with_a_separate_signature_page(): void
    {
        Schema::create('job_cards_extras', function (Blueprint $table) {
            $table->id();
        });
        $dealer = Dealer::factory()->create();
        $this->connection($dealer);
        $job = JobCard::create(['dealer_id' => $dealer->id, 'status' => 'closed', 'number' => 501, 'contact_name' => 'Customer', 'total' => 100]);
        Http::fake(['*/envelopes' => Http::response(['envelopeId' => 'invoice-501', 'status' => 'sent'])]);
        $this->actingAs($this->user($dealer, 'service manager'))->post('/app/signatures/job_card/'.$job->id, $this->signatureData())->assertSessionHasNoErrors();
        Http::assertSent(fn ($r) => str_starts_with(base64_decode($r['documents'][0]['documentBase64']), '%PDF-') && $r['recipients']['signers'][0]['tabs']['signHereTabs'][0]['pageNumber'] === '2');
        self::assertSame('sent', SignatureEnvelope::first()->status);
    }

    public function test_definitely_rejected_signature_send_can_be_retried_without_creating_another_local_request(): void
    {
        $dealer = Dealer::factory()->create();
        $this->connection($dealer);
        $data = $this->signatureData();
        Http::fake(['*/envelopes' => Http::sequence()->push([], 400)->push(['envelopeId' => 'retried-envelope', 'status' => 'sent'])]);
        try {
            app(SignatureService::class)->send($dealer->id, 1, 'job_card', 123, '%PDF', $data);
            self::fail('Expected rejection.');
        } catch (ValidationException) {
        }
        self::assertSame('rejected', SignatureEnvelope::first()->status);
        $envelope = app(SignatureService::class)->send($dealer->id, 1, 'job_card', 123, '%PDF', $data);
        self::assertSame('sent', $envelope->status);
        self::assertSame(1, SignatureEnvelope::count());
        Http::assertSentCount(2);
    }

    public function test_duplicate_transaction_response_requires_reconciliation_instead_of_a_blind_resend(): void
    {
        $dealer = Dealer::factory()->create();
        $this->connection($dealer);
        $data = $this->signatureData();
        Http::fake(['*/envelopes' => Http::response(['errorCode' => 'DUPLICATE_TRANSACTION_ID'], 400)]);
        try {
            app(SignatureService::class)->send($dealer->id, 1, 'job_card', 123, '%PDF', $data);
            self::fail('Expected uncertainty.');
        } catch (ValidationException) {
        }
        self::assertSame('uncertain', SignatureEnvelope::first()->status);
        $this->expectException(ValidationException::class);
        try {
            app(SignatureService::class)->send($dealer->id, 1, 'job_card', 123, '%PDF', $data);
        } finally {
            Http::assertSentCount(1);
        }
    }
}
