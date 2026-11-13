<?php

namespace Tests\Feature;

use App\Contacts\ContactData;
use App\Integrations\DealerIntegrationSettings;
use App\Integrations\SyncXeroContact;
use App\Integrations\XeroSyncData;
use App\Models\AppliedCost;
use App\Models\Contact;
use App\Models\ContactDeposit;
use App\Models\Dealer;
use App\Models\FinancialDocument;
use App\Models\Integration;
use App\Models\User;
use App\Models\VatType;
use App\Models\Vehicle;
use App\Models\VehiclePurchaseBill;
use App\Models\VehicleType;
use App\Models\XeroSync;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class XeroAdditionalFeaturesTest extends TestCase
{
    use CreatesTenantTestSchema;

    private const REMOTE = '11111111-1111-4111-8111-111111111111';

    private const CONTACT = '22222222-2222-4222-8222-222222222222';

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
        (require database_path('migrations/2026_10_06_200000_create_vehicle_purchase_bills.php'))->up();
        Schema::table('job_cards', function (Blueprint $table): void {
            $table->unsignedBigInteger('financial_document_id')->nullable();
            $table->string('xero_id')->nullable();
        });
        config(['services.xero.client_id' => 'test-client', 'services.xero.client_secret' => 'test-secret']);
        Http::preventStrayRequests();
    }

    public function test_tracking_is_validated_and_saved_on_each_invoice_line(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $this->fake();
        foreach (['vehicle_sale', 'part_sale', 'job_card'] as $sourceType) {
            $document = $this->document($dealer, $contact);
            $document->update(['source_type' => $sourceType]);
            $line = $document->lines()->sole();
            $this->actingAs($user)->postJson($this->sendUrl('document', $document->id), ['lines' => [$line->id => ['account' => '200', 'tax_type' => 'OUTPUT23', 'tracking' => [self::REMOTE => self::CONTACT]]]])
                ->assertOk()->assertJsonPath('status', 'synced');
            $sync = XeroSync::query()->where('entity_type', 'document')->where('entity_id', $document->id)->sole();
            self::assertSame('Dublin', $sync->payload['Invoices'][0]['LineItems'][0]['Tracking'][0]['Option']);
        }
        $document = $this->document($dealer, $contact);
        $line = $document->lines()->sole();
        $this->postJson($this->sendUrl('document', $document->id), ['lines' => [$line->id => ['account' => '200', 'tax_type' => 'OUTPUT23', 'tracking' => [self::REMOTE => (string) Str::uuid()]]]])->assertUnprocessable();
        self::assertFalse(XeroSync::query()->where('entity_id', $document->id)->exists());
    }

    public function test_contact_create_update_and_unchanged_repeats_use_remote_id(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $contact->update(['xero_id' => null]);
        $this->fake();
        $url = route('app.xero.contacts.sync', $contact->id);
        $this->actingAs($user)->postJson($url)->assertOk()->assertJsonPath('status', 'synced');
        self::assertSame(self::CONTACT, $contact->refresh()->xero_id);
        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && str_ends_with($request->url(), '/Contacts') && $request['Contacts'][0]['ContactNumber'] === 'H2O-'.$dealer->id.'-'.$contact->id);
        $count = count(Http::recorded());
        $this->postJson($url)->assertOk();
        self::assertCount($count, Http::recorded());
        $contact->update(['first_name' => 'Updated']);
        $this->postJson($url)->assertOk()->assertJsonPath('status', 'synced');
        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && str_ends_with($request->url(), '/Contacts') && ($request['Contacts'][0]['ContactID'] ?? null) === self::CONTACT && $request['Contacts'][0]['FirstName'] === 'Updated');
        $count = count(Http::recorded());
        $this->postJson($url)->assertOk();
        self::assertCount($count, Http::recorded());
    }

    public function test_uncertain_contact_retry_reuses_payload_and_key_and_expires(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $contact->update(['xero_id' => null]);
        $captured = [];
        $fail = true;
        $this->fake(function (Request $request) use (&$captured, &$fail) {
            $captured[] = [$request->data(), $request->header('Idempotency-Key')];
            if ($fail) {
                throw new ConnectionException('Timeout');
            }

            return Http::response(['Contacts' => [[...$request['Contacts'][0], 'ContactID' => self::CONTACT]]]);
        });
        $url = route('app.xero.contacts.sync', $contact->id);
        $this->actingAs($user)->postJson($url)->assertOk()->assertJsonPath('status', 'unknown');
        $contact->update(['first_name' => 'Changed meanwhile']);
        $fail = false;
        $this->postJson($url)->assertOk()->assertJsonPath('status', 'synced');
        self::assertSame($captured[0], $captured[1]);
        self::assertTrue(XeroSyncData::forShow(XeroSync::query()->with('attempts')->sole())['stale']);
        $this->postJson($url)->assertOk()->assertJsonPath('stale', false);
        self::assertSame('Changed meanwhile', $captured[2][0]['Contacts'][0]['FirstName']);
        $sync = XeroSync::query()->sole();
        $sync->update(['status' => 'unknown', 'first_sent_at' => now()->subMinutes(6)]);
        $this->postJson($url)->assertUnprocessable();
    }

    public function test_contact_save_syncs_and_failed_remote_does_not_lose_local_save(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $this->fake(fn (Request $request) => Http::response(['Elements' => [['ValidationErrors' => [['Message' => 'Invalid remote contact']]]]], 400));
        $warning = app(SyncXeroContact::class)->afterSave($contact, $user->id);
        self::assertSame('Invalid remote contact', $warning);
        self::assertSame('failed', XeroSync::query()->sole()->status);
        $settings = app(DealerIntegrationSettings::class);
        $settings->updateContactSync($dealer->id, false);
        $count = count(Http::recorded());
        self::assertNull(app(SyncXeroContact::class)->afterSave($contact, $user->id));
        self::assertCount($count, Http::recorded());
    }

    public function test_backoffice_bulk_is_dealer_scoped_and_requires_management_permission(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $user->update(['can_access_admin' => true, 'admin_status' => 'active', 'admin_permissions' => ['dealers.manage']]);
        $foreign = Contact::factory()->forDealer(Dealer::factory()->create())->create();
        $this->fake();
        $url = route('admin.dealers.xero-contacts.run', $dealer->id);
        $this->actingAs($user, 'admin')->postJson($url, ['after_id' => 0])->assertOk()->assertJsonCount(1, 'results')->assertJsonPath('results.0.id', $contact->id)->assertJsonPath('has_more', false);
        self::assertFalse(XeroSync::query()->where('dealer_id', $foreign->dealer_id)->exists());
        $user->update(['admin_permissions' => ['dealers.view']]);
        $this->postJson($url)->assertForbidden();
    }

    public function test_purchase_bill_is_immutable_reusable_and_persists_remote_link(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $contact->update(['type' => 'supplier']);
        $vat = VatType::query()->create(['dealer_id' => $dealer->id, 'name' => 'Purchase VAT', 'type' => 'purchases', 'rate' => 23, 'scheme' => 'qualifying', 'parts' => false]);
        $vehicle = Vehicle::query()->create(['dealer_id' => $dealer->id, 'supplier_id' => $contact->id, 'vat_type_id' => $vat->id, 'registration' => 'TEST123', 'make_name' => 'Ford', 'model_name' => 'Focus', 'purchase_price' => '123.00', 'vat' => '23.00', 'date_bought' => '2026-10-04']);
        $url = route('app.vehicles.purchase-bill.store', $vehicle->id);
        $this->actingAs($user)->postJson($url)->assertOk();
        $bill = VehiclePurchaseBill::query()->sole();
        $document = $bill->financialDocument;
        self::assertSame('123.00', $document->gross_total);
        self::assertSame('payable', $document->direction->value);
        $vehicle->update(['purchase_price' => '246.00', 'vat' => '46.00']);
        $this->postJson($url)->assertOk();
        $this->assertDatabaseCount('vehicle_purchase_bills', 1);
        self::assertSame('123.00', $document->refresh()->gross_total);
        $this->fake();
        $line = $document->lines()->sole();
        $this->postJson($this->sendUrl('document', $document->id), ['lines' => [$line->id => ['account' => '200', 'tax_type' => 'OUTPUT23']]])->assertOk()->assertJsonPath('status', 'synced');
        self::assertSame(self::REMOTE, $bill->refresh()->xero_id);
        self::assertSame(self::REMOTE, $vehicle->refresh()->xero_id);
        self::assertSame('123.00', $document->refresh()->gross_total);
    }

    public function test_pdf_uses_original_tenant_and_pdf_accept_header_and_checks_scoping(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $this->fake();
        $document = $this->document($dealer, $contact);
        $line = $document->lines()->sole();
        $this->actingAs($user)->postJson($this->sendUrl('document', $document->id), ['lines' => [$line->id => ['account' => '200', 'tax_type' => 'OUTPUT23']]])->assertOk();
        $sync = XeroSync::query()->sole();
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(fn () => Http::response('%PDF-1.4 test', 200, ['Content-Type' => 'application/pdf']));
        $this->get(route('app.xero.pdf', $sync->id))->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertContent('%PDF-1.4 test');
        Http::assertSent(fn (Request $request) => $request->hasHeader('Accept', 'application/pdf') && $request->hasHeader('xero-tenant-id', $sync->tenant_id) && str_ends_with($request->url(), '/Invoices/'.self::REMOTE));
        $otherUser = User::factory()->forDealer(Dealer::factory()->create())->create(['type' => 'administrator', 'permissions' => 'administrator']);
        $this->actingAs($otherUser)->get(route('app.xero.pdf', $sync->id))->assertNotFound();
        $this->actingAs($user);
        Integration::query()->forDealer($dealer->id)->where('name', 'intXeroTenant')->update(['value' => (string) Str::uuid()]);
        $this->getJson(route('app.xero.pdf', $sync->id))->assertUnprocessable();
    }

    public function test_contact_controller_automatically_syncs_after_save_and_keeps_saved_data_on_failure(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $data = ['kind' => 'person', 'type' => 'customer', 'first_name' => 'Local saved', 'last_name' => 'Customer',
            'email' => 'new@example.ie', 'alt_email' => '', 'mobile' => '', 'phone_number' => '',
            'address' => ['country' => 'Ireland'], 'gdpr' => ['post' => false, 'email' => false, 'sms' => false, 'phone' => false]];
        $this->fake();
        $this->actingAs($user)->post(route('app.contacts.store'), $data)->assertRedirect()->assertSessionHasNoErrors();
        $created = Contact::query()->forDealer($dealer->id)->where('email', 'new@example.ie')->sole();
        self::assertSame(self::CONTACT, $created->xero_id);
        $this->fake(fn () => Http::response(['Elements' => [['ValidationErrors' => [['Message' => 'Remote declined change']]]]], 400));
        $data['first_name'] = 'Local change retained';
        $this->put(route('app.contacts.update', $created->id), $data)->assertRedirectToRoute('app.contacts.show', $created->id)
            ->assertSessionHas('error', 'Remote declined change');
        self::assertSame('Local change retained', $created->refresh()->first_name);
    }

    public function test_existing_linked_legacy_invoice_pdf_is_verified_before_download(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $document = $this->document($dealer, $contact);
        $document->update(['xero_id' => self::REMOTE, 'xero_sync_status' => 'synced']);
        $document->refresh();
        $wrong = false;
        Http::fake(function (Request $request) use ($document, &$wrong) {
            if (str_contains($request->url(), '/connect/token')) {
                return Http::response(['access_token' => 'access-token', 'refresh_token' => 'rotated-token']);
            }
            if ($request->hasHeader('Accept', 'application/pdf')) {
                return Http::response('%PDF-1.4 original', 200, ['Content-Type' => 'application/pdf']);
            }

            return Http::response(['Invoices' => [['InvoiceID' => self::REMOTE, 'Contact' => ['ContactID' => self::CONTACT], 'Type' => 'ACCREC', 'CurrencyCode' => $document->currency, 'Total' => $wrong ? 1 : 110.70, 'Status' => 'PAID']]]);
        });
        $url = route('app.xero.documents.pdf', $document->id);
        $this->actingAs($user)->get($url)->assertOk()->assertContent('%PDF-1.4 original');
        $wrong = true;
        $this->getJson($url)->assertUnprocessable();
        self::assertSame('110.70', $document->refresh()->gross_total);
    }

    public function test_purchase_bill_rejects_existing_remote_reference_foreign_vehicle_and_invalid_totals(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $contact->update(['type' => 'supplier']);
        $vat = VatType::query()->create(['dealer_id' => $dealer->id, 'name' => 'Purchase VAT', 'type' => 'purchases', 'rate' => 23, 'scheme' => 'qualifying', 'parts' => false]);
        $vehicle = Vehicle::query()->create(['dealer_id' => $dealer->id, 'supplier_id' => $contact->id, 'vat_type_id' => $vat->id, 'registration' => 'TEST123', 'make_name' => 'Ford', 'model_name' => 'Focus', 'purchase_price' => '123.00', 'vat' => '12.00', 'date_bought' => '2026-10-04']);
        $url = route('app.vehicles.purchase-bill.store', $vehicle->id);
        $this->actingAs($user)->postJson($url)->assertUnprocessable();
        $vehicle->update(['vat' => '23.00', 'xero_id' => self::REMOTE]);
        $this->postJson($url)->assertUnprocessable();
        $otherUser = User::factory()->forDealer(Dealer::factory()->create())->create(['type' => 'administrator', 'permissions' => 'administrator']);
        $this->actingAs($otherUser)->postJson($url)->assertNotFound();
        $this->assertDatabaseCount('vehicle_purchase_bills', 0);
        Http::assertNothingSent();
    }

    public function test_xero_import_creates_links_and_updates_contacts_without_changing_consent_or_sending_back(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $user->update(['can_access_admin' => true, 'admin_status' => 'active', 'admin_permissions' => ['dealers.manage']]);
        $contact->update(['gdpr' => ['email' => 'no'], 'custom' => ['Keep' => 'value']]);
        $unlinked = Contact::factory()->forDealer($dealer)->create(['first_name' => 'Jane', 'last_name' => 'Buyer', 'email' => 'jane@example.test', 'xero_id' => '00000000-0000-0000-0000-000000000000']);
        $rows = [
            ['ContactID' => self::CONTACT, 'Name' => 'Updated Person', 'EmailAddress' => 'new@example.test', 'ContactStatus' => 'ACTIVE', 'Addresses' => [['AddressType' => 'STREET', 'AddressLine1' => 'Main Street', 'City' => 'Sligo']], 'Phones' => [['PhoneType' => 'MOBILE', 'PhoneAreaCode' => '087', 'PhoneNumber' => '1234567']]],
            ['ContactID' => self::REMOTE, 'Name' => ' Jane  Buyer ', 'EmailAddress' => 'JANE@example.test'],
            ['ContactID' => '55555555-5555-4555-8555-555555555555', 'Name' => 'New Supplier', 'IsSupplier' => true, 'IsCustomer' => true],
        ];
        $this->fakeImport($rows);
        $url = route('admin.dealers.xero-contacts.import', $dealer->id);
        $this->actingAs($user, 'admin')->postJson($url, ['page' => 1])->assertOk()->assertJsonPath('results.0.status', 'updated')->assertJsonPath('results.1.status', 'linked')->assertJsonPath('results.2.status', 'imported')->assertJsonPath('has_more', false);
        self::assertSame('Updated', $contact->refresh()->first_name);
        self::assertSame('Person', $contact->last_name);
        self::assertSame('Main Street', $contact->address['address line 1']);
        self::assertSame('0871234567', $contact->mobile);
        self::assertSame(['email' => 'no'], $contact->gdpr);
        self::assertSame(['Keep' => 'value'], $contact->custom);
        self::assertSame(self::REMOTE, $unlinked->refresh()->xero_id);
        self::assertSame('both', Contact::where('name', 'New Supplier')->sole()->type);
        self::assertSame('person', ContactData::forForm(Contact::where('name', 'New Supplier')->sole())['kind']);
        self::assertSame(3, Contact::count());
        $this->postJson($url, ['page' => 1])->assertOk();
        self::assertSame(3, Contact::count());
        app(SyncXeroContact::class)->send($contact, $user->id);
        Http::assertNotSent(fn (Request $request) => $request->method() === 'POST' && str_contains($request->url(), '/Contacts'));
        Http::assertSent(fn (Request $request) => $request->method() === 'GET' && $request['page'] === 1 && $request['pageSize'] === 100 && $request->header('xero-tenant-id')[0] === '33333333-3333-4333-8333-333333333333');
    }

    public function test_xero_import_rejects_ambiguous_archived_conflicting_and_foreign_local_references(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $user->update(['can_access_admin' => true, 'admin_status' => 'active', 'admin_permissions' => ['dealers.manage']]);
        $contact->update(['first_name' => 'Same', 'last_name' => 'Name', 'email' => 'same@example.test']);
        $archived = Contact::factory()->forDealer($dealer)->create(['status' => 'archived', 'xero_id' => null]);
        $foreign = Contact::factory()->forDealer(Dealer::factory()->create())->create(['xero_id' => null]);
        $this->fakeImport([
            ['ContactID' => self::REMOTE, 'Name' => 'Wrong Name', 'EmailAddress' => 'same@example.test'],
            ['ContactID' => self::REMOTE, 'Name' => 'Same Name'],
            ['ContactID' => self::REMOTE, 'Name' => 'Archived', 'ContactNumber' => 'H2O-CONTACT-'.$archived->id],
            ['ContactID' => self::REMOTE, 'Name' => 'Foreign', 'ContactNumber' => 'H2O-CONTACT-'.$foreign->id],
            ['ContactID' => self::REMOTE, 'Name' => 'Conflict', 'ContactNumber' => 'H2O-'.$dealer->id.'-'.$contact->id],
            ['ContactID' => '00000000-0000-0000-0000-000000000000', 'Name' => 'Zero ID'],
        ]);
        $url = route('admin.dealers.xero-contacts.import', $dealer->id);
        $response = $this->actingAs($user, 'admin')->postJson($url, ['page' => 1])->assertOk()->assertJsonCount(6, 'results');
        self::assertSame(['failed', 'failed', 'failed', 'failed', 'failed', 'skipped'], array_column($response->json('results'), 'status'));
        self::assertSame(3, Contact::count());
        self::assertSame(self::CONTACT, $contact->refresh()->xero_id);
        $user->update(['admin_permissions' => ['dealers.view']]);
        $this->postJson($url, ['page' => 1])->assertForbidden();
    }

    public function test_xero_import_links_contacts_with_previously_exported_cinch_numbers(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $user->update(['can_access_admin' => true, 'admin_status' => 'active', 'admin_permissions' => ['dealers.manage']]);
        $contact->update(['xero_id' => null]);
        $this->fakeImport([
            ['ContactID' => self::REMOTE, 'Name' => 'Previously Exported', 'ContactNumber' => 'CINCH-'.$dealer->id.'-'.$contact->id],
        ]);

        $this->actingAs($user, 'admin')->postJson(route('admin.dealers.xero-contacts.import', $dealer->id), ['page' => 1])
            ->assertOk()->assertJsonPath('results.0.status', 'linked');
        self::assertSame(self::REMOTE, $contact->refresh()->xero_id);
        $this->assertDatabaseCount('contacts', 1);
    }

    public function test_xero_import_pages_are_bounded_and_api_failure_does_not_create_contacts(): void
    {
        [$dealer, $user] = $this->context();
        $user->update(['can_access_admin' => true, 'admin_status' => 'active', 'admin_permissions' => ['dealers.manage']]);
        $rows = array_fill(0, 100, ['ContactID' => '', 'Name' => 'Skipped']);
        $this->fakeImport($rows);
        $url = route('admin.dealers.xero-contacts.import', $dealer->id);
        $this->actingAs($user, 'admin')->postJson($url, ['page' => 1])->assertOk()->assertJsonCount(100, 'results')->assertJsonPath('has_more', true);
        $this->postJson($url, ['page' => 0])->assertUnprocessable();
        $this->fakeImport([], 429);
        $this->postJson($url, ['page' => 2])->assertUnprocessable()->assertJsonValidationErrors('xero');
        self::assertSame(1, Contact::count());
    }

    private function fakeImport(array $rows, int $status = 200): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => str_contains($request->url(), '/connect/token')
            ? Http::response(['access_token' => 'access-token', 'refresh_token' => 'rotated-token', 'expires_in' => 1800])
            : Http::response(['Contacts' => $rows], $status));
    }

    private function context(): array
    {
        $dealer = Dealer::factory()->create();
        $user = User::factory()->forDealer($dealer)->create(['type' => 'administrator', 'permissions' => 'administrator']);
        $contact = Contact::factory()->forDealer($dealer)->create(['xero_id' => self::CONTACT]);
        app(DealerIntegrationSettings::class)->connectXero($dealer->id, '33333333-3333-4333-8333-333333333333', 'refresh-token');

        return [$dealer, $user, $contact];
    }

    public function test_vehicle_supplier_invoice_actions_allow_accounts_and_sales_managers_without_integration_management(): void
    {
        [$dealer, $user, $contact] = $this->context();
        foreach (['accounts', 'sales manager'] as $role) {
            $user->update(['type' => $role, 'permissions' => $role]);
            $vehicle = $this->purchaseVehicle($dealer, $contact);
            $this->actingAs($user)->getJson(route('app.vehicles.purchase-bill.show', $vehicle))->assertOk()->assertJsonPath('document', null);
            Http::assertNothingSent();
            $this->postJson(route('app.vehicles.purchase-bill.store', $vehicle))->assertOk()->assertJsonCount(1, 'document.lines');
            $bill = VehiclePurchaseBill::query()->where('vehicle_id', $vehicle->id)->sole();
            $line = $bill->financialDocument->lines()->sole();
            $line->update(['xero_code_snapshot' => '435']);
            $this->fake();
            $this->getJson(route('app.vehicles.purchase-bill.catalogue', $vehicle))->assertOk()->assertJsonPath('accounts.0.code', '200');
            $this->getJson(route('app.vehicles.purchase-bill.tracking', $vehicle))->assertOk()->assertJsonPath('categories.0.name', 'Branch');
            $url = route('app.vehicles.purchase-bill.send', $vehicle);
            $this->postJson($url)->assertUnprocessable()
                ->assertJsonValidationErrors("lines.{$line->id}.account");
            Http::assertNotSent(fn (Request $request) => $request->method() === 'POST' && str_ends_with($request->url(), '/Invoices'));
            $this->postJson($url, ['lines' => [$line->id => ['account' => '200', 'tax_type' => 'OUTPUT23']]])->assertOk()->assertJsonPath('status', 'synced');
            Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/Invoices')
                && $request['Invoices'][0]['LineItems'][0]['AccountCode'] === '200');
            self::assertSame(self::REMOTE, $vehicle->refresh()->xero_id);
            self::assertSame(self::REMOTE, $bill->refresh()->xero_id);
            $count = count(Http::recorded());
            $this->postJson($url)->assertOk()->assertJsonPath('status', 'synced');
            self::assertCount($count, Http::recorded());
            $sync = XeroSync::query()->where('entity_id', $bill->financial_document_id)->sole();
            $this->fake(remote: $this->remoteRecord($sync->payload['Invoices'][0], 'Invoices'));
            $this->postJson(route('app.vehicles.purchase-bill.inspect', $vehicle))->assertOk()->assertJsonPath('remote_id', self::REMOTE);
            $this->postJson($this->sendUrl('document', $bill->financial_document_id))->assertForbidden();
            $this->getJson(route('app.xero.catalogue'))->assertForbidden();
            $this->fake();
        }
    }

    public function test_vehicle_supplier_invoice_retry_reuses_saved_payload_and_key(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $vehicle = $this->purchaseVehicle($dealer, $contact);
        $this->actingAs($user)->postJson(route('app.vehicles.purchase-bill.store', $vehicle))->assertOk();
        $bill = VehiclePurchaseBill::query()->sole();
        $line = $bill->financialDocument->lines()->sole();
        $captured = [];
        $fail = true;
        $this->fake(function (Request $request) use (&$captured, &$fail) {
            $captured[] = [$request->data(), $request->header('Idempotency-Key')];
            if ($fail) {
                throw new ConnectionException('Timeout');
            }

            return $this->success($request);
        });
        $url = route('app.vehicles.purchase-bill.send', $vehicle);
        $this->postJson($url, ['lines' => [$line->id => ['account' => '200', 'tax_type' => 'OUTPUT23']]])->assertOk()->assertJsonPath('status', 'unknown');
        $vehicle->update(['purchase_price' => '246.00', 'vat' => '46.00']);
        $fail = false;
        $this->postJson($url, ['lines' => [$line->id => ['account' => '900', 'tax_type' => 'CHANGED']]])->assertOk()->assertJsonPath('status', 'synced');
        self::assertSame($captured[0], $captured[1]);
        self::assertSame('123.00', $bill->financialDocument->gross_total);
        $this->assertDatabaseCount('vehicle_purchase_bills', 1);
    }

    public function test_vehicle_supplier_invoice_endpoints_reject_other_dealers_roles_and_archived_vehicles(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $vehicle = $this->purchaseVehicle($dealer, $contact);
        $other = $this->purchaseVehicle(Dealer::factory()->create(), $contact);
        $read = ['show', 'catalogue', 'tracking'];
        $write = ['store', 'send', 'inspect', 'verify'];
        $this->actingAs($user);
        foreach ($read as $action) {
            $this->getJson(route('app.vehicles.purchase-bill.'.$action, $other))->assertNotFound();
        }
        foreach ($write as $action) {
            $this->postJson(route('app.vehicles.purchase-bill.'.$action, $other))->assertNotFound();
        }
        $user->update(['type' => 'sales executive', 'permissions' => 'sales executive']);
        foreach ($read as $action) {
            $this->getJson(route('app.vehicles.purchase-bill.'.$action, $vehicle))->assertForbidden();
        }
        foreach ($write as $action) {
            $this->postJson(route('app.vehicles.purchase-bill.'.$action, $vehicle))->assertForbidden();
        }
        $user->update(['type' => 'accounts', 'permissions' => 'accounts']);
        $this->postJson(route('app.vehicles.purchase-bill.send', $vehicle))->assertNotFound();
        $this->postJson(route('app.vehicles.purchase-bill.inspect', $vehicle))->assertNotFound();
        $vehicle->update(['archive' => true]);
        foreach ($write as $action) {
            $this->postJson(route('app.vehicles.purchase-bill.'.$action, $vehicle))->assertForbidden();
        }
        $this->assertDatabaseCount('vehicle_purchase_bills', 0);
        Http::assertNothingSent();
    }

    public function test_legacy_vehicle_supplier_invoice_is_verified_without_creating_another_bill(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $vehicle = $this->purchaseVehicle($dealer, $contact);
        $vehicle->update(['xero_id' => self::REMOTE]);
        $this->actingAs($user)->getJson(route('app.vehicles.purchase-bill.show', $vehicle))->assertOk()->assertJsonPath('legacy_xero_id', self::REMOTE)->assertJsonPath('document', null);
        Http::assertNothingSent();
        $remote = ['InvoiceID' => self::REMOTE, 'InvoiceNumber' => 'Original supplier bill', 'Type' => 'ACCPAY', 'Contact' => ['ContactID' => self::CONTACT],
            'CurrencyCode' => 'EUR', 'Total' => 123, 'DateString' => '2026-10-04T00:00:00', 'Status' => 'SUBMITTED'];
        $this->fake(remote: $remote);
        $url = route('app.vehicles.purchase-bill.verify', $vehicle);
        $this->postJson($url)->assertOk()->assertJsonPath('remote_id', self::REMOTE)->assertJsonPath('status', 'SUBMITTED');
        foreach ([['Total' => 124], ['Type' => 'ACCREC'], ['CurrencyCode' => 'GBP'], ['DateString' => '2026-10-03'], ['Status' => 'VOIDED'], ['Contact' => ['ContactID' => self::REMOTE]]] as $mismatch) {
            $this->fake(remote: array_replace($remote, $mismatch));
            $this->postJson($url)->assertUnprocessable()->assertJsonValidationErrors('xero');
            Http::assertNotSent(fn (Request $request) => $request->method() === 'POST' && str_contains($request->url(), '/Invoices'));
        }
        self::assertSame(self::REMOTE, $vehicle->refresh()->xero_id);
        $this->assertDatabaseCount('vehicle_purchase_bills', 0);
        $this->assertDatabaseCount('xero_syncs', 0);
    }

    public function test_disconnected_xero_reports_validation_error_without_sending_the_supplier_invoice(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $vehicle = $this->purchaseVehicle($dealer, $contact);
        $this->actingAs($user)->postJson(route('app.vehicles.purchase-bill.store', $vehicle))->assertOk();
        Integration::query()->forDealer($dealer->id)->where('name', 'intXeroStatus')->update(['value' => 'inactive']);
        $this->postJson(route('app.vehicles.purchase-bill.send', $vehicle))->assertUnprocessable()->assertJsonValidationErrors('xero');
        $this->assertDatabaseCount('xero_syncs', 0);
        Http::assertNothingSent();
    }

    public function test_supplier_invoice_includes_only_flagged_dealer_purchase_costs_once(): void
    {
        [$dealer, $user, $contact] = $this->context();
        $vehicle = $this->purchaseVehicle($dealer, $contact);
        $type = VehicleType::query()->create(['dealer_id' => $dealer->id, 'name' => 'Retail', 'type' => 'used vehicle', 'xero_purchase_qualifying_code' => '310']);
        $vehicle->update(['type_id' => $type->id]);
        foreach ([[true, $dealer->id], [false, $dealer->id], [true, $dealer->id + 1]] as [$flag, $owner]) {
            AppliedCost::query()->create(['dealer_id' => $owner, 'vehicle_id' => $vehicle->id, 'status' => 'active',
                'is_supplier_invoice' => $flag, 'amount' => '10.00', 'vat' => '2.30', 'vat_rate' => '23.00', 'cost_name_snapshot' => 'Delivery']);
        }
        $this->actingAs($user)->postJson(route('app.vehicles.purchase-bill.store', $vehicle))->assertOk()->assertJsonCount(2, 'document.lines');
        $bill = VehiclePurchaseBill::query()->sole();
        $document = $bill->financialDocument;
        self::assertSame('110.00', $document->net_total);
        self::assertSame('135.30', $document->gross_total);
        self::assertSame(['310', '310'], $document->lines->pluck('xero_code_snapshot')->all());
        $this->postJson(route('app.vehicles.purchase-bill.store', $vehicle))->assertOk();
        self::assertSame(2, $document->lines()->count());
        Http::assertNothingSent();
    }

    private function purchaseVehicle(Dealer $dealer, Contact $contact): Vehicle
    {
        $contact->update(['type' => 'supplier']);
        $vat = VatType::query()->create(['dealer_id' => $dealer->id, 'name' => 'Purchase VAT', 'type' => 'purchases', 'rate' => 23, 'scheme' => 'qualifying', 'parts' => false]);

        return Vehicle::query()->create(['dealer_id' => $dealer->id, 'supplier_id' => $contact->id, 'vat_type_id' => $vat->id, 'status' => 'stock',
            'registration' => 'TEST123', 'make_name' => 'Ford', 'model_name' => 'Focus', 'purchase_price' => '123.00', 'vat' => '23.00', 'date_bought' => '2026-10-04']);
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

    private function fake(?callable $post = null, ?array $remote = null): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use ($post, $remote) {
            if (str_contains($request->url(), '/connect/token')) {
                return Http::response(['access_token' => 'access-token', 'refresh_token' => 'rotated-token', 'expires_in' => 1800]);
            }
            if (str_contains($request->url(), '/Accounts')) {
                return Http::response(['Accounts' => [['Code' => '200', 'Name' => 'Sales', 'AccountID' => self::REMOTE, 'Status' => 'ACTIVE']]]);
            }
            if (str_contains($request->url(), '/TaxRates')) {
                return Http::response(['TaxRates' => [['TaxType' => 'OUTPUT23', 'Name' => 'VAT 23%', 'Status' => 'ACTIVE', 'EffectiveRate' => 23], ['TaxType' => 'NONE', 'Name' => 'Exempt', 'Status' => 'ACTIVE', 'EffectiveRate' => 0]]]);
            }
            if (str_contains($request->url(), '/TrackingCategories')) {
                return Http::response(['TrackingCategories' => [['TrackingCategoryID' => self::REMOTE, 'Name' => 'Branch', 'Status' => 'ACTIVE', 'Options' => [['TrackingOptionID' => self::CONTACT, 'Name' => 'Dublin', 'Status' => 'ACTIVE']]]]]);
            }
            if (str_contains($request->url(), '/Contacts') && $request->method() === 'POST') {
                return $post ? $post($request) : Http::response(['Contacts' => [[...$request['Contacts'][0], 'ContactID' => self::CONTACT, 'ContactStatus' => 'ACTIVE']]]);
            }
            if (str_contains($request->url(), '/Contacts')) {
                return Http::response(['Contacts' => [['ContactID' => self::CONTACT, 'Name' => 'Customer', 'ContactStatus' => 'ACTIVE']]]);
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
