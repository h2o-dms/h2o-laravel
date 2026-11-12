<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Dealer;
use App\Models\DocumentSequence;
use App\Models\Part;
use App\Models\PartExtra;
use App\Models\PartSale;
use App\Models\User;
use App\Models\VatType;
use App\Parts\PartMovementType;
use App\Parts\Sales\PartSaleDocumentType;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class PartSaleManagementTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTenantTestSchema();
    }

    public function test_legacy_credit_links_are_imported_only_within_the_same_dealer(): void
    {
        $prepare = require database_path('migrations/2026_08_27_000000_prepare_legacy_part_sale_credit_links.php');
        $prepare->up();

        $dealer = Dealer::factory()->create();
        $customer = Contact::factory()->forDealer($dealer)->create();
        $source = $this->postedSale($dealer, $customer);
        $credit = $this->postedSale($dealer, $customer);

        $otherDealer = Dealer::factory()->create();
        $otherCustomer = Contact::factory()->forDealer($otherDealer)->create();
        $crossDealerCredit = $this->postedSale($otherDealer, $otherCustomer);

        DB::table('parts_sales')->where('id', $credit->id)->update([
            'legacy_document_type' => 'credit',
            'legacy_credited_sale_id' => $source->id,
        ]);
        DB::table('parts_sales')->where('id', $crossDealerCredit->id)->update([
            'legacy_document_type' => 'credit_note',
            'legacy_credited_sale_id' => $source->id,
        ]);

        $import = require database_path('migrations/2026_08_27_001000_import_legacy_part_sale_credit_links.php');
        $import->up();

        $credit->refresh();
        $crossDealerCredit->refresh();

        self::assertSame(PartSaleDocumentType::CreditNote, $credit->document_type);
        self::assertSame($source->id, $credit->credited_sale_id);
        self::assertSame($source->id, $credit->legacy_credited_sale_id);
        self::assertSame(PartSaleDocumentType::CreditNote, $crossDealerCredit->document_type);
        self::assertNull($crossDealerCredit->credited_sale_id);
        self::assertSame($source->id, $crossDealerCredit->legacy_credited_sale_id);
    }

    public function test_parts_sales_access_matches_legacy_operational_roles(): void
    {
        $dealer = Dealer::factory()->create();

        foreach (['accounts', 'parts advisor', 'service advisor', 'service manager', 'administrator', 'super admin'] as $accessLevel) {
            $this->actingAs($this->dealerUser($dealer, $accessLevel))
                ->get(route('app.part-sales.index'))
                ->assertOk();
        }

        foreach (['sales executive', 'sales manager', 'technician'] as $accessLevel) {
            $this->actingAs($this->dealerUser($dealer, $accessLevel))
                ->get(route('app.part-sales.index'))
                ->assertForbidden();
        }
    }

    public function test_invoice_uses_server_calculations_numbering_snapshots_and_inventory_ledger(): void
    {
        $dealer = Dealer::factory()->create(['active_period_start' => '2026-08-21', 'active_period_end' => '2026-08-21']);
        $user = $this->dealerUser($dealer, 'parts advisor');
        $customer = $this->customer($dealer);
        $part = $this->part($dealer, '5.000', '7.25');

        foreach (['2026-08-20', '2026-08-22'] as $outsidePeriod) {
            $this->actingAs($user)->post(route('app.part-sales.store'), [
                ...$this->validInvoice($customer, $part), 'document_date' => $outsidePeriod,
            ])->assertSessionHasErrors('document_date');
        }
        $this->assertDatabaseCount('parts_sales', 0);
        $this->assertDatabaseCount('financial_documents', 0);
        $this->assertDatabaseCount('part_inventory_movements', 0);
        self::assertSame('5.000', $part->refresh()->stock);

        $response = $this->actingAs($user)->post(route('app.part-sales.store'), [
            ...$this->validInvoice($customer, $part),
            'lines' => [[
                'part_id' => $part->id,
                'quantity' => '2.000',
                'unit_price_net' => '20.00',
                'discount_rate' => '10.00',
                'vat_rate' => '23.00',
                'additional_description' => 'Counter order',
                'credited_part_sale_line_id' => null,
            ]],
        ]);

        $sale = PartSale::query()->with('lines')->sole();
        $response->assertRedirect(route('app.part-sales.show', $sale));

        self::assertSame(PartSaleDocumentType::Invoice, $sale->document_type);
        self::assertSame(1, $sale->number);
        self::assertSame('36.00', $sale->net_total);
        self::assertSame('8.28', $sale->vat_total);
        self::assertSame('44.28', $sale->gross_total);
        self::assertSame('7.25', $sale->lines->first()->unit_cost_net_snapshot);
        self::assertSame('Counter order', $sale->lines->first()->additional_description_snapshot);
        self::assertSame('3.000', $part->refresh()->stock);

        $this->assertDatabaseHas('part_inventory_movements', [
            'part_id' => $part->id,
            'movement_type' => PartMovementType::RetailSale->value,
            'quantity' => '-2.000',
            'balance_after' => '3.000',
            'source_type' => 'part_counter_sale',
        ]);
        self::assertSame(2, DocumentSequence::query()
            ->where('dealer_id', $dealer->id)
            ->where('family', 'invoice')
            ->value('next_number'));
    }

    public function test_blank_additional_description_falls_back_to_the_part_description(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'parts advisor');
        $customer = $this->customer($dealer);
        $part = $this->part($dealer, '5.000', '7.25');

        $this->actingAs($user)
            ->post(route('app.part-sales.store'), $this->validInvoice($customer, $part))
            ->assertSessionHasNoErrors();

        self::assertSame($part->name, PartSale::query()->sole()->lines()->sole()->additional_description_snapshot);
    }

    public function test_customer_credit_note_copies_original_fiscal_values_restores_stock_and_prevents_overcredit(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'parts advisor');
        $customer = $this->customer($dealer);
        $part = $this->part($dealer, '5.000', '7.25');

        $this->actingAs($user)->post(route('app.part-sales.store'), $this->validInvoice($customer, $part));
        $invoice = PartSale::query()->with('lines')->sole();
        $sourceLine = $invoice->lines->sole();

        $creditPayload = [
            'type' => 'credit_note',
            'customer_id' => $customer->id,
            'document_date' => '2026-08-21',
            'reference' => '',
            'credited_sale_id' => $invoice->id,
            'lines' => [[
                'part_id' => $part->id,
                'quantity' => '1.000',
                'unit_price_net' => '999.00',
                'discount_rate' => '99.00',
                'vat_rate' => '0.00',
                'additional_description' => '',
                'credited_part_sale_line_id' => $sourceLine->id,
            ]],
        ];

        $dealer->update(['active_period_start' => '2026-08-22', 'active_period_end' => '2026-08-31']);
        $this->actingAs($user)->post(route('app.part-sales.store'), $creditPayload)->assertSessionHasErrors('document_date');
        $dealer->update(['active_period_start' => null, 'active_period_end' => null]);
        $this->actingAs($user)->post(route('app.part-sales.store'), $creditPayload)->assertSessionHasErrors('lines.0.unit_price_net');
        $creditPayload['lines'][0]['unit_price_net'] = '20.00';
        $this->actingAs($user)->post(route('app.part-sales.store'), $creditPayload)->assertSessionHasNoErrors()->assertRedirect();
        $credit = PartSale::query()->where('document_type', 'credit_note')->with('lines')->sole();

        self::assertSame(1, $credit->number);
        self::assertSame($invoice->id, $credit->credited_sale_id);
        self::assertSame('20.00', $credit->lines->first()->unit_price_net);
        self::assertSame('23.00', $credit->lines->first()->vat_rate);
        self::assertSame('24.60', $credit->gross_total);
        $this->get(route('app.part-sales.show', $invoice))->assertOk()->assertInertia(fn (Assert $page) => $page->where('sale.credit_notes.0.id', $credit->id)->where('sale.credit_notes.0.url', route('app.part-sales.show', $credit)));
        $this->get(route('app.part-sales.show', $credit))->assertOk()->assertInertia(fn (Assert $page) => $page->where('sale.credited_sale.id', $invoice->id));
        self::assertSame('5.000', $part->refresh()->stock);
        $this->assertDatabaseHas('part_inventory_movements', [
            'part_id' => $part->id,
            'movement_type' => PartMovementType::CustomerReturn->value,
            'quantity' => '1.000',
            'source_type' => 'part_customer_credit_note',
        ]);

        $this->actingAs($user)->post(route('app.part-sales.store'), [
            ...$creditPayload,
            'lines' => [[
                ...$creditPayload['lines'][0],
                'quantity' => '1.001',
            ]],
        ])->assertSessionHasErrors('lines.0.quantity');

        self::assertSame('5.000', $part->refresh()->stock);
        self::assertSame(1, PartSale::query()->where('document_type', 'credit_note')->count());
    }

    public function test_credit_note_supports_reduced_prices_but_rejects_duplicates_and_overcredit(): void
    {
        $dealer = Dealer::factory()->create();
        $actor = $this->dealerUser($dealer, 'parts advisor');
        $customer = $this->customer($dealer);
        $part = $this->part($dealer, '5.000');
        $payload = $this->validInvoice($customer, $part);
        $payload['lines'][0]['quantity'] = '2.000';
        $payload['lines'][0]['discount_rate'] = '10.00';
        $this->actingAs($actor)->post(route('app.part-sales.store'), $payload)->assertSessionHasNoErrors();
        $invoice = PartSale::query()->with('lines')->sole();
        $credit = ['type' => 'credit_note', 'customer_id' => $customer->id, 'document_date' => '2026-10-05',
            'credited_sale_id' => $invoice->id, 'lines' => [['part_id' => $part->id, 'quantity' => '1.000',
                'unit_price_net' => '15.00', 'credited_part_sale_line_id' => $invoice->lines->sole()->id]]];
        $this->post(route('app.part-sales.store'), [...$credit, 'lines' => [$credit['lines'][0], $credit['lines'][0]]])->assertSessionHasErrors('lines');
        $this->post(route('app.part-sales.store'), $credit)->assertSessionHasNoErrors();
        $note = PartSale::query()->where('document_type', 'credit_note')->sole();
        self::assertSame('13.50', $note->net_total);
        self::assertSame('3.11', $note->vat_total);
        self::assertSame('4.000', $part->refresh()->stock);
        $credit['lines'][0]['unit_price_net'] = '20.00';
        $this->post(route('app.part-sales.store'), $credit)->assertSessionHasNoErrors();
        self::assertSame('5.000', $part->refresh()->stock);
        $this->post(route('app.part-sales.store'), $credit)->assertSessionHasErrors('lines.0.quantity');
        self::assertDatabaseCount('parts_sales', 3);
    }

    public function test_partial_credits_preserve_original_rounding_when_all_items_are_returned(): void
    {
        $dealer = Dealer::factory()->create();
        $actor = $this->dealerUser($dealer, 'parts advisor');
        $customer = $this->customer($dealer);
        $part = $this->part($dealer, '5.000');
        $payload = $this->validInvoice($customer, $part);
        $payload['lines'][0]['quantity'] = '3.000';
        $payload['lines'][0]['unit_price_net'] = '0.01';
        $this->actingAs($actor)->post(route('app.part-sales.store'), $payload)->assertSessionHasNoErrors();
        $invoice = PartSale::query()->with('lines')->sole();
        foreach (range(1, 3) as $return) {
            $this->post(route('app.part-sales.store'), ['type' => 'credit_note', 'customer_id' => $customer->id,
                'document_date' => '2026-10-05', 'credited_sale_id' => $invoice->id,
                'lines' => [['part_id' => $part->id, 'quantity' => '1.000', 'unit_price_net' => '0.01',
                    'credited_part_sale_line_id' => $invoice->lines->sole()->id]]])->assertSessionHasNoErrors();
        }
        self::assertSame($invoice->net_total, number_format((float) PartSale::query()->where('document_type', 'credit_note')->sum('net_total'), 2, '.', ''));
        self::assertSame($invoice->vat_total, number_format((float) PartSale::query()->where('document_type', 'credit_note')->sum('vat_total'), 2, '.', ''));
        self::assertSame('5.000', $part->refresh()->stock);
    }

    public function test_invoice_respects_dealer_negative_stock_tolerance(): void
    {
        $dealer = Dealer::factory()->create(['part_sale_tolerance' => 1]);
        $user = $this->dealerUser($dealer, 'parts advisor');
        $customer = $this->customer($dealer);
        $part = $this->part($dealer, '0.000');

        $this->actingAs($user)->post(route('app.part-sales.store'), $this->validInvoice($customer, $part))
            ->assertRedirect();
        self::assertSame('-1.000', $part->refresh()->stock);

        $this->actingAs($user)->post(route('app.part-sales.store'), $this->validInvoice($customer, $part))
            ->assertSessionHasErrors('lines.0.quantity');
        self::assertSame('-1.000', $part->refresh()->stock);
    }

    public function test_index_is_dealer_scoped_supports_views_and_documents_are_read_only(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'parts advisor');
        $sale = $this->postedSale($dealer, $this->customer($dealer));
        $otherSale = $this->postedSale($otherDealer, $this->customer($otherDealer));

        $this->actingAs($user)
            ->get(route('app.part-sales.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('App/PartSales/Index')
                ->has('sales.data', 1)
                ->where('sales.data.0.id', $sale->id)
                ->where('list_view.listing_key', 'part_sales'));

        $this->actingAs($user)->get(route('app.part-sales.show', $otherSale))->assertNotFound();
        $this->actingAs($user)->put("/app/parts/sales/{$sale->id}", [])->assertMethodNotAllowed();
    }

    private function customer(Dealer $dealer, array $attributes = []): Contact
    {
        return Contact::query()->create([
            'dealer_id' => $dealer->id,
            'kind' => 'person',
            'type' => 'customer',
            'status' => 'contact',
            'name' => null,
            'first_name' => 'Aoife',
            'last_name' => 'Murphy',
            'email' => 'customer'.$dealer->id.'@example.test',
            'phone_number' => '0123456789',
            'mobile' => '0871234567',
            'address' => ['town' => 'Dublin', 'country' => 'Ireland'],
            ...$attributes,
        ]);
    }

    private function part(Dealer $dealer, string $stock = '2.000', string $cost = '5.00'): Part
    {
        VatType::query()->firstOrCreate(
            ['dealer_id' => $dealer->id, 'name' => 'VAT Rate Parts - Retail 23%'],
            ['rate' => '23.00', 'status' => 'active', 'scheme' => 'qualifying', 'type' => 'sales', 'parts' => true],
        );

        $part = Part::query()->create([
            'dealer_id' => $dealer->id,
            'status' => 'active',
            'code' => 'SALE-'.$dealer->id,
            'name' => 'Counter sale part',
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

    private function dealerUser(Dealer $dealer, string $accessLevel): User
    {
        return User::factory()->forDealer($dealer)->create([
            'permissions' => $accessLevel,
            'type' => $accessLevel,
        ]);
    }

    private function validInvoice(Contact $customer, Part $part): array
    {
        return [
            'type' => 'invoice',
            'customer_id' => $customer->id,
            'document_date' => '2026-08-21',
            'reference' => 'COUNTER-001',
            'credited_sale_id' => null,
            'lines' => [[
                'part_id' => $part->id,
                'quantity' => '1.000',
                'unit_price_net' => '20.00',
                'discount_rate' => '0.00',
                'vat_rate' => '23.00',
                'additional_description' => '',
                'credited_part_sale_line_id' => null,
            ]],
        ];
    }

    private function postedSale(Dealer $dealer, Contact $customer): PartSale
    {
        return PartSale::query()->create([
            'dealer_id' => $dealer->id,
            'document_type' => 'invoice',
            'status' => 'posted',
            'number' => 100 + $dealer->id,
            'document_date' => '2026-08-20',
            'legacy_header_total' => '20.00',
            'legacy_header_vat' => '4.60',
            'added_by' => 'Legacy user',
            'customer_id' => $customer->id,
            'customer_name_snapshot' => $customer->first_name.' '.$customer->last_name,
            'customer_address_snapshot' => $customer->address,
            'xero_tracking' => [],
            'net_total' => '20.00',
            'vat_total' => '4.60',
            'gross_total' => '24.60',
            'posted_at' => now(),
        ]);
    }
}
