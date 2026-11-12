<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Dealer;
use App\Models\FinancialDocument;
use App\Models\JobCard;
use App\Models\JobCardWorkCategory;
use App\Models\Part;
use App\Models\PartExtra;
use App\Models\Sale;
use App\Models\SaleExtra;
use App\Models\User;
use App\Models\VatType;
use App\Models\Vehicle;
use App\Parts\PartMovementType;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class JobCardClosureTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTenantTestSchema();
        $this->createClosureSchema();
    }

    public function test_advisor_submits_manager_returns_and_only_manager_can_close(): void
    {
        $dealer = Dealer::factory()->create();
        $advisor = $this->user($dealer, 'service advisor');
        $manager = $this->user($dealer, 'service manager');
        $jobCard = $this->jobCard($dealer, 'Retail Work');

        $this->actingAs($advisor)
            ->patch(route('app.job-cards.submit-for-approval', $jobCard))
            ->assertRedirect(route('app.job-cards.show', $jobCard));

        self::assertSame('awaiting approval', $jobCard->refresh()->status);
        $this->assertDatabaseHas('job_cards_extras', [
            'id' => $jobCard->id,
            'send_to_approval_by_id' => $advisor->id,
        ]);

        $this->actingAs($advisor)
            ->post(route('app.job-cards.close', $jobCard), ['document_date' => '2026-08-25'])
            ->assertForbidden();

        $this->actingAs($manager)
            ->patch(route('app.job-cards.return-to-active', $jobCard))
            ->assertRedirect(route('app.job-cards.show', $jobCard));

        self::assertSame('active', $jobCard->refresh()->status);
    }

    public function test_closed_pipeline_is_optional_for_approval_and_required_and_selected_when_closing(): void
    {
        $dealer = Dealer::factory()->create(['closed_pipeline_enabled' => true]);
        $advisor = $this->user($dealer, 'service advisor');
        $manager = $this->user($dealer, 'service manager');
        $jobCard = $this->jobCard($dealer, 'Internal Work');
        $categoryId = $jobCard->job_card_work_category_id;
        $jobCard->update(['job_card_work_category_id' => null]);
        $foreign = JobCardWorkCategory::query()->create(['dealer_id' => Dealer::factory()->create()->id, 'name' => 'Internal Work', 'status' => 'active']);
        $inactive = JobCardWorkCategory::query()->create(['dealer_id' => 0, 'name' => 'Retail Work', 'status' => 'inactive']);
        $this->actingAs($advisor)->patch(route('app.job-cards.submit-for-approval', $jobCard))->assertSessionHasNoErrors();
        $this->assertSame('awaiting approval', $jobCard->refresh()->status);
        $this->assertNull($jobCard->job_card_work_category_id);

        foreach ([null, $foreign->id, $inactive->id] as $invalidId) {
            $this->actingAs($manager)->post(route('app.job-cards.close', $jobCard), [
                'document_date' => '2026-08-25', 'job_card_work_category_id' => $invalidId,
            ])->assertSessionHasErrors('job_card_work_category_id');
            $this->assertSame('awaiting approval', $jobCard->refresh()->status);
            $this->assertNull($jobCard->job_card_work_category_id);
        }
        $this->assertDatabaseCount('financial_documents', 0);
        $this->assertDatabaseCount('part_inventory_movements', 0);
        $this->post(route('app.job-cards.close', $jobCard), [
            'document_date' => '2026-08-25', 'job_card_work_category_id' => $categoryId,
        ])->assertSessionHasNoErrors();
        $this->assertSame('closed', $jobCard->refresh()->status);
        $this->assertSame((int) $categoryId, (int) $jobCard->job_card_work_category_id);
    }

    public function test_retail_closure_consumes_parts_once_and_creates_an_immutable_invoice(): void
    {
        $dealer = Dealer::factory()->create(['currency' => 'EUR', 'active_period_start' => '2026-08-26', 'active_period_end' => '2026-08-31']);
        $manager = $this->user($dealer, 'service manager');
        $contact = $this->contact($dealer);
        $part = $this->part($dealer, '5.000', '7.25');
        $jobCard = $this->jobCard($dealer, 'Retail Work', $contact);
        $line = $jobCard->jobCardLines()->create([
            'item_type' => 'part',
            'item_id' => $part->id,
            'description' => $part->name,
            'additional_description' => 'Oil filter replacement',
            'qty' => '2.000',
            'price' => '20.00',
            'discount' => '10.00',
            'vat' => '23.00',
            'total' => '36.00',
            'code' => $part->code,
            'processed' => false,
            'order' => 0,
        ]);
        $jobCard->update(['status' => 'awaiting approval', 'total' => '36.00']);

        $this->actingAs($manager);
        foreach (['2026-08-25', '2026-09-01'] as $outsidePeriod) {
            $this->post(route('app.job-cards.close', $jobCard), ['document_date' => $outsidePeriod])
                ->assertSessionHasErrors('document_date');
        }
        self::assertSame('awaiting approval', $jobCard->refresh()->status);
        self::assertSame('5.000', $part->refresh()->stock);
        $this->assertDatabaseCount('financial_documents', 0);
        $this->assertDatabaseCount('part_inventory_movements', 0);

        $this->actingAs($manager)
            ->post(route('app.job-cards.close', $jobCard), ['document_date' => '2026-08-26'])
            ->assertSessionHasNoErrors()->assertRedirect(route('app.job-cards.show', $jobCard));

        $jobCard->refresh();
        self::assertSame('closed', $jobCard->status);
        self::assertSame('3.000', $part->refresh()->stock);
        self::assertSame('36.00', $jobCard->closure_net_total);
        self::assertSame('8.28', $jobCard->closure_vat_total);
        self::assertSame('44.28', $jobCard->closure_gross_total);
        self::assertNotNull($jobCard->financial_document_id);

        $this->assertDatabaseHas('job_cards_lines', [
            'id' => $line->id,
            'processed' => 1,
            'unit_cost_net_snapshot' => '7.25',
            'net_amount_snapshot' => '36.00',
            'vat_amount_snapshot' => '8.28',
            'gross_amount_snapshot' => '44.28',
        ]);
        $this->assertDatabaseHas('part_inventory_movements', [
            'part_id' => $part->id,
            'movement_type' => PartMovementType::JobCardConsumption->value,
            'quantity' => '-2.000',
            'source_type' => 'job_card',
            'source_id' => $jobCard->id,
            'source_line_id' => $line->id,
        ]);

        $document = FinancialDocument::query()->with('lines')->findOrFail($jobCard->financial_document_id);
        self::assertSame('invoice', $document->family->value);
        self::assertSame('44.28', $document->gross_total);
        self::assertSame('Oil filter replacement', $document->lines->sole()->description_snapshot);

        $this->actingAs($manager)
            ->post(route('app.job-cards.close', $jobCard), ['document_date' => '2026-08-25'])
            ->assertForbidden();

        self::assertSame('3.000', $part->refresh()->stock);
        self::assertDatabaseCount('part_inventory_movements', 1);
        self::assertDatabaseCount('financial_documents', 1);
    }

    public function test_stock_failure_rolls_back_the_entire_closure(): void
    {
        $dealer = Dealer::factory()->create(['part_sale_tolerance' => 0]);
        $manager = $this->user($dealer, 'service manager');
        $part = $this->part($dealer, '1.000');
        $jobCard = $this->jobCard($dealer, 'Internal Work');
        $line = $jobCard->jobCardLines()->create([
            'item_type' => 'part', 'item_id' => $part->id, 'description' => $part->name,
            'additional_description' => $part->name, 'qty' => '2.000', 'price' => '10.00',
            'discount' => '0.00', 'vat' => '23.00', 'total' => '20.00',
            'code' => $part->code, 'processed' => false, 'order' => 0,
        ]);
        $jobCard->update(['status' => 'awaiting approval', 'total' => '20.00']);

        $this->actingAs($manager)
            ->post(route('app.job-cards.close', $jobCard), ['document_date' => '2026-08-25'])
            ->assertSessionHasErrors("lines.{$line->id}.quantity");

        self::assertSame('awaiting approval', $jobCard->refresh()->status);
        self::assertSame('1.000', $part->refresh()->stock);
        $this->assertDatabaseCount('part_inventory_movements', 0);
        $this->assertDatabaseCount('financial_documents', 0);
    }

    public function test_internal_work_closes_and_snapshots_cost_without_creating_revenue(): void
    {
        $dealer = Dealer::factory()->create();
        $manager = $this->user($dealer, 'service manager');
        $part = $this->part($dealer, '3.000', '12.50');
        $jobCard = $this->jobCard($dealer, 'Internal Work');
        $jobCard->jobCardLines()->create([
            'item_type' => 'part', 'item_id' => $part->id, 'description' => $part->name,
            'additional_description' => $part->name, 'qty' => '1.000', 'price' => '30.00',
            'discount' => '0.00', 'vat' => '23.00', 'total' => '30.00',
            'code' => $part->code, 'processed' => false, 'order' => 0,
        ]);
        $jobCard->update(['status' => 'awaiting approval', 'total' => '30.00']);

        $this->actingAs($manager)
            ->post(route('app.job-cards.close', $jobCard), ['document_date' => '2026-08-25'])
            ->assertSessionHasNoErrors();

        $jobCard->refresh();
        self::assertSame('closed', $jobCard->status);
        self::assertNull($jobCard->financial_document_id);
        self::assertSame('2.000', $part->refresh()->stock);
        self::assertSame('12.50', $jobCard->closure_parts_cost_net);
        $this->assertDatabaseCount('financial_documents', 0);
    }

    public function test_internal_work_parts_update_vehicle_sale_profit_at_acquisition_cost(): void
    {
        $dealer = Dealer::factory()->create();
        $manager = $this->user($dealer, 'service manager');
        $vehicle = Vehicle::query()->create([
            'dealer_id' => $dealer->id,
            'registration' => '261-D-9000',
            'make_name' => 'Ford',
            'model_name' => 'Focus',
            'purchase_price' => '12000.00',
            'vat' => '0.00',
        ]);
        $vatType = VatType::query()->create([
            'dealer_id' => $dealer->id,
            'name' => 'Margin',
            'rate' => '0.00',
            'scheme' => 'margin',
            'type' => 'sales',
            'status' => 'active',
        ]);
        $sale = Sale::query()->create([
            'dealer_id' => $dealer->id,
            'vehicle_id' => $vehicle->id,
            'date' => '2026-08-25 00:00:00',
            'status' => 'sold',
            'retail_price' => '15000.00',
            'discount' => '0.00',
            'customer_name' => 'Customer',
        ]);
        SaleExtra::query()->create([
            'id' => $sale->id,
            'vat_type_id' => $vatType->id,
            'vat_scheme' => 'margin',
        ]);
        $part = $this->part($dealer, '5.000', '12.50');
        $jobCard = $this->jobCard($dealer, 'Internal Work');
        $jobCard->update(['vehicle_id' => $vehicle->id]);
        $jobCard->jobCardLines()->create([
            'item_type' => 'part', 'item_id' => $part->id, 'description' => $part->name,
            'additional_description' => $part->name, 'qty' => '2.000', 'price' => '30.00',
            'discount' => '0.00', 'vat' => '23.00', 'total' => '60.00',
            'code' => $part->code, 'processed' => false, 'order' => 0,
        ]);
        $jobCard->update(['status' => 'awaiting approval', 'total' => '60.00']);

        $this->actingAs($manager)
            ->post(route('app.job-cards.close', $jobCard), ['document_date' => '2026-08-25'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('sale_financials', [
            'sale_id' => $sale->id,
            'parts_cost_net' => '25.00',
            'parts_cost_vat' => '0.00',
            'actual_net_profit' => '2414.02',
        ]);
        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'parts' => '25.00',
            'net_profit' => '2414.02',
        ]);
    }

    public function test_credit_note_preserves_invoice_values_and_returns_stock_only_when_requested(): void
    {
        $dealer = Dealer::factory()->create(['currency' => 'EUR']);
        $manager = $this->user($dealer, 'service manager');
        $contact = $this->contact($dealer);
        $part = $this->part($dealer, '4.000', '7.25');
        $jobCard = $this->jobCard($dealer, 'Retail Work', $contact);
        $line = $jobCard->jobCardLines()->create([
            'item_type' => 'part', 'item_id' => $part->id, 'description' => $part->name,
            'additional_description' => 'Invoice description', 'qty' => '1.000', 'price' => '20.00',
            'discount' => '10.00', 'vat' => '23.00', 'total' => '18.00',
            'code' => $part->code, 'processed' => false, 'order' => 0,
        ]);
        $jobCard->update(['status' => 'awaiting approval', 'total' => '18.00']);
        $this->actingAs($manager)->post(route('app.job-cards.close', $jobCard), [
            'document_date' => '2026-08-25',
        ])->assertSessionHasNoErrors();
        self::assertSame('3.000', $part->refresh()->stock);

        $payload = [
            'document_date' => '2026-08-25',
            'reason' => 'Customer goodwill',
            'lines' => [[
                'job_card_line_id' => $line->id,
                'quantity' => '0.500',
                'return_to_stock' => false,
            ]],
        ];
        $this->actingAs($manager)
            ->post(route('app.job-cards.credit-notes.store', $jobCard), $payload)
            ->assertRedirect();

        self::assertSame('3.000', $part->refresh()->stock);
        $this->assertDatabaseHas('job_card_credit_note_lines', [
            'job_card_line_id' => $line->id,
            'quantity' => '0.500',
            'net_amount' => '9.00',
            'vat_amount' => '2.07',
            'return_to_stock' => 0,
        ]);

        $payload['reason'] = 'Physical return';
        $payload['lines'][0]['return_to_stock'] = true;
        $this->actingAs($manager)
            ->post(route('app.job-cards.credit-notes.store', $jobCard), $payload)
            ->assertRedirect();

        self::assertSame('3.500', $part->refresh()->stock);
        $this->assertDatabaseHas('part_inventory_movements', [
            'part_id' => $part->id,
            'movement_type' => PartMovementType::CustomerReturn->value,
            'quantity' => '0.500',
            'source_type' => 'job_card_credit_note',
        ]);

        $this->actingAs($manager)
            ->post(route('app.job-cards.credit-notes.store', $jobCard), $payload)
            ->assertSessionHasErrors('lines.0.quantity');
        self::assertSame('3.500', $part->refresh()->stock);
        $this->assertDatabaseCount('job_card_credit_notes', 2);
        $this->assertDatabaseCount('financial_documents', 3);
    }

    private function createClosureSchema(): void
    {
        Schema::create('job_card_work_categories', function (Blueprint $table): void {
            $table->unsignedBigInteger('dealer_id')->nullable();
            $table->string('billing_category', 50)->nullable();
            $table->id();
            $table->string('name');
            $table->string('status')->default('active');
            $table->string('job_status')->default('active');
            $table->boolean('mandatory')->default(false);
            $table->foreignId('legacy_dealer_id')->nullable();
        });
        Schema::table('job_cards', function (Blueprint $table): void {
            $table->foreignId('job_card_work_category_id')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('contact_phone')->nullable();
            $table->string('vehicle_make')->default('');
            $table->string('vehicle_model')->nullable();
            $table->string('vehicle_trim')->default('');
            $table->string('vehicle_vin')->nullable();
            $table->foreignId('financial_document_id')->nullable();
            $table->timestamp('submitted_for_approval_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by_user_id')->nullable();
            $table->date('closure_document_date')->nullable();
            $table->decimal('closure_net_total', 14, 2)->nullable();
            $table->decimal('closure_vat_total', 14, 2)->nullable();
            $table->decimal('closure_gross_total', 14, 2)->nullable();
            $table->decimal('closure_parts_cost_net', 14, 2)->nullable();
        });
        Schema::table('job_cards_lines', function (Blueprint $table): void {
            $table->string('description')->default('');
            $table->text('additional_description')->nullable();
            $table->decimal('price', 14, 2)->default(0);
            $table->decimal('vat', 5, 2)->default(0);
            $table->decimal('discount', 5, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->string('code')->default('');
            $table->boolean('processed')->default(false);
            $table->integer('order')->default(0);
            $table->decimal('unit_cost_net_snapshot', 14, 2)->nullable();
            $table->decimal('net_amount_snapshot', 14, 2)->nullable();
            $table->decimal('vat_amount_snapshot', 14, 2)->nullable();
            $table->decimal('gross_amount_snapshot', 14, 2)->nullable();
            $table->foreignId('inventory_movement_id')->nullable();
            $table->foreignId('applied_cost_id')->nullable();
        });
        Schema::create('job_cards_extras', function (Blueprint $table): void {
            $table->foreignId('id')->primary();
            $table->foreignId('technician_id')->default(0);
            $table->string('technician_name')->nullable();
            $table->text('files')->default('[]');
            $table->foreignId('approved_by_id')->nullable();
            $table->foreignId('send_to_approval_by_id')->nullable();
        });
        Schema::create('job_cards_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_card_id');
            $table->foreignId('dealer_id');
            $table->string('user')->nullable();
            $table->string('event');
            $table->timestamp('date');
            $table->text('new_data')->nullable();
            $table->text('updated_data')->nullable();
        });
    }

    private function user(Dealer $dealer, string $role): User
    {
        return User::factory()->forDealer($dealer)->create([
            'permissions' => $role,
            'type' => $role,
            'status' => 'active',
        ]);
    }

    private function contact(Dealer $dealer): Contact
    {
        return Contact::query()->create([
            'dealer_id' => $dealer->id, 'kind' => 'person', 'first_name' => 'Alex',
            'last_name' => 'Murphy', 'name' => 'Alex Murphy', 'email' => 'alex@example.test',
            'phone_number' => '0100000000', 'mobile' => '0870000000', 'status' => 'active',
            'address' => ['town' => 'Dublin', 'country' => 'Ireland'],
        ]);
    }

    private function part(Dealer $dealer, string $stock, string $cost = '5.00'): Part
    {
        $part = Part::query()->create([
            'dealer_id' => $dealer->id, 'status' => 'active', 'code' => 'PART-'.$dealer->id,
            'name' => 'Oil filter', 'stock' => $stock,
        ]);
        PartExtra::query()->create([
            'id' => $part->id, 'stock' => 0, 'cost_price' => $cost, 'price' => '20.00',
            'retail_vat' => '23.00', 'service_vat' => '23.00', 'retail_price' => '20.00',
        ]);

        return $part;
    }

    private function jobCard(Dealer $dealer, string $categoryName, ?Contact $contact = null): JobCard
    {
        $category = JobCardWorkCategory::query()->create([
            'name' => $categoryName, 'status' => 'active', 'job_status' => 'active',
        ]);

        $jobCard = JobCard::query()->create([
            'dealer_id' => $dealer->id, 'contact_id' => $contact?->id,
            'contact_name' => $contact?->name, 'contact_email' => $contact?->email,
            'contact_phone' => $contact?->mobile, 'job_card_work_category_id' => $category->id,
            'number' => 1001, 'status' => 'active', 'date' => '2026-08-25 09:00:00',
            'created_date' => '2026-08-25 08:00:00', 'created_by' => 'Test',
            'registration' => '26-D-1001', 'total' => '0.00', 'priority' => 0,
            'vehicle_make' => 'Ford', 'vehicle_model' => 'Focus', 'vehicle_trim' => '',
        ]);
        $jobCard->extra()->create(['id' => $jobCard->id, 'files' => '[]']);

        return $jobCard;
    }
}
