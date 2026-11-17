<?php

namespace Tests\Feature;

use App\Integrations\DealerIntegrationSettings;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

final class VehicleSupplierCreditNoteTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
        $this->records();
    }

    public function test_new_stock_vehicle_can_be_returned_on_an_immutable_supplier_credit_note(): void
    {
        $actor = User::query()->findOrFail(10);

        $this->actingAs($actor)->get(route('app.vehicles.show', 100))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('actions.supplier_credit_note_url', route('app.vehicles.supplier-credit-note', 100))
                ->where('vehicle.supplier_credit_note', null));

        $url = route('app.vehicles.supplier-credit-note', 100);
        $payload = [
            'document_date' => '2026-08-28',
            'supplier_reference' => 'SUP-CN-9001',
            'reason' => 'Vehicle specification did not match the order.',
        ];
        $response = $this->actingAs($actor)->post($url, $payload);

        $response->assertSessionHasNoErrors()->assertSessionHas('status', 'Vehicle returned to supplier on SCN-1.');
        $credit = DB::table('vehicle_supplier_credit_notes')->first();
        $this->assertNotNull($credit);
        $response->assertRedirectToRoute('app.financial-documents.show', $credit->financial_document_id);
        $this->assertDatabaseHas('vehicle_supplier_credit_notes', [
            'vehicle_id' => 100,
            'supplier_id' => 20,
            'vat_type_id' => 30,
            'number' => 1,
            'supplier_reference' => 'SUP-CN-9001',
            'vat_rate' => '23.00',
            'net_total' => '10000.00',
            'vat_total' => '2300.00',
            'gross_total' => '12300.00',
            'posted_by_user_id' => 10,
        ]);
        $this->assertDatabaseHas('financial_documents', [
            'id' => $credit->financial_document_id,
            'family' => 'supplier_credit_note',
            'direction' => 'payable',
            'document_type' => 'credit_note',
            'counterparty_id' => 20,
            'counterparty_name_snapshot' => 'Manufacturer Ireland',
            'reference' => 'SUP-CN-9001',
            'net_total' => '10000.00',
            'vat_total' => '2300.00',
            'gross_total' => '12300.00',
            'source_type' => 'vehicle_supplier_credit_note',
        ]);
        $this->assertDatabaseHas('financial_document_lines', [
            'financial_document_id' => $credit->financial_document_id,
            'catalogue_item_id' => 100,
            'catalogue_item_type' => 'vehicle',
            'quantity' => '1.000',
            'unit_amount_net' => '10000.00',
            'vat_rate' => '23.00',
            'xero_code_snapshot' => 'NEW-STOCK',
        ]);
        $this->assertDatabaseHas('vehicles', [
            'id' => 100,
            'status' => 'archived',
            'archive' => true,
        ]);
        $this->assertDatabaseHas('vehicle_extras', ['id' => 100, 'advertise' => 'no']);
        $this->assertDatabaseHas('notes', [
            'notable_type' => 'vehicle',
            'notable_id' => 100,
            'author_user_id' => 10,
        ]);

        $this->actingAs($actor)->get(route('app.vehicles.show', 100))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('vehicle.status', 'archived')
                ->where('vehicle.supplier_credit_note.document', 'SCN-000001')
                ->where('vehicle.supplier_credit_note.gross_total', 12300)
                ->where('actions.supplier_credit_note_url', null));

        config(['services.xero.client_id' => 'test-client', 'services.xero.client_secret' => 'test-secret']);
        app(DealerIntegrationSettings::class)->connectXero(1, 'tenant-a', 'refresh-token');
        Http::fake();

        $this->post($url, $payload)
            ->assertRedirectToRoute('app.financial-documents.show', $credit->financial_document_id)
            ->assertSessionHas('status', 'A supplier credit note has already been posted for this vehicle.');

        $actor->update(['permissions' => 'sales executive', 'type' => 'sales executive']);
        $this->actingAs($actor)->post($url, $payload)->assertForbidden();

        Http::assertNothingSent();
        $this->assertDatabaseCount('vehicle_supplier_credit_notes', 1);
        $this->assertDatabaseCount('financial_documents', 1);
    }

    public function test_used_vehicle_cannot_be_returned_through_the_new_vehicle_supplier_flow(): void
    {
        $actor = User::query()->findOrFail(10);

        $this->actingAs($actor)->get(route('app.vehicles.show', 101))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('actions.supplier_credit_note_url', null));

        $this->actingAs($actor)->post(route('app.vehicles.supplier-credit-note', 101), [
            'document_date' => '2026-08-28',
            'supplier_reference' => 'INVALID',
            'reason' => 'Used vehicle return attempt.',
        ])->assertForbidden();

        $this->assertDatabaseCount('vehicle_supplier_credit_notes', 0);
        $this->assertDatabaseCount('financial_documents', 0);
        $this->assertDatabaseHas('vehicles', ['id' => 101, 'status' => 'stock', 'archive' => false]);
    }

    private function records(): void
    {
        DB::table('dealers')->insert([
            'id' => 1,
            'name' => 'Dealer',
            'email' => 'dealer@example.test',
            'contact_number' => '1',
            'currency' => 'EUR',
        ]);
        DB::table('users')->insert([
            'id' => 10,
            'name' => 'Accounts User',
            'email' => 'accounts@example.test',
            'password' => 'x',
            'status' => 'active',
            'permissions' => 'accounts',
            'type' => 'accounts',
            'dealer_id' => 1,
        ]);
        DB::table('contacts')->insert([
            'id' => 20,
            'kind' => 'company',
            'first_name' => '',
            'last_name' => '',
            'name' => 'Manufacturer Ireland',
            'email' => 'supplier@example.test',
            'phone_number' => '012345678',
            'status' => 'active',
            'dealer_id' => 1,
            'type' => 'supplier',
            'address' => json_encode(['line_1' => 'Supplier Road', 'city' => 'Dublin']),
        ]);
        DB::table('vat_types')->insert([
            'id' => 30,
            'dealer_id' => 1,
            'name' => 'Vehicle purchase VAT',
            'rate' => 23,
            'status' => 'active',
            'scheme' => 'qualifying',
            'type' => 'purchases',
            'parts' => false,
        ]);
        DB::table('vehicle_types')->insert([
            ['id' => 40, 'dealer_id' => 1, 'name' => 'New vehicle', 'type' => 'new vehicle', 'status' => 'active', 'xero_p_code' => 'NEW-STOCK'],
            ['id' => 41, 'dealer_id' => 1, 'name' => 'Used vehicle', 'type' => 'used vehicle', 'status' => 'active', 'xero_p_code' => 'USED-STOCK'],
        ]);
        DB::table('vehicles')->insert([
            [
                'id' => 100, 'dealer_id' => 1, 'registration' => '261-D-100', 'chassis' => 'NEWVIN100',
                'make_name' => 'New', 'model_name' => 'Vehicle', 'status' => 'stock', 'stock_number' => 100,
                'purchase_price' => 12300, 'vat' => 2300, 'vat_type_id' => 30, 'supplier_id' => 20,
                'supplier_name' => 'Manufacturer Ireland', 'type' => 'new vehicle', 'type_id' => 40,
            ],
            [
                'id' => 101, 'dealer_id' => 1, 'registration' => '251-D-101', 'chassis' => 'USEDVIN101',
                'make_name' => 'Used', 'model_name' => 'Vehicle', 'status' => 'stock', 'stock_number' => 101,
                'purchase_price' => 12300, 'vat' => 2300, 'vat_type_id' => 30, 'supplier_id' => 20,
                'supplier_name' => 'Manufacturer Ireland', 'type' => 'used vehicle', 'type_id' => 41,
            ],
        ]);
        DB::table('vehicle_extras')->insert([
            ['id' => 100, 'advertise' => 'yes', 'trade_in' => 'no'],
            ['id' => 101, 'advertise' => 'yes', 'trade_in' => 'no'],
        ]);
    }
}
