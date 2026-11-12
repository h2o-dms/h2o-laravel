<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Dealer;
use App\Models\Part;
use App\Models\PartExtra;
use App\Models\PartInventoryMovement;
use App\Models\PartPurchase;
use App\Models\PartPurchaseLine;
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
        $dealer = Dealer::factory()->create(['active_period_start' => '2026-08-20', 'active_period_end' => '2026-08-20']);
        $user = $this->dealerUser($dealer, 'parts advisor');
        $supplier = $this->supplier($dealer);
        $part = $this->part($dealer, stock: '2.000', cost: '8.00');

        foreach (['2026-08-19', '2026-08-21'] as $outsidePeriod) {
            $this->actingAs($user)->post(route('app.part-purchases.store'), [
                ...$this->validDocument($supplier, $part), 'document_date' => $outsidePeriod,
            ])->assertSessionHasErrors('document_date');
        }
        $this->assertPostingStateUnchanged($part, '2.000', '8.00', 0, 0, 0);
        $this->assertDatabaseCount('financial_documents', 0);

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

        self::assertNull($purchase->credited_purchase_id);
        self::assertSame('25.00', $purchase->net_total);
        self::assertSame('5.75', $purchase->vat_total);
        self::assertSame('30.75', $purchase->gross_total);
        self::assertSame('2.500', $line->qty);
        self::assertSame('10.00', $line->unit_cost_net);
        self::assertSame('5.75', $line->vat_amount);
        self::assertSame('Batch A', $line->additional_description_snapshot);
        self::assertNull($line->credited_purchase_line_id);
        self::assertSame('4.500', $part->refresh()->stock);
        self::assertSame($supplier->id, $part->last_supplier_id);
        self::assertSame('10.00', $part->extra->refresh()->cost_price);

        $this->get(route('app.parts.index', ['valuation_date' => now(config('h2o.display_timezone'))->toDateString()]))
            ->assertInertia(fn (Assert $page): Assert => $page->where('stock_valuation.value', '45.00'));

        $this->assertDatabaseHas('part_inventory_movements', [
            'part_id' => $part->id,
            'movement_type' => PartMovementType::SupplierReceipt->value,
            'quantity' => '2.500',
            'source_id' => $purchase->id,
            'source_line_id' => $line->id,
        ]);
        self::assertSame(1, PartInventoryMovement::query()
            ->where('source_type', 'part_purchase')
            ->where('source_id', $purchase->id)
            ->where('source_line_id', $line->id)
            ->count());
    }

    public function test_blank_additional_description_falls_back_to_the_part_description(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'parts advisor');
        $supplier = $this->supplier($dealer);
        $part = $this->part($dealer);

        $this->actingAs($user)
            ->post(route('app.part-purchases.store'), $this->validDocument($supplier, $part))
            ->assertSessionHasNoErrors();

        self::assertSame($part->name, PartPurchase::query()->sole()->lines()->sole()->additional_description_snapshot);
    }

    public function test_linked_supplier_credit_note_persists_sources_and_posts_one_return_per_line(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'parts advisor');
        $supplier = $this->supplier($dealer);
        $firstPart = $this->part($dealer, stock: '5.000', cost: '12.00');
        $secondPart = $this->part($dealer, stock: '5.000', cost: '20.00');

        $this->actingAs($user)->post(route('app.part-purchases.store'), [
            ...$this->validDocument($supplier, $firstPart),
            'lines' => [
                [
                    'part_id' => $firstPart->id,
                    'qty' => '3.000',
                    'unit_cost_net' => '10.00',
                    'vat_rate' => '23.00',
                    'additional_description' => '',
                    'credited_purchase_line_id' => null,
                ],
                [
                    'part_id' => $secondPart->id,
                    'qty' => '4.000',
                    'unit_cost_net' => '15.00',
                    'vat_rate' => '23.00',
                    'additional_description' => '',
                    'credited_purchase_line_id' => null,
                ],
            ],
        ])->assertSessionHasNoErrors();

        $invoice = PartPurchase::query()->sole();
        $invoiceLines = $invoice->lines()->get()->keyBy('part_id');

        $dealer->update(['active_period_start' => '2026-08-20', 'active_period_end' => '2026-08-20']);
        $this->post(route('app.part-purchases.store'), [
            ...$this->creditDocument($supplier, $firstPart, $invoice->id, $invoiceLines[$firstPart->id]->id),
            'document_date' => '2026-08-21',
        ])->assertSessionHasErrors('document_date');
        $this->assertPostingStateUnchanged($firstPart, '8.000', '10.00', 1, 2, 2);
        $this->assertDatabaseCount('financial_documents', 1);

        $this->actingAs($user)->post(route('app.part-purchases.store'), [
            ...$this->validDocument($supplier, $firstPart),
            'type' => 'credit_note',
            'supplier_reference' => 'CN-001',
            'credited_purchase_id' => $invoice->id,
            'lines' => [
                [
                    'part_id' => $firstPart->id,
                    'qty' => '1.500',
                    'unit_cost_net' => '10.00',
                    'vat_rate' => '23.00',
                    'additional_description' => 'Returned to supplier',
                    'credited_purchase_line_id' => $invoiceLines[$firstPart->id]->id,
                ],
                [
                    'part_id' => $secondPart->id,
                    'qty' => '2.000',
                    'unit_cost_net' => '15.00',
                    'vat_rate' => '23.00',
                    'additional_description' => '',
                    'credited_purchase_line_id' => $invoiceLines[$secondPart->id]->id,
                ],
            ],
        ])->assertSessionHasNoErrors();

        $credit = PartPurchase::query()->where('type', 'credit_note')->sole();
        $creditLines = $credit->lines()->get()->keyBy('part_id');

        self::assertSame($invoice->id, $credit->credited_purchase_id);
        self::assertSame($invoiceLines[$firstPart->id]->id, $creditLines[$firstPart->id]->credited_purchase_line_id);
        self::assertSame($invoiceLines[$secondPart->id]->id, $creditLines[$secondPart->id]->credited_purchase_line_id);
        self::assertSame('6.500', $firstPart->refresh()->stock);
        self::assertSame('7.000', $secondPart->refresh()->stock);
        self::assertSame('10.00', $firstPart->extra->refresh()->cost_price);
        self::assertSame('15.00', $secondPart->extra->refresh()->cost_price);

        $returnMovements = PartInventoryMovement::query()
            ->where('source_type', 'part_supplier_credit_note')
            ->where('source_id', $credit->id)
            ->get();

        self::assertCount(2, $returnMovements);
        foreach ($creditLines as $creditLine) {
            self::assertSame(1, $returnMovements
                ->where('source_line_id', $creditLine->id)
                ->where('movement_type', PartMovementType::SupplierReturn)
                ->count());
        }
        $this->assertDatabaseHas('part_inventory_movements', [
            'part_id' => $firstPart->id,
            'movement_type' => PartMovementType::SupplierReturn->value,
            'quantity' => '-1.500',
            'source_id' => $credit->id,
            'source_line_id' => $creditLines[$firstPart->id]->id,
        ]);
        $this->assertDatabaseHas('part_inventory_movements', [
            'part_id' => $secondPart->id,
            'movement_type' => PartMovementType::SupplierReturn->value,
            'quantity' => '-2.000',
            'source_id' => $credit->id,
            'source_line_id' => $creditLines[$secondPart->id]->id,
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

    public function test_credit_note_requires_purchase_and_line_sources_without_mutation(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'parts advisor');
        $supplier = $this->supplier($dealer);
        $part = $this->part($dealer, stock: '5.000', cost: '12.00');

        $purchaseCount = PartPurchase::query()->count();
        $lineCount = PartPurchaseLine::query()->count();
        $movementCount = PartInventoryMovement::query()->count();

        $this->actingAs($user)
            ->post(route('app.part-purchases.store'), $this->creditDocument($supplier, $part))
            ->assertSessionHasErrors([
                'credited_purchase_id',
                'lines.0.credited_purchase_line_id',
            ]);

        $this->assertPostingStateUnchanged(
            $part,
            '5.000',
            '12.00',
            $purchaseCount,
            $lineCount,
            $movementCount,
        );

        $invoice = $this->postedPurchase($dealer, $supplier);
        $this->purchaseLine($invoice, $part, '3.000');
        $purchaseCount = PartPurchase::query()->count();
        $lineCount = PartPurchaseLine::query()->count();

        $this->actingAs($user)
            ->post(route('app.part-purchases.store'), $this->creditDocument(
                $supplier,
                $part,
                $invoice->id,
            ))
            ->assertSessionHasErrors('lines.0.credited_purchase_line_id');

        $this->assertPostingStateUnchanged(
            $part,
            '5.000',
            '12.00',
            $purchaseCount,
            $lineCount,
            $movementCount,
        );
    }

    public function test_credit_sources_must_match_the_posted_dealer_invoice_supplier_part_and_line(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'parts advisor');
        $supplier = $this->supplier($dealer);
        $otherSupplier = $this->supplier($dealer, ['name' => 'Other Supplier Ltd']);
        $foreignSupplier = $this->supplier($otherDealer);
        $part = $this->part($dealer, stock: '5.000', cost: '12.00');
        $otherPart = $this->part($dealer, stock: '5.000', cost: '8.00');
        $foreignPart = $this->part($otherDealer, stock: '5.000', cost: '9.00');

        $invoice = $this->postedPurchase($dealer, $supplier);
        $sourceLine = $this->purchaseLine($invoice, $part, '3.000');
        $otherInvoice = $this->postedPurchase($dealer, $supplier, ['supplier_reference' => 'SUP-OTHER']);
        $otherInvoiceLine = $this->purchaseLine($otherInvoice, $part, '3.000');
        $otherSupplierInvoice = $this->postedPurchase($dealer, $otherSupplier);
        $otherSupplierLine = $this->purchaseLine($otherSupplierInvoice, $part, '3.000');
        $foreignInvoice = $this->postedPurchase($otherDealer, $foreignSupplier);
        $foreignLine = $this->purchaseLine($foreignInvoice, $foreignPart, '3.000');
        $nonInvoice = $this->postedPurchase($dealer, $supplier, ['type' => 'credit_note']);
        $nonInvoiceLine = $this->purchaseLine($nonInvoice, $part, '3.000');
        $notPostedInvoice = $this->postedPurchase($dealer, $supplier, [
            'status' => 'cancelled',
            'posted_at' => null,
        ]);
        $notPostedLine = $this->purchaseLine($notPostedInvoice, $part, '3.000');

        $invalidCredits = [
            [
                $this->creditDocument($supplier, $part, $foreignInvoice->id, $foreignLine->id),
                'credited_purchase_id',
            ],
            [
                $this->creditDocument($supplier, $part, $nonInvoice->id, $nonInvoiceLine->id),
                'credited_purchase_id',
            ],
            [
                $this->creditDocument($supplier, $part, $notPostedInvoice->id, $notPostedLine->id),
                'credited_purchase_id',
            ],
            [
                $this->creditDocument($supplier, $part, $otherSupplierInvoice->id, $otherSupplierLine->id),
                'credited_purchase_id',
            ],
            [
                $this->creditDocument($supplier, $part, $invoice->id, $otherInvoiceLine->id),
                'lines.0.credited_purchase_line_id',
            ],
            [
                $this->creditDocument($supplier, $otherPart, $invoice->id, $sourceLine->id),
                'lines.0.credited_purchase_line_id',
            ],
            [
                $this->creditDocument($supplier, $foreignPart, $invoice->id, $sourceLine->id),
                'lines.0.part_id',
            ],
        ];
        $purchaseCount = PartPurchase::query()->count();
        $lineCount = PartPurchaseLine::query()->count();
        $movementCount = PartInventoryMovement::query()->count();

        foreach ($invalidCredits as [$payload, $errorKey]) {
            $this->actingAs($user)
                ->post(route('app.part-purchases.store'), $payload)
                ->assertSessionHasErrors($errorKey);
        }

        $this->assertPostingStateUnchanged(
            $part,
            '5.000',
            '12.00',
            $purchaseCount,
            $lineCount,
            $movementCount,
        );
    }

    public function test_credit_note_cannot_exceed_aggregate_source_quantity_or_available_stock(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'parts advisor');
        $supplier = $this->supplier($dealer);
        $part = $this->part($dealer, stock: '5.000', cost: '12.00');
        $invoice = $this->postedPurchase($dealer, $supplier);
        $sourceLine = $this->purchaseLine($invoice, $part, '3.000');
        $priorCredit = $this->postedPurchase($dealer, $supplier, [
            'type' => 'credit_note',
            'credited_purchase_id' => $invoice->id,
            'supplier_reference' => 'CN-PRIOR',
        ]);
        $this->purchaseLine($priorCredit, $part, '2.000', $sourceLine->id);

        $purchaseCount = PartPurchase::query()->count();
        $lineCount = PartPurchaseLine::query()->count();
        $movementCount = PartInventoryMovement::query()->count();

        $this->actingAs($user)
            ->post(route('app.part-purchases.store'), $this->creditDocument(
                $supplier,
                $part,
                $invoice->id,
                $sourceLine->id,
                '1.001',
            ))
            ->assertSessionHasErrors('lines.0.qty');

        $this->assertPostingStateUnchanged(
            $part,
            '5.000',
            '12.00',
            $purchaseCount,
            $lineCount,
            $movementCount,
        );

        $lowStockPart = $this->part($dealer, stock: '1.000', cost: '7.00');
        $lowStockInvoice = $this->postedPurchase($dealer, $supplier);
        $lowStockSourceLine = $this->purchaseLine($lowStockInvoice, $lowStockPart, '2.000');
        $purchaseCount = PartPurchase::query()->count();
        $lineCount = PartPurchaseLine::query()->count();

        $this->actingAs($user)
            ->post(route('app.part-purchases.store'), $this->creditDocument(
                $supplier,
                $lowStockPart,
                $lowStockInvoice->id,
                $lowStockSourceLine->id,
                '1.500',
            ))
            ->assertSessionHasErrors('lines.0.qty');

        $this->assertPostingStateUnchanged(
            $lowStockPart,
            '1.000',
            '7.00',
            $purchaseCount,
            $lineCount,
            $movementCount,
        );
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
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/PartPurchases/Show')
                ->where(
                    'actions.credit_note_url',
                    route('app.part-purchases.credit-note', $purchase),
                ));

        $this->actingAs($user)
            ->get(route('app.part-purchases.show', $otherPurchase))
            ->assertNotFound();

        $this->actingAs($user)
            ->put("/app/parts/purchases/{$purchase->id}", [])
            ->assertMethodNotAllowed();
    }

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

    private function purchaseLine(
        PartPurchase $purchase,
        Part $part,
        string $quantity,
        ?int $creditedPurchaseLineId = null,
    ): PartPurchaseLine {
        $net = (float) $quantity * 10;
        $vat = $net * 0.23;

        return $purchase->lines()->create([
            'part_id' => $part->id,
            'credited_purchase_line_id' => $creditedPurchaseLineId,
            'part_code_snapshot' => $part->code,
            'description_snapshot' => $part->name,
            'qty' => $quantity,
            'unit_cost_net' => '10.00',
            'vat_rate' => '23.00',
            'net_amount' => number_format($net, 2, '.', ''),
            'vat_amount' => number_format($vat, 2, '.', ''),
            'gross_amount' => number_format($net + $vat, 2, '.', ''),
        ]);
    }

    private function creditDocument(
        Contact $supplier,
        Part $part,
        ?int $creditedPurchaseId = null,
        ?int $creditedPurchaseLineId = null,
        string $quantity = '1.000',
    ): array {
        return [
            ...$this->validDocument($supplier, $part),
            'type' => 'credit_note',
            'supplier_reference' => 'CN-001',
            'credited_purchase_id' => $creditedPurchaseId,
            'lines' => [[
                'part_id' => $part->id,
                'qty' => $quantity,
                'unit_cost_net' => '10.00',
                'vat_rate' => '23.00',
                'additional_description' => '',
                'credited_purchase_line_id' => $creditedPurchaseLineId,
            ]],
        ];
    }

    private function assertPostingStateUnchanged(
        Part $part,
        string $stock,
        string $cost,
        int $purchaseCount,
        int $lineCount,
        int $movementCount,
    ): void {
        $this->assertDatabaseCount('parts_purchases', $purchaseCount);
        $this->assertDatabaseCount('parts_purchases_lines', $lineCount);
        $this->assertDatabaseCount('part_inventory_movements', $movementCount);
        self::assertSame($stock, $part->refresh()->stock);
        self::assertSame($cost, $part->extra->refresh()->cost_price);
    }

    private function dealerUser(Dealer $dealer, string $accessLevel): User
    {
        return User::factory()->forDealer($dealer)->create([
            'permissions' => $accessLevel,
            'type' => $accessLevel,
        ]);
    }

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
