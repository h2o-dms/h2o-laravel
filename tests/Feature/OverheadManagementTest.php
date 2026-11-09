<?php

namespace Tests\Feature;

use App\Analytics\DateRange;
use App\Analytics\ProfitLossActivity;
use App\Analytics\ProfitLossStatement;
use App\Documents\InvoiceData;
use App\Models\AppliedCost;
use App\Models\Contact;
use App\Models\Cost;
use App\Models\Dealer;
use App\Models\FinancialDocument;
use App\Models\OverheadTransaction;
use App\Models\Report;
use App\Models\User;
use App\Models\VatType;
use App\Models\Vehicle;
use App\Reports\ReportRunner;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class OverheadManagementTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
    }

    public function test_overheads_are_accounts_only_and_scoped_to_the_dealer(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $accounts = $this->dealerUser($dealer, 'accounts');
        $other = $this->postedOverhead($otherDealer, $this->supplier($otherDealer));

        $this->actingAs($accounts)->get(route('app.overheads.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/Overheads/Index')
                ->has('transactions.data', 0));
        $this->actingAs($accounts)->get(route('app.overheads.show', $other))->assertNotFound();
        $this->actingAs($this->dealerUser($dealer, 'sales manager'))
            ->get(route('app.overheads.index'))->assertForbidden();
    }

    public function test_posting_overhead_invoice_creates_immutable_snapshots_and_financial_register(): void
    {
        $dealer = Dealer::factory()->create(['currency' => 'EUR']);
        $accounts = $this->dealerUser($dealer, 'accounts');
        $supplier = $this->supplier($dealer);
        $cost = $this->cost($dealer);
        $vat = $this->vat($dealer);

        $response = $this->actingAs($accounts)->post(route('app.overheads.store'), [
            ...$this->payload($supplier, $cost, $vat),
            'lines' => [[
                'overhead_id' => $cost->id,
                'description' => 'August office rent',
                'quantity' => '2.000',
                'unit_amount_net' => '100.00',
                'vat_type_id' => $vat->id,
                'credited_transaction_line_id' => null,
            ]],
        ]);

        $response->assertSessionHasNoErrors();
        $transaction = OverheadTransaction::query()->with(['lines', 'financialDocument.lines'])->sole();
        $this->assertSame('200.00', $transaction->net_total);
        $this->assertSame('46.00', $transaction->vat_total);
        $this->assertSame('246.00', $transaction->gross_total);
        $this->assertNotNull($transaction->financial_document_id);
        $this->assertSame('supplier_invoice', $transaction->financialDocument->family->value);
        $this->assertSame('August office rent', $transaction->lines->sole()->description);
        $this->assertSame('246.00', $transaction->financialDocument->gross_total);
        $this->assertSame(1, $transaction->financialDocument->lines->count());
        $this->assertDatabaseCount('document_sequences', 1);
    }

    public function test_transactions_costs_and_vat_rates_can_be_selected_and_posted(): void
    {
        $dealer = Dealer::factory()->create();
        $actor = $this->dealerUser($dealer, 'accounts');
        $cost = $this->cost($dealer);
        $cost->update(['category' => 'Transactions', 'category_key' => 'transactions']);
        $vat = $this->vat($dealer);
        $vat->update(['type' => 'transactions', 'cost_categories' => ['transactions']]);
        $this->actingAs($actor)->get(route('app.overheads.create'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('overhead_options.0.id', $cost->id)->where('vat_rates.0.id', $vat->id));
        $this->post(route('app.overheads.store'), $this->payload($this->supplier($dealer), $cost, $vat))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('overheads_transactions', ['transaction_type' => 'purchase', 'gross_total' => 123]);
        $report = new Report(['dealer_id' => $dealer->id, 'section' => 'tax', 'fields' => ['net_amount', 'vat_amount'], 'rules' => [['title' => 'Department', 'value' => 'transactions']]]);
        $result = app(ReportRunner::class)->run($report, from: '2026-08-01', to: '2026-08-31');
        $this->assertSame(1, $result['rows']->total());
    }

    public function test_sales_transactions_create_receivables_and_reduce_vehicle_costs_without_double_counting(): void
    {
        $dealer = Dealer::factory()->create();
        $actor = $this->dealerUser($dealer, 'accounts');
        $contact = $this->supplier($dealer);
        $contact->update(['type' => 'both']);
        $cost = $this->cost($dealer);
        $vehicleCost = $cost->replicate();
        $vehicleCost->fill(['name' => 'Reconditioning', 'category' => 'Reconditioning', 'category_key' => 'reconditioning'])->save();
        $vat = $this->vat($dealer);
        $vehicle = Vehicle::query()->create(['dealer_id' => $dealer->id, 'registration' => 'SALES', 'make_name' => 'Ford', 'model_name' => 'Focus']);
        $data = [...$this->payload($contact, $cost, $vat), 'transaction_type' => 'sales', 'vehicle_allocations' => [['vehicle_id' => $vehicle->id, 'cost_id' => $vehicleCost->id, 'vat_type_id' => $vat->id, 'net_amount' => '100.00']]];
        $this->actingAs($actor)->post(route('app.overheads.store'), $data)->assertSessionHasNoErrors();
        $transaction = OverheadTransaction::query()->with('financialDocument')->sole();
        self::assertSame('receivable', $transaction->financialDocument->direction->value);
        self::assertSame('invoice', $transaction->financialDocument->family->value);
        $applied = AppliedCost::query()->sole();
        self::assertSame('-100.00', $applied->amount);
        self::assertSame('-23.00', $applied->vat);
        $this->get(route('app.overheads.show', $transaction))->assertOk()->assertInertia(fn (Assert $page) => $page->has('transaction.vehicle_allocations', 1));
        self::assertTrue($actor->can('reverse', $applied));
        $pdfData = app(InvoiceData::class)->data($transaction->financialDocument);
        self::assertCount(1, $pdfData['vehicle_allocations']);
        $this->assertStringContainsString('Vehicle allocations', view('documents.commercial-invoice', ['invoice' => $pdfData])->render());
        $range = DateRange::make('2026-08-01', '2026-08-31');
        $method = new \ReflectionMethod(ProfitLossStatement::class, 'overheads');
        $sales = $method->invoke(app(ProfitLossStatement::class), $dealer->id, $range, 'sales');
        self::assertEquals(100, $sales['categories'][0]['amount']);
        self::assertSame([], $method->invoke(app(ProfitLossStatement::class), $dealer->id, $range)['categories']);
        Schema::table('job_cards_lines', function (Blueprint $table) {
            $table->decimal('net_amount_snapshot', 14, 2)->nullable();
            $table->decimal('total', 14, 2)->nullable();
        });
        Schema::table('job_cards', fn (Blueprint $table) => $table->date('closure_document_date')->nullable());
        $inventory = app(ProfitLossActivity::class)->values($dealer->id, $range);
        self::assertEquals(0, collect($inventory['preparation'])->firstWhere('label', 'Reconditioning (Internal)')['amount']);
        $report = new Report(['dealer_id' => $dealer->id, 'section' => 'tax', 'fields' => ['net_amount', 'vat_amount'], 'rules' => [['title' => 'Department', 'value' => 'transactions']]]);
        $result = app(ReportRunner::class)->run($report, from: '2026-08-01', to: '2026-08-31');
        self::assertSame(1, $result['rows']->total());
        self::assertEquals(100, $result['rows']->items()[0]['net_amount']);
    }

    public function test_supplier_credit_note_copies_original_fiscal_values_and_cannot_overcredit(): void
    {
        $dealer = Dealer::factory()->create();
        $accounts = $this->dealerUser($dealer, 'accounts');
        $supplier = $this->supplier($dealer);
        $cost = $this->cost($dealer);
        $vat = $this->vat($dealer);

        $this->actingAs($accounts)->post(route('app.overheads.store'), $this->payload($supplier, $cost, $vat))
            ->assertSessionHasNoErrors();
        $invoice = OverheadTransaction::query()->with('lines')->sole();
        $sourceLine = $invoice->lines->sole();
        $credit = [
            'type' => 'credit_note',
            'supplier_id' => $supplier->id,
            'reference' => 'CN-RENT-1',
            'document_date' => '2026-08-24',
            'credited_transaction_id' => $invoice->id,
            'lines' => [[
                'overhead_id' => $cost->id,
                'description' => 'Changed input must be ignored',
                'quantity' => '0.500',
                'unit_amount_net' => '1.00',
                'vat_type_id' => null,
                'credited_transaction_line_id' => $sourceLine->id,
            ]],
        ];

        $this->actingAs($accounts)->post(route('app.overheads.store'), $credit)->assertSessionHasNoErrors();
        $creditNote = OverheadTransaction::query()->where('document_type', 'credit_note')->with('lines')->sole();
        $this->assertSame('50.00', $creditNote->net_total);
        $this->assertSame('11.50', $creditNote->vat_total);
        $this->assertSame($sourceLine->description, $creditNote->lines->sole()->description);
        $this->assertSame($invoice->financial_document_id, $creditNote->financialDocument->credited_document_id);

        $this->actingAs($accounts)->post(route('app.overheads.store'), [
            ...$credit,
            'reference' => 'CN-OVER-CREDIT',
            'lines' => [[...$credit['lines'][0], 'quantity' => '0.600']],
        ])->assertSessionHasErrors('lines.0.quantity');
        $this->assertSame(1, OverheadTransaction::query()->where('document_type', 'credit_note')->count());
    }

    public function test_financial_register_lists_overheads_and_existing_part_documents(): void
    {
        $dealer = Dealer::factory()->create();
        $accounts = $this->dealerUser($dealer, 'accounts');
        $supplier = $this->supplier($dealer);
        $cost = $this->cost($dealer);
        $vat = $this->vat($dealer);
        $this->actingAs($accounts)->post(route('app.overheads.store'), $this->payload($supplier, $cost, $vat));

        $this->actingAs($accounts)->get(route('app.financial-documents.index', ['source' => 'overhead']))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/FinancialDocuments/Index')
                ->has('documents.data', 1)
                ->where('documents.data.0.source_type', 'overhead'));

        $document = FinancialDocument::query()->sole();
        $this->actingAs($accounts)->get(route('app.financial-documents.show', $document))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/FinancialDocuments/Show')
                ->where('document.document', 'BILL-000001'));
    }

    public function test_overhead_allocation_splits_net_and_fractional_vat_without_partial_writes(): void
    {
        $dealer = Dealer::factory()->create();
        $actor = $this->dealerUser($dealer, 'accounts');
        $cost = $this->cost($dealer);
        $vehicleCost = $cost->replicate();
        $vehicleCost->fill(['name' => 'Preparation', 'category' => 'Reconditioning', 'category_key' => 'reconditioning', 'vat_rate' => '23.00'])->save();
        $vat = $this->vat($dealer);
        $vat->update(['rate' => '13.50']);
        $vehicles = collect(['ALLOCATION-1', 'ALLOCATION-2'])->map(fn ($reg) => Vehicle::query()->create(['dealer_id' => $dealer->id, 'registration' => $reg, 'make_name' => 'Ford', 'model_name' => 'Focus', 'status' => 'stock', 'archive' => false]));
        $data = [...$this->payload($this->supplier($dealer), $cost, $vat), 'vehicle_allocations' => $vehicles->map(fn ($vehicle) => ['vehicle_id' => $vehicle->id, 'cost_id' => $vehicleCost->id, 'vat_type_id' => $vat->id, 'net_amount' => '50.00'])->all()];
        $this->actingAs($actor)->post(route('app.overheads.store'), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('applied_costs', 2);
        $this->assertDatabaseHas('overheads_transactions', ['net_total' => 100, 'vat_total' => 13.5, 'gross_total' => 113.5]);
        foreach (AppliedCost::all() as $applied) {
            $this->assertSame('6.75', $applied->vat);
            $this->assertSame('13.50', $applied->vat_rate);
            $this->assertSame($vat->id, $applied->vat_type_id);
            $this->assertSame('2026-08-24', $applied->date_applied->setTimezone(config('h2o.display_timezone'))->toDateString());
            $this->assertStringContainsString('Transaction #', $applied->description_line);
            $this->assertSame('transaction', $applied->source_type);
            $this->assertSame(OverheadTransaction::query()->sole()->id, $applied->source_id);
            $this->assertFalse($applied->is_supplier_invoice);
        }
        $bad = $data;
        $bad['vehicle_allocations'][1]['net_amount'] = '49.99';
        $this->post(route('app.overheads.store'), $bad)->assertSessionHasErrors('vehicle_allocations');
        $this->assertDatabaseCount('overheads_transactions', 1);
        $this->assertDatabaseCount('financial_documents', 1);
        $this->assertDatabaseCount('applied_costs', 2);
        $wrongVat = $this->vat($dealer);
        $bad['vehicle_allocations'][1]['net_amount'] = '50.00';
        $bad['vehicle_allocations'][1]['vat_type_id'] = $wrongVat->id;
        $this->post(route('app.overheads.store'), $bad)->assertSessionHasErrors('vehicle_allocations');
        $foreign = $vehicles[0]->replicate();
        $foreign->dealer_id = Dealer::factory()->create()->id;
        $foreign->save();
        $bad['vehicle_allocations'][0]['vehicle_id'] = $foreign->id;
        $this->post(route('app.overheads.store'), $bad)->assertSessionHasErrors('vehicle_allocations.0.vehicle_id');
        $this->assertDatabaseCount('overheads_transactions', 1);
        $this->getJson(route('app.overheads.vehicle-matches', ['search' => 'ALLOCATION']))->assertOk()->assertJsonCount(2, 'vehicles');
    }

    public function test_invoice_without_optional_xero_tracking_posts_two_vehicle_allocations(): void
    {
        $dealer = Dealer::factory()->create(['active_period_start' => '2026-10-01', 'active_period_end' => '2026-10-31']);
        $actor = $this->dealerUser($dealer, 'accounts');
        $supplier = $this->supplier($dealer);
        $supplier->update(['type' => 'both']);
        $overhead = $this->cost($dealer);
        $vehicleCost = $overhead->replicate();
        $vehicleCost->fill(['name' => 'Test Internal', 'category' => 'Administration', 'category_key' => 'administration'])->save();
        $vat = $this->vat($dealer);
        $vehicles = collect(['stock', 'sold'])->map(fn ($status) => Vehicle::query()->create([
            'dealer_id' => $dealer->id, 'registration' => 'OVERHEAD-'.$status,
            'make_name' => 'Peugeot', 'model_name' => '208', 'status' => $status, 'archive' => false,
        ]));

        $this->actingAs($actor)->post(route('app.overheads.store'), [
            'type' => 'invoice', 'supplier_id' => $supplier->id, 'reference' => 'Supplier invoice test overhead',
            'document_date' => '2026-10-22', 'credited_transaction_id' => null,
            'lines' => [[
                'key' => '1', 'overhead_id' => (string) $overhead->id, 'overhead_name' => 'Test',
                'description' => 'Testando', 'quantity' => '1.000', 'unit_amount_net' => '1500',
                'vat_type_id' => (string) $vat->id, 'vat_rate' => '23.00',
            ]],
            'vehicle_allocations' => $vehicles->map(fn ($vehicle) => [
                'vehicle_id' => (string) $vehicle->id, 'cost_id' => (string) $vehicleCost->id,
                'vat_type_id' => (string) $vat->id, 'net_amount' => '750',
            ])->all(),
        ])->assertSessionHasNoErrors();

        $invoice = OverheadTransaction::query()->with('financialDocument')->sole();
        $this->assertSame('1500.00', $invoice->net_total);
        $this->assertSame('345.00', $invoice->vat_total);
        $this->assertSame('1845.00', $invoice->gross_total);
        $this->assertSame([], $invoice->xero_tracking);
        $this->assertSame('1845.00', $invoice->financialDocument->gross_total);
        $this->assertEqualsCanonicalizing($vehicles->pluck('id')->all(), AppliedCost::query()->pluck('vehicle_id')->all());
        foreach (AppliedCost::query()->get() as $allocation) {
            $this->assertSame('750.00', $allocation->amount);
            $this->assertSame('172.50', $allocation->vat);
            $this->assertSame('922.50', $allocation->gross_amount);
        }
    }

    public function test_optional_xero_tracking_still_validates_and_preserves_supplied_categories(): void
    {
        $dealer = Dealer::factory()->create();
        $actor = $this->dealerUser($dealer, 'accounts');
        $data = $this->payload($this->supplier($dealer), $this->cost($dealer), $this->vat($dealer));
        $this->actingAs($actor)->post(route('app.overheads.store'), [...$data, 'xero_tracking' => 'invalid'])
            ->assertSessionHasErrors('xero_tracking');
        $this->assertDatabaseCount('overheads_transactions', 0);
        $this->assertDatabaseCount('financial_documents', 0);

        $tracking = [['tracking_category_id' => 'department', 'tracking_option_id' => 'workshop', 'name' => 'Department', 'option' => 'Workshop']];
        $this->post(route('app.overheads.store'), [...$data, 'xero_tracking' => $tracking])->assertSessionHasNoErrors();
        $this->assertSame($tracking, OverheadTransaction::query()->sole()->xero_tracking);
    }

    private function dealerUser(Dealer $dealer, string $level): User
    {
        return User::factory()->forDealer($dealer)->create(['permissions' => $level, 'type' => $level]);
    }

    private function supplier(Dealer $dealer): Contact
    {
        return Contact::query()->create([
            'dealer_id' => $dealer->id, 'kind' => 'company', 'type' => 'supplier', 'status' => 'active',
            'name' => 'Dublin Property Ltd', 'first_name' => '', 'last_name' => '',
            'email' => 'accounts@property.test', 'phone_number' => '01234567', 'mobile' => '',
            'address' => ['address line 1' => '1 Main Street', 'town' => 'Dublin', 'country' => 'Ireland'],
        ]);
    }

    private function cost(Dealer $dealer): Cost
    {
        return Cost::query()->create([
            'dealer_id' => $dealer->id, 'category' => 'Overheads', 'category_key' => 'overhead',
            'status' => 'active', 'name' => 'Premises rent', 'description' => 'Monthly rent',
            'default_amount' => '100.00', 'vat_rate' => '23.00', 'xero_code' => '410',
        ]);
    }

    private function vat(Dealer $dealer): VatType
    {
        return VatType::query()->create([
            'dealer_id' => $dealer->id, 'name' => 'Standard overhead VAT', 'rate' => '23.00',
            'status' => 'active', 'scheme' => 'qualifying', 'type' => 'overheads', 'parts' => false,
        ]);
    }

    private function payload(Contact $supplier, Cost $cost, VatType $vat): array
    {
        return [
            'type' => 'invoice', 'supplier_id' => $supplier->id, 'reference' => 'RENT-2026-08',
            'document_date' => '2026-08-24', 'credited_transaction_id' => null, 'xero_tracking' => [],
            'lines' => [[
                'overhead_id' => $cost->id, 'description' => 'Office rent', 'quantity' => '1.000',
                'unit_amount_net' => '100.00', 'vat_type_id' => $vat->id,
                'credited_transaction_line_id' => null,
            ]],
        ];
    }

    private function postedOverhead(Dealer $dealer, Contact $supplier): OverheadTransaction
    {
        return OverheadTransaction::query()->create([
            'dealer_id' => $dealer->id, 'document_type' => 'invoice', 'number' => 1,
            'date' => '2026-08-24', 'added_by' => 'Legacy', 'contact_id' => $supplier->id,
            'contact_name' => $supplier->name, 'reference' => 'LEGACY', 'status' => 'posted',
            'net_total' => 0, 'vat_total' => 0, 'gross_total' => 0, 'xero_tracking' => [],
        ]);
    }
}
