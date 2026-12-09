<?php

namespace Tests\Feature;

use App\Integrations\DealerIntegrationSettings;
use App\Models\Contact;
use App\Models\ContactDeposit;
use App\Models\Dealer;
use App\Models\FinancialDocument;
use App\Models\Integration;
use App\Models\JobCard;
use App\Models\PaymentPartner;
use App\Models\User;
use App\Models\XeroSync;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class XeroTransactionalSyncTest extends TestCase
{
    use CreatesTenantTestSchema;

    private const REMOTE = '11111111-1111-4111-8111-111111111111';

    private const CONTACT = '22222222-2222-4222-8222-222222222222';

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
        config(['services.xero.client_id' => 'test-client', 'services.xero.client_secret' => 'test-secret']);
        Http::preventStrayRequests();
    }

    public function test_deposit_exports_an_overpayment_and_repeat_clicks_do_not_send_again(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $deposit = $this->deposit($dealer, $user, $contact);
        $this->fake();
        $this->actingAs($user)->postJson($this->sendUrl('deposit', $deposit->id))->assertOk()->assertJsonPath('status', 'synced');
        $this->postJson($this->sendUrl('deposit', $deposit->id))->assertOk();
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/BankTransactions')
            && $request['BankTransactions'][0]['Type'] === 'RECEIVE-OVERPAYMENT' && $request['BankTransactions'][0]['BankAccount']['Code'] === '090'
            && $request['BankTransactions'][0]['LineItems'][0]['TaxType'] === 'NONE' && $request->hasHeader('Idempotency-Key'));
        self::assertSame('sent', $deposit->refresh()->xero_status);
        self::assertSame(self::REMOTE, $deposit->xero_id);
        self::assertSame('250.00', $deposit->amount);
        $this->assertDatabaseCount('xero_sync_attempts', 1);
        $connection = app(DealerIntegrationSettings::class)->xeroConnection($dealer->id);
        self::assertSame('rotated-token', $connection['refresh_token']);
        self::assertStringStartsWith('encrypted:', Integration::query()->forDealer($dealer->id)->where('name', 'intXeroRefreshToken')->value('value'));
    }

    public function test_sales_purchase_invoices_and_both_credit_directions_use_snapshot_totals(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $this->fake();
        foreach ([['receivable', 'invoice', 'ACCREC'], ['payable', 'invoice', 'ACCPAY'], ['receivable', 'credit_note', 'ACCRECCREDIT'], ['payable', 'credit_note', 'ACCPAYCREDIT']] as [$direction, $type, $remoteType]) {
            $document = $this->document($dealer, $contact, $direction, $type);
            $line = $document->lines()->sole();
            $this->actingAs($user)->postJson($this->sendUrl('document', $document->id), ['lines' => [$line->id => ['account' => '200', 'tax_type' => 'OUTPUT23']]])
                ->assertOk()->assertJsonPath('status', 'synced');
            $sync = XeroSync::query()->where('entity_type', 'document')->where('entity_id', $document->id)->sole();
            self::assertSame($remoteType, $sync->payload[$sync->endpoint][0]['Type']);
            self::assertSame(90, (int) $sync->payload[$sync->endpoint][0]['LineItems'][0]['UnitAmount']);
            self::assertSame('90.00', $document->refresh()->net_total);
            self::assertSame('20.70', $document->vat_total);
            self::assertSame('110.70', $document->gross_total);
            self::assertSame('synced', $document->xero_sync_status);
        }
    }

    public function test_parts_export_uses_the_connected_organisations_account_and_vat_mappings(): void
    {
        (require database_path('migrations/2026_12_09_090000_create_xero_account_lists.php'))->up();
        [$dealer, $user, $contact] = $this->context();
        $tenant = app(DealerIntegrationSettings::class)->xeroConnection($dealer->id)['tenant_id'];
        $this->fake();
        $vatId = DB::table('vat_types')->insertGetId(['dealer_id' => $dealer->id, 'name' => 'Parts VAT', 'rate' => 23, 'parts' => true]);
        $this->actingAs($user)->putJson(route('app.xero.mappings.update'), [
            'tenant' => $tenant, 'scope' => 'parts', 'codes' => ['300'], 'defaults' => ['intXeroPartPurchaseCode' => '300'],
        ])->assertOk();
        $this->putJson(route('app.xero.mappings.update'), [
            'tenant' => $tenant, 'scope' => 'parts-vat', 'vat' => [$vatId => 'OUTPUT23'],
        ])->assertUnprocessable()->assertJsonValidationErrors('vat');
        $this->putJson(route('app.xero.mappings.update'), [
            'tenant' => $tenant, 'scope' => 'parts-vat', 'vat' => [$vatId => 'INPUT23'],
        ])->assertOk();
        $this->getJson(route('app.xero.mappings.data'))->assertOk()->assertJsonPath('vat.0.selected', 'INPUT23');

        $document = $this->document($dealer, $contact, 'payable');
        $document->update(['source_type' => 'part_purchase']);
        $source = DB::table('parts_purchases_lines')->insertGetId([
            'purchase_id' => $document->source_id, 'part_id' => 1, 'vat_type_id' => $vatId,
            'part_code_snapshot' => 'P1', 'description_snapshot' => 'Filter', 'qty' => 2,
            'unit_cost_net' => 45, 'vat_rate' => 23, 'net_amount' => 90, 'vat_amount' => 20.70, 'gross_amount' => 110.70,
        ]);
        $line = $document->lines()->sole();
        $line->update(['source_line_id' => $source, 'catalogue_item_type' => 'part', 'xero_code_snapshot' => '200']);
        $this->getJson(route('app.xero.catalogue', ['document' => $document->id]))->assertOk()
            ->assertJsonPath("mappings.{$line->id}.account", '300');
        $this->postJson($this->sendUrl('document', $document->id), ['lines' => [$line->id => ['account' => '200']]])
            ->assertUnprocessable()->assertJsonValidationErrors("lines.{$line->id}.account");
        $this->postJson($this->sendUrl('document', $document->id), ['lines' => [$line->id => ['tax_type' => 'OUTPUT23']]])
            ->assertUnprocessable()->assertJsonValidationErrors("lines.{$line->id}.tax_type");
        $this->postJson($this->sendUrl('document', $document->id))->assertOk()->assertJsonPath('status', 'synced');
        $export = XeroSync::query()->where('entity_type', 'document')->sole()->payload['Invoices'][0]['LineItems'][0];
        self::assertSame('300', $export['AccountCode']);
        self::assertSame('INPUT23', $export['TaxType']);
    }

    public function test_margin_profit_is_exported_separately_and_preserves_invoice_totals(): void
    {
        (require database_path('migrations/2026_12_09_090000_create_xero_account_lists.php'))->up();
        [$dealer, $user, $contact] = $this->context();
        $tenant = app(DealerIntegrationSettings::class)->xeroConnection($dealer->id)['tenant_id'];
        $this->fake();
        $category = DB::table('vehicle_types')->insertGetId(['dealer_id' => $dealer->id, 'type' => 'used', 'name' => 'Used cars']);
        $vehicle = DB::table('vehicles')->insertGetId(['dealer_id' => $dealer->id, 'registration' => '261D5', 'make_name' => 'Kia', 'model_name' => 'Sportage', 'type_id' => $category]);
        $sale = DB::table('sales')->insertGetId(['dealer_id' => $dealer->id, 'vehicle_id' => $vehicle]);
        DB::table('sale_financials')->insert(['sale_id' => $sale, 'dealer_id' => $dealer->id, 'vat_scheme' => 'margin', 'taxable_margin' => 49.20, 'margin_vat' => 9.20]);
        $this->actingAs($user)->putJson(route('app.xero.mappings.update'), [
            'tenant' => $tenant, 'scope' => 'vehicle-'.$category,
            'codes' => ['200', '400'], 'defaults' => ['salesMargin' => '200', 'profit' => '400'],
        ])->assertOk();
        $document = $this->document($dealer, $contact);
        $document->update(['source_type' => 'vehicle_sale', 'source_id' => $sale, 'vat_total' => '9.20', 'gross_total' => '99.20']);
        $document->lines()->update(['catalogue_item_type' => 'vehicle', 'catalogue_item_id' => $vehicle, 'vat_amount' => '9.20', 'gross_amount' => '99.20']);

        $this->postJson($this->sendUrl('document', $document->id))->assertOk()->assertJsonPath('status', 'synced');
        $lines = XeroSync::query()->where('entity_type', 'document')->sole()->payload['Invoices'][0]['LineItems'];
        self::assertSame(['400', '200'], array_column($lines, 'AccountCode'));
        self::assertEquals([40, 50], array_column($lines, 'UnitAmount'));
        self::assertEquals([9.20, 0], array_column($lines, 'TaxAmount'));
        self::assertSame('99.20', $document->refresh()->gross_total);
    }

    public function test_inbox_suggests_only_a_vehicle_vat_rate_confirmed_by_xero(): void
    {
        (require database_path('migrations/2026_12_02_100000_create_supplier_invoice_inbox.php'))->up();
        (require database_path('migrations/2026_12_09_090000_create_xero_account_lists.php'))->up();
        [$dealer, $user] = $this->context();
        $tenant = app(DealerIntegrationSettings::class)->xeroConnection($dealer->id)['tenant_id'];
        $this->fake();
        $category = DB::table('vehicle_types')->insertGetId(['dealer_id' => $dealer->id, 'type' => 'used', 'name' => 'Used cars']);
        $vat = DB::table('vat_types')->insertGetId(['dealer_id' => $dealer->id, 'name' => 'Vehicle VAT', 'rate' => 23, 'applies_to_vehicles' => true]);
        $invoice = DB::table('incoming_invoices')->insertGetId([
            'dealer_id' => $dealer->id, 'filename' => 'vehicle.pdf', 'fingerprint' => str_repeat('c', 64),
            'source_pdf' => '%PDF-fixture', 'type' => 'vehicle-invoice', 'status' => 'review',
            'draft' => json_encode(['lines' => [['vatRate' => 23]]], JSON_THROW_ON_ERROR),
        ]);
        $this->actingAs($user)->putJson(route('app.xero.mappings.update'), [
            'tenant' => $tenant, 'scope' => 'vehicle-'.$category,
            'codes' => ['300'], 'defaults' => ['purchaseQualifying' => '300'],
        ])->assertOk();
        $url = route('app.incoming-invoices.vehicle-vat', ['invoice' => $invoice, 'vehicle_type' => $category]);
        $this->getJson($url)->assertOk()->assertJsonPath('vat_type_id', $vat);
        DB::table('incoming_invoices')->where('id', $invoice)
            ->update(['draft' => json_encode(['lines' => [['vatRate' => 23], ['vatRate' => 0]]], JSON_THROW_ON_ERROR)]);
        $this->getJson($url)->assertOk()->assertJsonPath('vat_type_id', null);
    }

    public function test_supplier_pdf_retry_does_not_create_another_xero_invoice(): void
    {
        (require database_path('migrations/2026_12_02_100000_create_supplier_invoice_inbox.php'))->up();
        [$dealer, $user, $contact] = $this->context();
        $document = $this->document($dealer, $contact, 'payable');
        $invoice = DB::table('incoming_invoices')->insertGetId([
            'dealer_id' => $dealer->id, 'filename' => 'supplier.pdf', 'fingerprint' => str_repeat('b', 64),
            'source_pdf' => '%PDF-fixture', 'financial_document_id' => $document->id, 'type' => 'parts-invoice', 'status' => 'approved',
        ]);
        $attachments = 0;
        $exports = 0;
        $this->fake(function (Request $request) use (&$attachments, &$exports, $invoice) {
            if ($request->method() === 'PUT') {
                $this->assertStringEndsWith('/Attachments/supplier-invoice-'.$invoice.'.pdf', $request->url());
                $this->assertSame('%PDF-fixture', $request->body());

                return Http::response([], ++$attachments === 1 ? 403 : 200);
            }
            $exports++;

            return $this->success($request);
        });

        $this->actingAs($user)->postJson($this->sendUrl('document', $document->id), [
            'lines' => [$document->lines()->sole()->id => ['account' => '200', 'tax_type' => 'OUTPUT23']],
        ])->assertOk()->assertJsonPath('status', 'synced');
        $this->assertDatabaseHas('incoming_invoices', ['id' => $invoice, 'xero_attachment_failed' => true]);
        $this->post(route('app.incoming-invoices.retry-attachment', $invoice))->assertSessionHas('status', 'Supplier PDF attached in Xero.');
        $this->assertDatabaseHas('incoming_invoices', ['id' => $invoice, 'xero_attachment_failed' => false, 'xero_id' => self::REMOTE]);
        $this->assertSame(1, $exports);
        $this->assertSame(2, $attachments);
    }

    public function test_uncertain_result_retries_the_exact_saved_payload_and_key_within_the_window(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $deposit = $this->deposit($dealer, $user, $contact);
        $fail = true;
        $keys = $payloads = [];
        $this->fake(function (Request $request) use (&$fail, &$keys, &$payloads) {
            $keys[] = $request->header('Idempotency-Key')[0];
            $payloads[] = $request->data();
            if ($fail) {
                throw new ConnectionException('Simulated timeout.');
            }

            return $this->success($request);
        });
        $this->actingAs($user)->postJson($this->sendUrl('deposit', $deposit->id))->assertOk()->assertJsonPath('status', 'unknown');
        $deposit->update(['note' => 'Changed after uncertain export']);
        $fail = false;
        $this->postJson($this->sendUrl('deposit', $deposit->id))->assertOk()->assertJsonPath('status', 'synced');
        self::assertSame($keys[0], $keys[1]);
        self::assertSame($payloads[0], $payloads[1]);
        $this->assertDatabaseCount('xero_sync_attempts', 2);
    }

    public function test_expired_uncertain_export_is_blocked_and_can_be_verified_by_remote_id(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $deposit = $this->deposit($dealer, $user, $contact);
        $this->fake(fn () => throw new ConnectionException('Simulated timeout.'));
        $this->actingAs($user)->postJson($this->sendUrl('deposit', $deposit->id))->assertOk();
        $sync = XeroSync::query()->sole();
        $sync->update(['first_sent_at' => now()->subMinutes(7)]);
        $this->postJson($this->sendUrl('deposit', $deposit->id))->assertUnprocessable()->assertJsonValidationErrors('xero');
        $record = $this->remoteRecord($sync->payload['BankTransactions'][0], 'BankTransactions');
        $this->fake(null, $record);
        $this->postJson(route('app.xero.inspect', $sync->id), ['remote_id' => self::REMOTE])->assertOk()->assertJsonPath('status', 'synced');
        self::assertSame('sent', $deposit->refresh()->xero_status);
    }

    public function test_definitive_validation_error_allows_correction_with_a_new_request_key(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $deposit = $this->deposit($dealer, $user, $contact);
        $reject = true;
        $keys = [];
        $this->fake(function (Request $request) use (&$reject, &$keys) {
            $keys[] = $request->header('Idempotency-Key')[0];

            return $reject ? Http::response(['Elements' => [['ValidationErrors' => [['Message' => 'Bank account is invalid.']]]]], 400) : $this->success($request);
        });
        $this->actingAs($user)->postJson($this->sendUrl('deposit', $deposit->id))->assertOk()->assertJsonPath('status', 'failed');
        $deposit->update(['bank_code' => '091']);
        $reject = false;
        $this->postJson($this->sendUrl('deposit', $deposit->id))->assertOk()->assertJsonPath('status', 'synced');
        self::assertNotSame($keys[0], $keys[1]);
        $this->assertDatabaseCount('xero_sync_attempts', 2);
    }

    public function test_wrong_remote_totals_or_contact_are_never_marked_synced(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $deposit = $this->deposit($dealer, $user, $contact);
        $this->fake(function (Request $request) {
            $record = $this->remoteRecord($request['BankTransactions'][0], 'BankTransactions');
            $record['Total'] = 1;

            return Http::response(['BankTransactions' => [$record]]);
        });
        $this->actingAs($user)->postJson($this->sendUrl('deposit', $deposit->id))->assertOk()->assertJsonPath('status', 'unknown');
        self::assertNull($deposit->refresh()->xero_id);
        $sync = XeroSync::query()->sole();
        $wrong = $this->remoteRecord($sync->payload['BankTransactions'][0], 'BankTransactions');
        $wrong['Contact']['ContactID'] = (string) Str::uuid();
        $this->fake(null, $wrong);
        $this->postJson(route('app.xero.inspect', $sync->id), ['remote_id' => self::REMOTE])->assertUnprocessable();
        self::assertSame('unknown', $sync->refresh()->status);
    }

    public function test_refresh_reads_payments_without_changing_the_posted_financial_snapshot(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $document = $this->document($dealer, $contact);
        $line = $document->lines()->sole();
        $this->fake();
        $this->actingAs($user)->postJson($this->sendUrl('document', $document->id), ['lines' => [$line->id => ['account' => '200', 'tax_type' => 'OUTPUT23']]])->assertOk();
        $sync = XeroSync::query()->sole();
        $record = $this->remoteRecord($sync->payload['Invoices'][0], 'Invoices');
        $record['AmountPaid'] = 50;
        $record['AmountDue'] = 60.70;
        $record['Payments'] = [['PaymentID' => (string) Str::uuid(), 'Amount' => 50, 'Reference' => 'Bank transfer']];
        $this->fake(null, $record);
        $this->postJson(route('app.xero.inspect', $sync->id))->assertOk()->assertJsonPath('remote_state.AmountPaid', 50)->assertJsonCount(1, 'remote_state.Payments');
        self::assertSame('110.70', $document->refresh()->gross_total);
    }

    public function test_invalid_snapshot_tax_and_unlinked_contacts_do_not_create_exports(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $this->fake();
        $document = $this->document($dealer, $contact);
        $line = $document->lines()->sole();
        $this->actingAs($user)->postJson($this->sendUrl('document', $document->id), ['lines' => [$line->id => ['account' => '200', 'tax_type' => 'NONE']]])->assertUnprocessable();
        $document->update(['gross_total' => '999.00']);
        $this->postJson($this->sendUrl('document', $document->id), ['lines' => [$line->id => ['account' => '200', 'tax_type' => 'OUTPUT23']]])->assertUnprocessable();
        $contact->update(['xero_id' => null]);
        $deposit = $this->deposit($dealer, $user, $contact);
        $this->postJson($this->sendUrl('deposit', $deposit->id))->assertUnprocessable();
        $this->assertDatabaseCount('xero_syncs', 0);
        Http::assertNotSent(fn (Request $request) => $request->method() === 'POST' && str_contains($request->url(), 'api.xero.com'));
    }

    public function test_invoice_with_no_matching_xero_vat_rate_identifies_the_line_and_rate(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $document = $this->document($dealer, $contact);
        $document->update(['vat_total' => '13.50', 'gross_total' => '113.50']);
        $line = $document->lines()->sole();
        $line->update(['vat_rate' => '13.50', 'vat_amount' => '13.50', 'gross_amount' => '113.50']);
        $this->fake();

        $response = $this->actingAs($user)->postJson($this->sendUrl('document', $document->id), [
            'lines' => [$line->id => ['account' => '200']],
        ])->assertUnprocessable()->assertJsonValidationErrors("lines.{$line->id}.tax_type");

        self::assertStringContainsString('no active VAT rate of 13.50%', $response->json('message'));
        $this->assertDatabaseCount('xero_syncs', 0);
        Http::assertNotSent(fn (Request $request) => $request->method() === 'POST' && str_contains($request->url(), 'api.xero.com'));
    }

    public function test_workshop_invoice_is_sent_to_the_warranty_partner(): void
    {
        Schema::create('job_cards_extras', function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->primary();
            $table->json('xero_tracking')->nullable();
        });
        Schema::table('job_cards', function (Blueprint $table): void {
            $table->unsignedBigInteger('financial_document_id')->nullable();
            $table->string('xero_id')->nullable();
        });
        [$dealer, $user, $customer] = $this->context();
        $partner = PaymentPartner::query()->create([
            'dealer_id' => $dealer->id, 'name' => 'Warranty', 'supports_warranty_claims' => true,
            'xero_contact_id' => self::REMOTE,
        ]);
        $job = JobCard::query()->create([
            'dealer_id' => $dealer->id, 'number' => 100, 'registration' => '261D999', 'status' => 'closed',
            'contact_id' => $customer->id, 'warranty_partner_id' => $partner->id,
        ]);
        $document = $this->document($dealer, $customer);
        $document->update(['source_type' => 'job_card', 'source_id' => $job->id, 'counterparty_id' => null]);
        $line = $document->lines()->sole();
        $line->update(['xero_code_snapshot' => '200']);
        $this->fake();

        $this->actingAs($user)->postJson($this->sendUrl('document', $document->id))
            ->assertOk()->assertJsonPath('status', 'synced');
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/Invoices')
            && $request['Invoices'][0]['Contact']['ContactID'] === self::REMOTE);
    }

    public function test_inactive_connection_and_changed_tenant_cannot_send_the_saved_export(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $deposit = $this->deposit($dealer, $user, $contact);
        $this->fake(fn () => throw new ConnectionException('Timeout'));
        $this->actingAs($user)->postJson($this->sendUrl('deposit', $deposit->id))->assertOk();
        app(DealerIntegrationSettings::class)->disconnectXero($dealer->id);
        $this->postJson($this->sendUrl('deposit', $deposit->id))->assertUnprocessable();
        app(DealerIntegrationSettings::class)->connectXero($dealer->id, (string) Str::uuid(), 'new-token');
        $this->postJson($this->sendUrl('deposit', $deposit->id))->assertUnprocessable();
        self::assertNull($deposit->refresh()->xero_id);
    }

    public function test_rejected_invoice_can_be_retried_in_the_current_organisation_after_relinking_the_contact(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $oldTenant = app(DealerIntegrationSettings::class)->xeroConnection($dealer->id)['tenant_id'];
        $this->fake();
        $this->actingAs($user)->postJson(route('app.contacts.xero-link', $contact), ['xero_id' => self::CONTACT])->assertOk();
        $document = $this->document($dealer, $contact);
        $line = $document->lines()->sole();
        $line->update(['xero_code_snapshot' => '200']);
        $url = $this->sendUrl('document', $document->id);
        $this->fake(fn () => Http::response(['Elements' => [['ValidationErrors' => [['Message' => 'Rejected.']]]]], 400));
        $this->postJson($url)->assertOk()->assertJsonPath('status', 'failed');
        $sync = XeroSync::query()->where('entity_type', 'document')->sole();
        $originalKey = $sync->request_key;

        $newTenant = (string) Str::uuid();
        $newContactId = (string) Str::uuid();
        app(DealerIntegrationSettings::class)->connectXero($dealer->id, $newTenant, 'new-token');
        $this->fake(xeroContactId: $newContactId);
        $this->postJson($url)->assertUnprocessable()->assertJsonValidationErrors('xero');
        Http::assertNothingSent();
        self::assertSame($oldTenant, $sync->refresh()->tenant_id);

        $this->postJson(route('app.contacts.xero-link', $contact), ['xero_id' => $newContactId])->assertOk();
        $contactSync = XeroSync::query()->where('entity_type', 'contact')->sole();
        self::assertSame($newTenant, $contactSync->tenant_id);
        self::assertSame($newContactId, $contact->refresh()->xero_id);
        self::assertSame(2, $contactSync->attempts()->count());
        $this->postJson(route('app.xero.contacts.sync', $contact))->assertOk()->assertJsonPath('status', 'synced');
        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && str_ends_with($request->url(), '/Contacts')
            && $request->hasHeader('xero-tenant-id', $newTenant) && $request['Contacts'][0]['ContactID'] === $newContactId);

        $this->postJson($url)->assertOk()->assertJsonPath('status', 'synced');
        self::assertSame($newTenant, $sync->refresh()->tenant_id);
        self::assertNotSame($originalKey, $sync->request_key);
        self::assertSame(['failed', 'organisation_changed', 'synced'], $sync->attempts()->orderBy('id')->pluck('status')->all());
        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && str_ends_with($request->url(), '/Invoices')
            && $request->hasHeader('xero-tenant-id', $newTenant) && $request['Invoices'][0]['Contact']['ContactID'] === $newContactId);

        app(DealerIntegrationSettings::class)->connectXero($dealer->id, $oldTenant, 'other-token');
        $this->fake();
        $this->postJson($url)->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_an_old_uncertain_attempt_blocks_moving_an_invoice_even_after_a_later_rejection(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $document = $this->document($dealer, $contact);
        $document->lines()->update(['xero_code_snapshot' => '200']);
        $url = $this->sendUrl('document', $document->id);
        $this->fake(fn () => throw new ConnectionException('Timeout'));
        $this->actingAs($user)->postJson($url)->assertOk()->assertJsonPath('status', 'unknown');
        $this->fake(fn () => Http::response(['Elements' => [['ValidationErrors' => [['Message' => 'Rejected.']]]]], 400));
        $this->postJson($url)->assertOk()->assertJsonPath('status', 'failed');

        app(DealerIntegrationSettings::class)->connectXero($dealer->id, (string) Str::uuid(), 'new-token');
        $this->fake();
        $this->postJson($url)->assertUnprocessable();
        Http::assertNothingSent();
        self::assertSame(['unknown', 'failed'], XeroSync::query()->sole()->attempts()->orderBy('id')->pluck('status')->all());
    }

    public function test_contact_links_are_verified_in_the_dealers_xero_organisation(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $this->fake();
        $this->actingAs($user)->getJson(route('app.xero.contacts', ['search' => 'Customer']))->assertOk()->assertJsonPath('contacts.0.id', self::CONTACT);
        $this->postJson(route('app.contacts.xero-link', $contact), ['xero_id' => self::CONTACT])->assertOk();
        $this->postJson(route('app.contacts.xero-link', $contact), ['xero_id' => (string) Str::uuid()])->assertUnprocessable();
        self::assertSame(self::CONTACT, $contact->refresh()->xero_id);
        $foreign = Contact::factory()->forDealer(Dealer::factory()->create())->create();
        $this->postJson(route('app.contacts.xero-link', $foreign), ['xero_id' => self::CONTACT])->assertNotFound();
    }

    public function test_non_admin_and_foreign_sources_are_rejected_before_accounting_requests(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $foreignDealer = Dealer::factory()->create();
        $foreign = $this->deposit($foreignDealer, $user, Contact::factory()->forDealer($foreignDealer)->create());
        $this->fake();
        $this->actingAs($user)->postJson($this->sendUrl('deposit', $foreign->id))->assertNotFound();
        $accounts = User::factory()->forDealer($dealer)->create(['type' => 'accounts', 'permissions' => 'accounts']);
        $this->actingAs($accounts)->postJson($this->sendUrl('deposit', $foreign->id))->assertForbidden();
        $this->get(route('app.xero.index'))->assertForbidden();
        $this->getJson(route('app.xero.catalogue'))->assertForbidden();
        Http::assertNothingSent();
    }

    private function context(): array
    {
        $dealer = Dealer::factory()->create();
        $user = User::factory()->forDealer($dealer)->create(['type' => 'administrator', 'permissions' => 'administrator']);
        $contact = Contact::factory()->forDealer($dealer)->create(['xero_id' => self::CONTACT]);
        app(DealerIntegrationSettings::class)->connectXero($dealer->id, '33333333-3333-4333-8333-333333333333', 'refresh-token');

        return [$dealer, $user, $contact];
    }

    private function deposit(Dealer $dealer, User $user, Contact $contact): ContactDeposit
    {
        return ContactDeposit::query()->create(['dealer_id' => $dealer->id, 'contact_id' => $contact->id, 'user_id' => $user->id,
            'user_name' => $user->name, 'amount' => '250.00', 'cost_code' => '820', 'bank_code' => '090', 'note' => 'Deposit', 'created' => now()]);
    }

    private function document(Dealer $dealer, Contact $contact, string $direction = 'receivable', string $type = 'invoice'): FinancialDocument
    {
        $number = FinancialDocument::query()->count() + 1;
        $document = FinancialDocument::query()->create(['dealer_id' => $dealer->id, 'family' => $type === 'credit_note' ? 'credit_note' : 'invoice',
            'direction' => $direction, 'document_type' => $type, 'number' => $number, 'document_date' => '2026-10-05', 'counterparty_id' => $contact->id,
            'counterparty_name_snapshot' => 'Customer', 'net_total' => '90.00', 'vat_total' => '20.70', 'gross_total' => '110.70',
            'source_type' => 'part_sale', 'source_id' => $number]);
        $document->lines()->create(['source_line_type' => 'test', 'source_line_id' => $number, 'description_snapshot' => 'Filter',
            'quantity' => '2.000', 'unit_amount_net' => '50.00', 'discount_amount' => '10.00', 'vat_rate' => '23.00',
            'net_amount' => '90.00', 'vat_amount' => '20.70', 'gross_amount' => '110.70']);

        return $document;
    }

    private function sendUrl(string $type, int $id): string
    {
        return route('app.xero.send', ['type' => $type, 'id' => $id]);
    }

    private function fake(?callable $post = null, ?array $remote = null, string $xeroContactId = self::CONTACT): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use ($post, $remote, $xeroContactId) {
            if (str_contains($request->url(), '/connect/token')) {
                return Http::response(['access_token' => 'access-token', 'refresh_token' => 'rotated-token', 'expires_in' => 1800]);
            }
            if (str_contains($request->url(), '/Accounts')) {
                return Http::response(['Accounts' => [
                    ['Code' => '200', 'Name' => 'Sales', 'AccountID' => self::REMOTE, 'Status' => 'ACTIVE', 'Type' => 'SALES', 'TaxType' => 'OUTPUT23'],
                    ['Code' => '300', 'Name' => 'Parts purchases', 'AccountID' => self::REMOTE, 'Status' => 'ACTIVE', 'Type' => 'EXPENSE', 'TaxType' => 'INPUT23'],
                    ['Code' => '400', 'Name' => 'Margin profit', 'AccountID' => self::REMOTE, 'Status' => 'ACTIVE', 'Type' => 'REVENUE'],
                ]]);
            }
            if (str_contains($request->url(), '/TaxRates')) {
                return Http::response(['TaxRates' => [['TaxType' => 'OUTPUT23', 'Name' => 'VAT 23%', 'Status' => 'ACTIVE', 'EffectiveRate' => 23], ['TaxType' => 'NONE', 'Name' => 'Exempt', 'Status' => 'ACTIVE', 'EffectiveRate' => 0], ['TaxType' => 'INPUT23', 'Name' => 'Purchase VAT', 'Status' => 'ACTIVE', 'EffectiveRate' => 23, 'CanApplyToExpenses' => true]]]);
            }
            if ($request->method() === 'GET' && str_contains($request->url(), '/Contacts')) {
                return Http::response(['Contacts' => [['ContactID' => $xeroContactId, 'Name' => 'Customer', 'ContactStatus' => 'ACTIVE']]]);
            }
            if ($request->method() === 'POST' && str_ends_with($request->url(), '/Contacts')) {
                return Http::response(['Contacts' => [[...$request['Contacts'][0], 'ContactID' => $xeroContactId]]]);
            }
            if ($request->method() === 'GET' && $remote) {
                $endpoint = str_contains($request->url(), '/BankTransactions') ? 'BankTransactions' : (str_contains($request->url(), '/CreditNotes') ? 'CreditNotes' : 'Invoices');

                return Http::response([$endpoint => [$remote]]);
            }

            return $post ? $post($request) : $this->success($request);
        });
    }

    private function success(Request $request)
    {
        $endpoint = array_key_first($request->data());

        return Http::response([$endpoint => [$this->remoteRecord($request[$endpoint][0], $endpoint)]]);
    }

    private function remoteRecord(array $payload, string $endpoint): array
    {
        $net = $tax = 0;
        foreach ($payload['LineItems'] as $line) {
            $net += $line['UnitAmount'];
            $tax += $line['TaxAmount'] ?? 0;
        }
        $idField = match ($endpoint) {
            'BankTransactions' => 'BankTransactionID', 'CreditNotes' => 'CreditNoteID', default => 'InvoiceID'
        };

        return [...$payload, $idField => self::REMOTE, 'Total' => round($net + $tax, 2), 'TotalTax' => round($tax, 2), 'Status' => 'AUTHORISED'];
    }
}
