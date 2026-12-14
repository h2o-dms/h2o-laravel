<?php

namespace Tests\Feature;

use App\Integrations\DealerIntegrationSettings;
use App\Integrations\MotorcheckVehicleLookup;
use App\Models\Contact;
use App\Models\Dealer;
use App\Models\JobCard;
use App\Models\Lead;
use App\Models\Part;
use App\Models\PartSale;
use App\Models\Quote;
use App\Models\Sale;
use App\Models\User;
use App\Models\VatType;
use App\Models\Vehicle;
use App\Models\VehicleType;
use App\Quotes\SaveQuote;
use App\Sales\CancelVehicleSale;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesJobCardWorkflowSchema;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class QuoteConversionTest extends TestCase
{
    use CreatesJobCardWorkflowSchema;
    use CreatesTenantTestSchema;

    private Dealer $dealer;

    private User $actor;

    private Lead $lead;

    private Contact $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
        $this->createWorkflowSchema();
        $this->dealer = Dealer::factory()->create();
        $this->actor = User::factory()->create(['dealer_id' => $this->dealer->id, 'type' => 'sales manager', 'permissions' => 'administrator']);
        $this->customer = Contact::query()->create(['dealer_id' => $this->dealer->id, 'kind' => 'person', 'type' => 'customer',
            'first_name' => 'Jane', 'last_name' => 'Buyer', 'email' => 'buyer@example.test', 'phone_number' => '1', 'status' => 'active']);
        $this->lead = Lead::query()->create(['dealer_id' => $this->dealer->id, 'customer_id' => $this->customer->id,
            'first_name' => 'Jane', 'last_name' => 'Buyer', 'email' => 'buyer@example.test', 'status' => 'active',
            'salesperson_id' => $this->actor->id, 'created_date' => now('UTC')]);
        $this->actingAs($this->actor);
    }

    public function test_sales_quote_transfers_vehicle_charges_requested_deposit_and_trade_in_atomically(): void
    {
        $purchaseVat = $this->vat(['type' => 'purchases', 'scheme' => 'margin', 'rate' => '0.00']);
        $salesVat = $this->vat(['type' => 'sales', 'scheme' => 'margin', 'rate' => '0.00', 'applies_to_vehicles' => true]);
        $vehicleType = VehicleType::query()->create(['dealer_id' => $this->dealer->id, 'type' => 'used vehicle', 'name' => 'Used vehicle', 'status' => 'active']);
        $vehicle = Vehicle::query()->create(['dealer_id' => $this->dealer->id, 'registration' => '251D100', 'make_name' => 'Toyota',
            'model_name' => 'Corolla', 'purchase_price' => '10000.00', 'sticker_price' => '15000.00', 'vat_type_id' => $purchaseVat->id,
            'date_bought' => '2026-01-01', 'status' => 'stock']);
        $vehicle->extra()->create(['odometer_type' => 'km', 'odometer' => 20000]);
        $quote = $this->quote('sales', [
            $this->line('stock', $vehicle->id, ['quantity' => '1.000', 'unit_price_net' => '15000.00']),
            $this->line('freetype', null, ['description' => 'Delivery', 'quantity' => '1.000', 'unit_price_net' => '100.00', 'vat_rate' => '23.00']),
            $this->line('freetype', null, ['description' => 'Deposit to be Paid', 'quantity' => '1.000', 'unit_price_net' => '500.00']),
            $this->line('freetype', null, ['item_code' => 'Trade In', 'quantity' => '1.000', 'unit_price_net' => '-3000.00']),
        ], ['trade_in' => ['reg' => '161 d 100', 'make' => 'Ford', 'model' => 'Focus', 'derivative' => 'Zetec',
            'chassis' => 'TRADE-VIN-001', 'colour' => 'Blue', 'engine' => '1600', 'body' => 'Hatchback',
            'fuel' => 'Petrol', 'year' => 2016, 'mileage' => 90000, 'roadTax' => '280', 'taxClass' => 'Private']]);
        self::assertSame('12623.00', $quote->gross_total);
        $data = ['type' => 'sale', 'vehicle_id' => $vehicle->id, 'vat_type_id' => $salesVat->id, 'salesperson_id' => $this->actor->id,
            'trade_in_vehicle_type_id' => $vehicleType->id, 'trade_in_vat_type_id' => $purchaseVat->id];
        $this->post(route('app.quotes.convert', $quote), $data)->assertSessionHasNoErrors()->assertRedirect();
        $sale = Sale::query()->with(['charges', 'extra.tradeVehicle.extra'])->sole();
        self::assertSame('awaiting invoice', $sale->status);
        self::assertSame('15123.00', number_format((float) $sale->retail_price, 2, '.', ''));
        self::assertCount(1, $sale->charges);
        self::assertSame('161D100', $sale->extra->tradeVehicle->registration);
        self::assertSame('tradein', $sale->extra->tradeVehicle->status);
        self::assertSame('280', $sale->extra->tradeVehicle->extra->road_tax);
        self::assertSame('Private', $sale->extra->tradeVehicle->extra->tax_class);
        self::assertSame('3000.00', number_format((float) $sale->extra->tradeVehicle->purchase_price, 2, '.', ''));
        self::assertFalse($sale->extra->deposit_payments[0]['received']);
        self::assertSame('sale', $quote->refresh()->converted_type);
        self::assertSame($sale->id, $quote->converted_id);
        $this->get(route('app.quotes.show', $quote))->assertInertia(fn (Assert $page): Assert => $page
            ->where('workflow.conversion.id', $sale->id)->where('actions.edit_url', null));
        $this->post(route('app.quotes.convert', $quote), $data)->assertSessionHasErrors('quote');
        self::assertSame(1, Sale::query()->count());
        app(CancelVehicleSale::class)->handle($sale, 'Test cancellation', $this->actor);
        self::assertNull($quote->refresh()->converted_id);
        self::assertSame('stock', $vehicle->refresh()->status);
    }

    public function test_service_quote_creates_parts_invoice_with_codes_and_ignores_other_lines(): void
    {
        Storage::fake('local');
        Http::fake();
        app(DealerIntegrationSettings::class)->connectXero($this->dealer->id, 'tenant', 'token');
        $part = $this->part();
        $quote = $this->quote('service', [$this->line('part', $part->id), $this->line('freetype', null)]);
        $this->post(route('app.quotes.convert', $quote), ['type' => 'parts'])->assertSessionHasNoErrors()->assertRedirect()
            ->assertSessionHas('xero_export');
        Http::assertNothingSent();
        $sale = PartSale::query()->with('lines')->sole();
        self::assertSame('PAD-001', $sale->lines->sole()->part_code_snapshot);
        self::assertSame('3.000', $part->refresh()->stock);
        self::assertSame('200.00', $sale->net_total);
        self::assertSame('parts', $quote->refresh()->converted_type);
        Storage::disk('local')->put('quote/original.pdf', 'original attachment');
        $quote->documents()->create(['dealer_id' => $this->dealer->id, 'category' => 'attachment',
            'name' => 'Original PDF', 'storage_disk' => 'local', 'storage_key' => 'quote/original.pdf']);
        $quote->update(['printed_at' => now(), 'sent_at' => now()]);
        $this->post(route('app.quotes.copy', $quote))->assertSessionHasNoErrors()->assertRedirect();
        $copy = Quote::query()->where('version', 2)->with(['documents', 'quoteLines'])->sole();
        self::assertSame($quote->number, $copy->number);
        self::assertSame('service', $copy->type);
        self::assertNull($copy->converted_id);
        self::assertNull($copy->printed_at);
        self::assertNull($copy->sent_at);
        self::assertCount(2, $copy->quoteLines);
        self::assertNotSame('quote/original.pdf', $copy->documents->sole()->storage_key);
        Storage::disk('local')->assertExists($copy->documents->sole()->storage_key);
        Storage::disk('local')->assertExists('quote/original.pdf');
        self::assertSame('parts', $quote->refresh()->converted_type);
    }

    public function test_service_quote_creates_job_card_with_service_vat_and_preserves_inventory(): void
    {
        $serviceVat = $this->vat(['type' => 'sales', 'parts' => true, 'parts_type' => 'service', 'rate' => '21.00']);
        $part = $this->part();
        $part->extra->update(['service_vat_type_id' => $serviceVat->id]);
        $quote = $this->quote('service', [$this->line('part', $part->id), $this->line('freetype', null)]);
        $vehicle = Vehicle::query()->create(['dealer_id' => $this->dealer->id, 'registration' => '251-D-99', 'make_name' => 'Toyota', 'model_name' => 'Corolla', 'status' => 'stock']);
        $this->post(route('app.quotes.convert', $quote), ['type' => 'job', 'registration' => '251D99'])->assertSessionHasNoErrors()->assertRedirect();
        $job = JobCard::query()->with('jobCardLines')->sole();
        self::assertSame('active', $job->status);
        self::assertSame('21.00', number_format((float) $job->jobCardLines->sole()->vat, 2, '.', ''));
        self::assertSame('5.000', $part->refresh()->stock);
        self::assertSame('job', $quote->refresh()->converted_type);
        self::assertSame($vehicle->id, $job->vehicle_id);
        self::assertSame('Toyota', $job->vehicle_make);
    }

    public function test_service_quote_uses_motorcheck_before_opening_the_conversion_transaction(): void
    {
        $quote = $this->quote('service', [$this->line('part', $this->part()->id)]);
        $this->partialMock(DealerIntegrationSettings::class)->shouldReceive('motorcheckAvailable')->andReturn(true);
        $this->mock(MotorcheckVehicleLookup::class)->shouldReceive('lookup')->once()
            ->with($this->dealer->id, '261D222')->andReturnUsing(function (): array {
                self::assertSame(0, DB::transactionLevel());

                return ['vehicle' => ['make_name' => 'Toyota', 'model_name' => 'Corolla', 'trim' => 'Luna',
                    'chassis' => 'NEWCUSTOMERVIN', 'engine' => '1800', 'fuel' => 'petrol',
                    'first_reg' => '2026-01-01', 'original_registration' => null]];
            });
        $this->post(route('app.quotes.convert', $quote), ['type' => 'job', 'registration' => '261-D-222'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $job = JobCard::query()->sole();
        self::assertSame('261D222', $job->registration);
        self::assertSame('NEWCUSTOMERVIN', $job->vehicle_vin);
        self::assertSame('Toyota', $job->vehicle_make);
    }

    public function test_failed_parts_conversion_rolls_back_stock_documents_and_quote_link(): void
    {
        $part = $this->part();
        $quote = $this->quote('service', [$this->line('part', $part->id, ['quantity' => '6.000'])]);
        $this->post(route('app.quotes.convert', $quote), ['type' => 'parts'])->assertSessionHasErrors('lines.0.quantity');
        self::assertSame('5.000', $part->refresh()->stock);
        self::assertNull($quote->refresh()->converted_id);
        self::assertDatabaseCount('parts_sales', 0);
        self::assertDatabaseCount('financial_documents', 0);
    }

    public function test_conversion_validates_quote_type_destination_role_customer_and_dealer(): void
    {
        $quote = $this->quote('sales', [$this->line('freetype', null)]);
        $this->post(route('app.quotes.convert', $quote), ['type' => 'parts'])->assertSessionHasErrors('type');
        $serviceQuote = $this->quote('service', [$this->line('part', $this->part()->id)]);
        $salesUser = User::factory()->create(['dealer_id' => $this->dealer->id, 'permissions' => 'sales executive', 'type' => 'sales executive']);
        $this->actingAs($salesUser)->post(route('app.quotes.convert', $serviceQuote), ['type' => 'parts'])->assertForbidden();
        $this->actingAs($this->actor);
        $this->lead->update(['customer_id' => null]);
        $this->post(route('app.quotes.convert', $serviceQuote), ['type' => 'parts'])->assertSessionHasErrors('contact_id');
        $other = Dealer::factory()->create();
        $this->actingAs(User::factory()->create(['dealer_id' => $other->id, 'permissions' => 'administrator']))
            ->post(route('app.quotes.convert', $serviceQuote), ['type' => 'parts'])->assertNotFound();
    }

    public function test_quote_can_link_or_create_contact_without_changing_the_quote_snapshot(): void
    {
        $this->lead->update(['customer_id' => null]);
        $quote = $this->quote('service', [$this->line('freetype', null)]);
        $this->patch(route('app.quotes.contact', $quote), ['contact_id' => $this->customer->id])->assertSessionHasNoErrors();
        self::assertSame($this->customer->id, (int) $this->lead->refresh()->customer_id);
        self::assertSame('active', $this->lead->status);
        $this->patch(route('app.quotes.contact', $quote), ['contact_id' => null])->assertSessionHasNoErrors();
        self::assertSame('closed', $this->lead->refresh()->status);
        self::assertSame('Jane Buyer', $quote->refresh()->lead_name);
        $other = Contact::query()->create(['dealer_id' => Dealer::factory()->create()->id, 'type' => 'customer', 'status' => 'active',
            'kind' => 'person', 'first_name' => 'Other', 'last_name' => 'Buyer', 'email' => 'other@example.test', 'phone_number' => '1']);
        $this->lead->update(['status' => 'active']);
        $this->patch(route('app.quotes.contact', $quote), ['contact_id' => $other->id])->assertNotFound();
    }

    public function test_quote_form_validates_type_trade_in_and_rejects_unsupported_negative_lines(): void
    {
        $part = $this->part();
        $payload = ['type' => 'sales', 'lead_id' => $this->lead->id, 'document_date' => '2026-10-05',
            'lines' => [$this->line('part', $part->id)]];
        $this->post(route('app.quotes.store'), $payload)->assertSessionHasErrors('lines.0.item_type');
        $payload['type'] = 'service';
        $this->post(route('app.quotes.store'), $payload)->assertSessionHasNoErrors();
        $quote = Quote::query()->sole();
        $this->put(route('app.quotes.update', $quote), [...$payload, 'type' => 'sales'])->assertSessionHasErrors('type');
        $this->post(route('app.quotes.store'), [...$payload, 'lines' => [$this->line('freetype', null, ['unit_price_net' => '-1.00'])]])
            ->assertSessionHasErrors('lines.0.unit_price_net');
        $payload = ['type' => 'sales', 'lead_id' => $this->lead->id, 'document_date' => '2026-10-05',
            'trade_in' => ['reg' => '161 d 200', 'year' => 161, 'value' => '50.00'],
            'lines' => [$this->line('freetype', null), $this->line('freetype', null, ['item_code' => 'Trade In', 'quantity' => '1.000', 'unit_price_net' => '-50.00'])]];
        $this->post(route('app.quotes.store'), $payload)->assertSessionHasNoErrors();
        $quote = Quote::query()->where('type', 'sales')->sole();
        self::assertSame('150.00', $quote->net_total);
        self::assertSame('161D200', $quote->trade_in['reg']);
        $this->get(route('app.quotes.print', $quote))->assertOk()->assertSee('TRADE-IN')->assertSee('161D200');
        $this->post(route('app.quotes.store'), [...$payload, 'lines' => [...$payload['lines'], $payload['lines'][1]]])
            ->assertSessionHasErrors('lines.2.unit_price_net');
        $this->post(route('app.quotes.store'), [...$payload, 'lines' => [[...$payload['lines'][1], 'unit_price_net' => '50.00']]])
            ->assertSessionHasErrors('lines.0.unit_price_net');
        self::assertSame(1, Quote::query()->where('type', 'sales')->count());
        $this->put(route('app.quotes.update', $quote), [...$payload, 'trade_in' => null, 'lines' => [$payload['lines'][0]]])->assertSessionHasNoErrors();
        self::assertNull($quote->refresh()->trade_in);
        self::assertSame('200.00', $quote->net_total);
    }

    private function quote(string $type, array $lines, array $extra = []): Quote
    {
        return app(SaveQuote::class)->handle(['type' => $type, 'lead_id' => $this->lead->id,
            'document_date' => '2026-10-05', 'lines' => $lines, ...$extra], $this->actor);
    }

    private function line(string $type, ?int $id, array $extra = []): array
    {
        return ['item_type' => $type, 'item_id' => $id, 'item_code' => '', 'description' => 'Test item',
            'quantity' => '2.000', 'unit_price_net' => '100.00', 'discount_rate' => '0.00', 'vat_rate' => '0.00', ...$extra];
    }

    private function vat(array $extra): VatType
    {
        return VatType::query()->create(['dealer_id' => $this->dealer->id, 'name' => 'Test VAT', 'status' => 'active', 'rate' => '0.00', ...$extra]);
    }

    private function part(): Part
    {
        $part = Part::query()->create(['dealer_id' => $this->dealer->id, 'code' => 'PAD-001', 'name' => 'Brake pad', 'stock' => '5.000', 'status' => 'active']);
        $part->extra()->create(['cost_price' => '10.00', 'price' => '100.00', 'retail_vat' => '0.00', 'service_vat' => '0.00']);

        return $part;
    }
}
