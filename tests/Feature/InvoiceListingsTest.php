<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Dealer;
use App\Models\JobCard;
use App\Models\PartPurchase;
use App\Models\PartSale;
use App\Models\Quote;
use App\Models\Sale;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class InvoiceListingsTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
        Schema::table('job_cards', function (Blueprint $table): void {
            $table->foreignId('financial_document_id')->nullable();
            $table->string('vehicle_make')->nullable();
            $table->string('vehicle_model')->nullable();
            $table->string('vehicle_trim')->nullable();
            $table->string('xero_id')->nullable();
            $table->decimal('closure_gross_total', 14, 2)->nullable();
            $table->boolean('archived')->default(false);
        });
        $this->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
        ]);
    }

    public function test_legacy_invoice_categories_list_sources_only_for_current_dealer(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $accounts = User::factory()->forDealer($dealer)->create([
            'permissions' => 'accounts',
            'type' => 'accounts',
        ]);

        $this->sale($dealer, 'Aoife Customer');
        $this->sale($otherDealer, 'Other Customer');
        $this->sale($dealer, 'Pending Customer')->update(['status' => 'awaiting invoice']);
        $jobCard = $this->jobCard($dealer, 'Brendan Service');
        $otherJobCard = $this->jobCard($otherDealer, 'Other Service');
        $this->jobCard($dealer, 'Archived Service')->update(['archived' => true]);
        $quote = $this->quote($dealer, 'Cara Lead');
        $otherQuote = $this->quote($otherDealer, 'Other Lead');
        $partSale = $this->partSale($dealer, 'Dara Parts Customer');
        $otherPartSale = $this->partSale($otherDealer, 'Other Parts Customer');
        $partPurchase = $this->partPurchase($dealer, 'Emer Supplier');
        $otherPartPurchase = $this->partPurchase($otherDealer, 'Other Supplier');

        $salesManager = User::factory()->forDealer($dealer)->create([
            'permissions' => 'sales manager',
            'type' => 'sales manager',
        ]);
        $this->assertTrue($accounts->can('view', $quote));
        $this->assertFalse($accounts->can('update', $quote));
        $this->assertFalse($accounts->can('view', $otherQuote));
        $this->assertTrue($salesManager->can('view', $jobCard));
        $this->assertFalse($salesManager->can('view', $otherJobCard));
        $this->assertTrue($salesManager->can('view', $partSale));
        $this->assertFalse($salesManager->can('view', $otherPartSale));
        $this->assertFalse($salesManager->can('createCreditNote', $partSale));
        $this->assertTrue($salesManager->can('view', $partPurchase));
        $this->assertFalse($salesManager->can('view', $otherPartPurchase));
        $this->assertFalse($salesManager->can('create', PartPurchase::class));

        foreach ([
            'vehicles' => 'Aoife Customer',
            'services' => 'Brendan Service',
            'part_sales' => 'Dara Parts Customer',
            'part_purchases' => 'Emer Supplier',
            'lead_quotes' => 'Cara Lead',
        ] as $category => $name) {
            $this->actingAs($accounts)
                ->get(route('app.financial-documents.index', ['category' => $category]))
                ->assertOk()
                ->assertJsonPath('component', 'App/FinancialDocuments/Index')
                ->assertJsonPath('props.filters.category', $category)
                ->assertJsonCount(1, 'props.source_rows.data')
                ->assertJsonPath('props.source_rows.data.0.name', $name);
        }
    }

    public function test_source_listings_apply_search_and_date_filters(): void
    {
        $dealer = Dealer::factory()->create();
        $accounts = User::factory()->forDealer($dealer)->create([
            'permissions' => 'accounts',
            'type' => 'accounts',
        ]);
        $this->sale($dealer, 'Aoife Customer', '26-D-1000');
        $this->jobCard($dealer, 'Brendan Service');
        $this->quote($dealer, 'Cara Lead');
        $this->partSale($dealer, 'Dara Parts Customer');
        $this->partPurchase($dealer, 'Emer Supplier');

        $this->actingAs($accounts)
            ->get(route('app.financial-documents.index', [
                'category' => 'vehicles', 'search' => '26-D-1000', 'date_from' => '2026-09-01',
            ]))
            ->assertJsonCount(1, 'props.source_rows.data')
            ->assertJsonPath('props.source_rows.data.0.registration', '26-D-1000');

        $this->actingAs($accounts)
            ->get(route('app.financial-documents.index', [
                'category' => 'services', 'date_to' => '2026-08-31',
            ]))
            ->assertJsonCount(0, 'props.source_rows.data');

        $this->actingAs($accounts)
            ->get(route('app.financial-documents.index', [
                'category' => 'lead_quotes', 'search' => 'QUOTE-0001',
            ]))
            ->assertJsonCount(1, 'props.source_rows.data')
            ->assertJsonPath('props.source_rows.data.0.document', 'QUOTE-0001');

        $this->actingAs($accounts)
            ->get(route('app.financial-documents.index', [
                'category' => 'part_sales', 'search' => 'PS-REF-1',
            ]))
            ->assertJsonCount(1, 'props.source_rows.data')
            ->assertJsonPath('props.source_rows.data.0.reference', 'PS-REF-1');

        $this->actingAs($accounts)
            ->get(route('app.financial-documents.index', [
                'category' => 'part_purchases', 'search' => '€350.00',
            ]))
            ->assertJsonCount(1, 'props.source_rows.data')
            ->assertJsonPath('props.source_rows.data.0.reference', 'SUP-REF-1');

        $this->actingAs($accounts)
            ->get(route('app.financial-documents.index', [
                'category' => 'part_purchases', 'date_to' => '2026-08-31',
            ]))
            ->assertJsonCount(0, 'props.source_rows.data');
    }

    public function test_parts_credit_notes_show_negative_amounts_in_invoice_listings(): void
    {
        $dealer = Dealer::factory()->create();
        $accounts = User::factory()->forDealer($dealer)->create([
            'permissions' => 'accounts',
            'type' => 'accounts',
        ]);
        $this->partSale($dealer, 'Dara Parts Customer')->update([
            'document_type' => 'credit_note', 'gross_total' => '25.00',
        ]);
        $this->partPurchase($dealer, 'Emer Supplier')->update([
            'type' => 'credit_note', 'gross_total' => '35.00',
        ]);

        $this->actingAs($accounts)
            ->get(route('app.financial-documents.index', ['category' => 'part_sales']))
            ->assertJsonPath('props.source_rows.data.0.status', 'credited')
            ->assertJsonPath('props.source_rows.data.0.amount', '-25.00');

        $this->actingAs($accounts)
            ->get(route('app.financial-documents.index', ['category' => 'part_purchases']))
            ->assertJsonPath('props.source_rows.data.0.status', 'credit note')
            ->assertJsonPath('props.source_rows.data.0.amount', '-35.00');
    }

    private function sale(Dealer $dealer, string $customer, string $registration = '26-D-1000'): Sale
    {
        $vehicle = Vehicle::query()->create([
            'dealer_id' => $dealer->id,
            'registration' => $registration,
            'make_name' => 'Ford',
            'model_name' => 'Focus',
        ]);

        return Sale::query()->create([
            'dealer_id' => $dealer->id,
            'vehicle_id' => $vehicle->id,
            'date' => '2026-09-15 10:00:00',
            'status' => 'sold',
            'retail_price' => '12000.00',
            'customer_name' => $customer,
        ]);
    }

    private function jobCard(Dealer $dealer, string $customer): JobCard
    {
        return JobCard::query()->create([
            'dealer_id' => $dealer->id,
            'date' => '2026-09-16 10:00:00',
            'created_by' => 'Service Desk',
            'registration' => '26-D-2000',
            'contact_name' => $customer,
            'vehicle_make' => 'Toyota',
            'vehicle_model' => 'Corolla',
            'status' => 'closed',
            'total' => '250.00',
        ]);
    }

    private function quote(Dealer $dealer, string $lead): Quote
    {
        return Quote::query()->create([
            'dealer_id' => $dealer->id,
            'number' => 1,
            'version' => 1,
            'status' => 'draft',
            'document_date' => '2026-09-17',
            'date' => '2026-09-17 10:00:00',
            'added_by' => 'Sales Desk',
            'lead_id' => 1,
            'lead_name' => $lead,
            'xero_id' => 'QUOTE-0001',
            'gross_total' => '500.00',
        ]);
    }

    private function partSale(Dealer $dealer, string $customer): PartSale
    {
        return PartSale::query()->create([
            'dealer_id' => $dealer->id,
            'document_type' => 'invoice',
            'status' => 'posted',
            'document_date' => '2026-09-18',
            'added_by' => 'Parts Desk',
            'customer_name_snapshot' => $customer,
            'reference' => 'PS-REF-1',
            'gross_total' => '250.00',
        ]);
    }

    private function partPurchase(Dealer $dealer, string $supplier): PartPurchase
    {
        return PartPurchase::query()->create([
            'dealer_id' => $dealer->id,
            'type' => 'invoice',
            'status' => 'posted',
            'document_date' => '2026-09-19',
            'added_by' => 'Parts Desk',
            'supplier_id' => 1,
            'supplier_name_snapshot' => $supplier,
            'supplier_reference' => 'SUP-REF-1',
            'gross_total' => '350.00',
        ]);
    }
}
