<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Dealer;
use App\Models\Part;
use App\Models\PartExtra;
use App\Models\PartPurchase;
use App\Models\User;
use App\Parts\PartMovementType;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class PartPurchaseManagementTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTenantTestSchema();
    }

    public function test_parts_purchase_access_matches_service_parts_and_accounts_roles(): void
    {
        $dealer = Dealer::factory()->create();

        foreach (['accounts', 'parts advisor', 'service advisor', 'service manager', 'administrator', 'super admin'] as $accessLevel) {
            $this->actingAs($this->dealerUser($dealer, $accessLevel))
                ->get(route('app.part-purchases.index'))
                ->assertOk();
        }

        foreach (['sales executive', 'sales manager', 'technician'] as $accessLevel) {
            $this->actingAs($this->dealerUser($dealer, $accessLevel))
                ->get(route('app.part-purchases.index'))
                ->assertForbidden();
        }
    }

    public function test_index_is_dealer_scoped_filterable_and_supports_saved_views(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'parts advisor');
        $supplier = $this->supplier($dealer, ['name' => 'Dublin Parts Ltd']);
        $matching = $this->postedPurchase($dealer, $supplier, ['type' => 'credit_note']);
        $this->postedPurchase($dealer, $supplier, ['supplier_reference' => 'INV-OTHER']);
        $this->postedPurchase($otherDealer, $this->supplier($otherDealer), ['type' => 'credit_note']);

        $this->actingAs($user)
            ->get(route('app.part-purchases.index', [
                'search' => 'SUP-001',
                'type' => 'credit_note',
            ]))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/PartPurchases/Index')
                ->has('purchases.data', 1)
                ->where('purchases.data.0.id', $matching->id)
                ->where('list_view.listing_key', 'part_purchases')
                ->where('summary.credit_notes', 1));
    }

    public function test_posting_an_invoice_calculates_totals_snapshots_cost_and_receives_stock(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'parts advisor');
        $supplier = $this->supplier($dealer);
        $part = $this->part($dealer, stock: '2.000', cost: '8.00');

        $response = $this->actingAs($user)->post(route('app.part-purchases.store'), [
            ...$this->validDocument($supplier, $part),
            'lines' => [[
                'part_id' => $part->id,
                'qty' => '2.500',
                'unit_cost_net' => '10.00',
                'vat_rate' => '23.00',
                'additional_description' => 'Batch A',
                'credited_purchase_line_id' => null,
            ]],
        ]);

        $response->assertSessionHasNoErrors();
        $purchase = PartPurchase::query()->sole();
        $line = $purchase->lines()->sole();

        self::assertSame('25.00', $purchase->net_total);
        self::assertSame('5.75', $purchase->vat_total);
        self::assertSame('30.75', $purchase->gross_total);
        self::assertSame('2.500', $line->qty);
        self::assertSame('10.00', $line->unit_cost_net);
        self::assertSame('5.75', $line->vat_amount);
        self::assertSame('4.500', $part->refresh()->stock);
        self::assertSame($supplier->id, $part->last_supplier_id);
        self::assertSame('10.00', $part->extra->refresh()->cost_price);

        $this->assertDatabaseHas('part_inventory_movements', [
            'part_id' => $part->id,
            'movement_type' => PartMovementType::SupplierReceipt->value,
            'quantity' => '2.500',
            'source_id' => $purchase->id,
            'source_line_id' => $line->id,
        ]);
    }

    public function test_linked_supplier_credit_note_reduces_stock_without_changing_last_cost(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'parts advisor');
        $supplier = $this->supplier($dealer);
        $part = $this->part($dealer, stock: '5.000', cost: '12.00');

        $this->actingAs($user)->post(route('app.part-purchases.store'), [
            ...$this->validDocument($supplier, $part),
            'lines' => [[
                'part_id' => $part->id,
                'qty' => '3.000',
                'unit_cost_net' => '10.00',
                'vat_rate' => '23.00',
                'additional_description' => '',
                'credited_purchase_line_id' => null,
            ]],
        ])->assertSessionHasNoErrors();

        $invoice = PartPurchase::query()->sole();
        $invoiceLine = $invoice->lines()->sole();
        self::assertSame('8.000', $part->refresh()->stock);

        $this->actingAs($user)->post(route('app.part-purchases.store'), [
            ...$this->validDocument($supplier, $part),
            'type' => 'credit_note',
            'supplier_reference' => 'CN-001',
            'credited_purchase_id' => $invoice->id,
            'lines' => [[
                'part_id' => $part->id,
                'qty' => '1.500',
                'unit_cost_net' => '10.00',
                'vat_rate' => '23.00',
                'additional_description' => 'Returned to supplier',
                'credited_purchase_line_id' => $invoiceLine->id,
            ]],
        ])->assertSessionHasNoErrors();

        $credit = PartPurchase::query()->where('type', 'credit_note')->sole();
        self::assertSame($invoice->id, $credit->credited_purchase_id);
        self::assertSame('18.45', $credit->gross_total);
        self::assertSame('6.500', $part->refresh()->stock);
        self::assertSame('10.00', $part->extra->refresh()->cost_price);
        $this->assertDatabaseHas('part_inventory_movements', [
            'movement_type' => PartMovementType::SupplierReturn->value,
            'quantity' => '-1.500',
        ]);
    }

    public function test_receiving_an_imported_part_without_extras_creates_its_cost_record(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'parts advisor');
        $supplier = $this->supplier($dealer);
        $part = Part::query()->create([
            'dealer_id' => $dealer->id,
            'status' => 'active',
            'code' => 'LEGACY-PART',
            'name' => 'Imported part without extras',
            'stock' => '0.000',
        ]);

        $this->actingAs($user)->post(route('app.part-purchases.store'), [
            ...$this->validDocument($supplier, $part),
            'lines' => [[
                'part_id' => $part->id,
                'qty' => '1.000',
                'unit_cost_net' => '7.50',
                'vat_rate' => '23.00',
                'additional_description' => '',
                'credited_purchase_line_id' => null,
            ]],
        ])->assertSessionHasNoErrors();

        self::assertSame('7.50', $part->fresh()->extra->cost_price);
    }

    public function test_credit_note_cannot_exceed_source_quantity_or_available_stock(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'parts advisor');
        $supplier = $this->supplier($dealer);
        $part = $this->part($dealer, stock: '1.000');
        $invoice = $this->postedPurchase($dealer, $supplier);
        $sourceLine = $invoice->lines()->create([
            'part_id' => $part->id,
            'part_code_snapshot' => $part->code,
            'description_snapshot' => $part->name,
            'qty' => '1.000',
            'unit_cost_net' => '10.00',
            'vat_rate' => '23.00',
            'net_amount' => '10.00',
            'vat_amount' => '2.30',
            'gross_amount' => '12.30',
        ]);

        $this->actingAs($user)->post(route('app.part-purchases.store'), [
            ...$this->validDocument($supplier, $part),
            'type' => 'credit_note',
            'credited_purchase_id' => $invoice->id,
            'lines' => [[
                'part_id' => $part->id,
                'qty' => '1.500',
                'unit_cost_net' => '10.00',
                'vat_rate' => '23.00',
                'additional_description' => '',
                'credited_purchase_line_id' => $sourceLine->id,
            ]],
        ])->assertSessionHasErrors('lines.0.qty');

        $this->actingAs($user)->post(route('app.part-purchases.store'), [
            ...$this->validDocument($supplier, $part),
            'type' => 'credit_note',
            'credited_purchase_id' => null,
            'lines' => [[
                'part_id' => $part->id,
                'qty' => '1.500',
                'unit_cost_net' => '10.00',
                'vat_rate' => '23.00',
                'additional_description' => '',
                'credited_purchase_line_id' => null,
            ]],
        ])->assertSessionHasErrors('lines.0.qty');

        self::assertSame('1.000', $part->refresh()->stock);
    }

    public function test_documents_are_read_only_and_cross_dealer_records_are_hidden(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'parts advisor');
        $purchase = $this->postedPurchase($dealer, $this->supplier($dealer));
        $otherPurchase = $this->postedPurchase($otherDealer, $this->supplier($otherDealer));

        $this->actingAs($user)
            ->get(route('app.part-purchases.show', $purchase))
            ->assertOk();

        $this->actingAs($user)
            ->get(route('app.part-purchases.show', $otherPurchase))
            ->assertNotFound();

        $this->actingAs($user)
            ->put("/app/parts/purchases/{$purchase->id}", [])
            ->assertMethodNotAllowed();
    }

    /** @param array<string, mixed> $attributes */
    private function supplier(Dealer $dealer, array $attributes = []): Contact
    {
        return Contact::query()->create([
            'dealer_id' => $dealer->id,
            'kind' => 'company',
            'type' => 'supplier',
            'status' => 'contact',
            'name' => 'Supplier Ltd',
            'first_name' => '',
            'last_name' => '',
            'email' => 'supplier'.$dealer->id.'@example.test',
            'phone_number' => '0123456789',
            'mobile' => null,
            'address' => ['town' => 'Dublin', 'country' => 'Ireland'],
            ...$attributes,
        ]);
    }

    private function part(Dealer $dealer, string $stock = '0.000', string $cost = '5.00'): Part
    {
        $part = Part::query()->create([
            'dealer_id' => $dealer->id,
            'status' => 'active',
            'code' => 'PART-'.$dealer->id,
            'name' => 'Test part',
            'stock' => $stock,
        ]);
        PartExtra::query()->create([
            'id' => $part->id,
            'stock' => 0,
            'cost_price' => $cost,
            'price' => '20.00',
            'retail_price' => '24.60',
            'retail_vat' => '23.00',
            'service_vat' => '13.50',
            'custom' => [],
        ]);

        return $part->load('extra');
    }

    /** @param array<string, mixed> $attributes */
    private function postedPurchase(Dealer $dealer, Contact $supplier, array $attributes = []): PartPurchase
    {
        return PartPurchase::query()->create([
            'dealer_id' => $dealer->id,
            'document_date' => '2026-08-20',
            'added_by' => 'Legacy user',
            'supplier_id' => $supplier->id,
            'supplier_name_snapshot' => $supplier->name,
            'supplier_address_snapshot' => $supplier->address,
            'supplier_reference' => 'SUP-001',
            'type' => 'invoice',
            'status' => 'posted',
            'xero_tracking' => [],
            'net_total' => '10.00',
            'vat_total' => '2.30',
            'gross_total' => '12.30',
            'posted_at' => now(),
            ...$attributes,
        ]);
    }

    private function dealerUser(Dealer $dealer, string $accessLevel): User
    {
        return User::factory()->forDealer($dealer)->create([
            'permissions' => $accessLevel,
            'type' => $accessLevel,
        ]);
    }

    /** @return array<string, mixed> */
    private function validDocument(Contact $supplier, Part $part): array
    {
        return [
            'type' => 'invoice',
            'supplier_id' => $supplier->id,
            'supplier_reference' => 'SUP-001',
            'document_date' => '2026-08-20',
            'credited_purchase_id' => null,
            'xero_tracking' => [],
            'lines' => [[
                'part_id' => $part->id,
                'qty' => '1.000',
                'unit_cost_net' => '10.00',
                'vat_rate' => '23.00',
                'additional_description' => '',
                'credited_purchase_line_id' => null,
            ]],
        ];
    }
}
