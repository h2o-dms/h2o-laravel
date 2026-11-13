<?php

namespace Tests\Feature;

use App\Costs\CostCategory;
use App\Integrations\DealerIntegrationSettings;
use App\Models\Cost;
use App\Models\Dealer;
use App\Models\Report;
use App\Models\Sale;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehiclePurchaseBill;
use App\Reports\ReportRunner;
use App\Reports\ReportSection;
use App\Sales\PostVehicleSaleCreditNote;
use App\Sales\SaveVehicleSale;
use App\Vehicles\VehiclePhotos;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

final class VehicleSaleWorkflowTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
    }

    public function test_vehicle_sale_persists_financial_snapshot_and_updates_stock_status(): void
    {
        $actor = $this->records();
        $vehicle = Vehicle::query()->findOrFail(100);

        $sale = app(SaveVehicleSale::class)->handle($vehicle, $this->payload(), $actor);

        $this->assertSame('awaiting invoice', $sale->status);
        $this->assertSame('awaiting invoice', $vehicle->fresh()->status);
        $this->assertSame('15123.00', $sale->retail_price);
        $this->assertSame('15000.00', $sale->financial->vehicle_retail_gross);
        $this->assertSame('15123.00', $sale->financial->invoice_gross);
        $this->assertSame('2439.02', $sale->financial->actual_net_profit);
        $this->assertSame('2689.02', $sale->financial->profit_including_finance_subsidy);
        $this->assertNull($sale->financial->invoice_locked_at);
        $this->assertDatabaseHas('sales', [
            'id' => $sale->getKey(),
            'vat' => 583.98,
            'net_profit' => 2439.02,
        ]);
        $this->assertDatabaseHas('sale_charges', [
            'sale_id' => $sale->getKey(),
            'description' => 'Delivery charge',
            'gross_amount' => 123.00,
        ]);
    }

    public function test_sold_sale_locks_the_snapshot_against_edits(): void
    {
        $actor = $this->records();
        $sale = $this->completeSale();

        $this->assertNotNull($sale->financial->invoice_locked_at);
        $this->assertNotNull($sale->financial_document_id);
        $this->assertSame('15123.00', $sale->financialDocument->gross_total);
        $this->assertSame('vehicle_sale', $sale->financialDocument->source_type);
        $this->assertCount(2, $sale->financialDocument->lines);
        $this->assertFalse($actor->can('update', $sale));
    }

    public function test_sale_detail_combines_the_sold_vehicle_stock_record_and_invoice_with_role_scoping(): void
    {
        $accounts = $this->records();
        $sale = $this->completeSale();
        $sale->update(['days' => 0]);

        $this->actingAs($accounts)->get(route('app.vehicle-sales.show', $sale))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/VehicleSales/Show')
                ->where('vehicle_details.id', 100)
                ->where('vehicle_details.registration', '251-D-1')
                ->where('vehicle_details.days_in_stock', 236)
                ->where('sale.days_in_stock', 236)
                ->where('vehicle_details.purchase.price_including_vat', 12000)
                ->where('vehicle_details.invoice.sale_id', $sale->id)
                ->where('sale.invoice.id', $sale->financial_document_id)
                ->has('vehicle_details.applied_costs', 1));

        $salesExecutive = User::query()->findOrFail(11);
        $this->actingAs($salesExecutive)->get(route('app.vehicle-sales.show', $sale))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('vehicle_details.id', 100)
                ->where('vehicle_details.purchase', null)
                ->where('vehicle_details.accounting', null)
                ->where('vehicle_details.invoice.sale_id', $sale->id));
    }

    public function test_cost_changes_recalculate_profit_without_changing_the_locked_invoice(): void
    {
        $actor = $this->records();
        $sale = $this->completeSale();
        $documentId = $sale->financial_document_id;
        $invoiceHash = [
            $sale->financial->invoice_net,
            $sale->financial->invoice_vat,
            $sale->financial->invoice_gross,
        ];
        $cost = Cost::query()->create([
            'dealer_id' => 1,
            'category' => CostCategory::Reconditioning->label(),
            'category_key' => CostCategory::Reconditioning,
            'status' => 'active',
            'name' => 'Post-sale preparation',
            'description' => 'Late preparation invoice',
            'default_amount' => '50.00',
            'vat_rate' => '23.00',
        ]);

        $this->actingAs($actor)->post(route('app.vehicles.costs.store', 100), [
            'cost_id' => $cost->getKey(),
            'net_amount' => '50.00',
            'date_applied' => '2026-08-26',
            'description' => 'Late preparation invoice',
        ])->assertSessionHasNoErrors();

        $sale->refresh()->load(['financial', 'financialDocument']);
        $this->assertSame($invoiceHash, [
            $sale->financial->invoice_net,
            $sale->financial->invoice_vat,
            $sale->financial->invoice_gross,
        ]);
        $this->assertSame('2389.02', $sale->financial->actual_net_profit);
        $this->assertSame($documentId, $sale->financial_document_id);
        $this->assertSame('15123.00', $sale->financialDocument->gross_total);
        $this->assertDatabaseCount('financial_documents', 1);
    }

    public function test_customer_credit_notes_can_be_partial_and_cannot_exceed_the_invoice(): void
    {
        $actor = $this->records();
        $sale = $this->completeSale();
        $vehicleLine = $sale->financialDocument->lines
            ->firstWhere('source_line_type', 'vehicle_sale_vehicle');

        $this->actingAs($actor)->post(route('app.vehicle-sales.credit-notes.store', $sale), [
            'document_date' => '2026-08-26',
            'reason' => 'Partial customer adjustment',
            'lines' => [[
                'financial_document_line_id' => $vehicleLine->getKey(),
                'gross_amount' => '100.00',
            ]],
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('vehicle_sale_credit_notes', [
            'sale_id' => $sale->getKey(),
            'net_total' => '96.26',
            'vat_total' => '3.74',
            'gross_total' => '100.00',
            'is_full_credit' => false,
        ]);
        $creditDocument = DB::table('financial_documents')
            ->where('source_type', 'vehicle_sale_credit_note')
            ->first();
        $this->assertNotNull($creditDocument);
        $this->assertSame($sale->financial_document_id, $creditDocument->credited_document_id);
        $this->assertSame('sold', $sale->fresh()->status);
        $this->assertSame('sold', $sale->vehicle->fresh()->status);

        $this->actingAs($actor)->post(route('app.vehicle-sales.credit-notes.store', $sale), [
            'document_date' => '2026-08-26',
            'reason' => 'Invalid excess credit',
            'lines' => [[
                'financial_document_line_id' => $vehicleLine->getKey(),
                'gross_amount' => '14900.01',
            ]],
        ])->assertSessionHasErrors('lines.0.gross_amount');

        $this->assertDatabaseCount('vehicle_sale_credit_notes', 1);
        $this->assertDatabaseCount('financial_documents', 2);
    }

    public function test_multiple_customer_credits_can_fully_credit_the_invoice(): void
    {
        $actor = $this->records();
        $sale = $this->completeSale();
        $vehicleLine = $sale->financialDocument->lines->firstWhere('source_line_type', 'vehicle_sale_vehicle');
        $chargeLine = $sale->financialDocument->lines->firstWhere('source_line_type', 'vehicle_sale_charge');
        $route = route('app.vehicle-sales.credit-notes.store', $sale);

        $this->actingAs($actor)->post($route, [
            'document_date' => '2026-08-26',
            'reason' => 'Initial adjustment',
            'lines' => [[
                'financial_document_line_id' => $vehicleLine->getKey(),
                'gross_amount' => '100.00',
            ]],
        ])->assertSessionHasNoErrors();
        $this->actingAs($actor)->post($route, [
            'document_date' => '2026-08-27',
            'reason' => 'Complete cancellation value',
            'lines' => [
                ['financial_document_line_id' => $vehicleLine->getKey(), 'gross_amount' => '14900.00'],
                ['financial_document_line_id' => $chargeLine->getKey(), 'gross_amount' => '123.00'],
            ],
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('vehicle_sale_credit_notes', [
            'sale_id' => $sale->getKey(),
            'gross_total' => '15023.00',
            'is_full_credit' => true,
        ]);
        $this->assertDatabaseCount('vehicle_sale_credit_notes', 2);
        $this->assertDatabaseCount('financial_documents', 3);

        $this->actingAs($actor)->get(route('app.vehicle-sales.show', $sale))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('sale.remaining_credit_gross', 0)
                ->where('actions.credit_note_url', null)
                ->has('sale.credit_notes', 2));
    }

    public function test_fully_credited_sale_can_be_cancelled_and_returns_the_same_vehicle_to_stock(): void
    {
        $accounts = $this->records();
        $manager = User::query()->findOrFail(12);
        $sale = $this->completeSale([
            'has_trade_in' => true,
            'trade_in_vehicle' => $this->tradeInPayload(),
        ]);
        $tradeVehicleId = $sale->extra->trade_vehicle_id;

        $this->actingAs($accounts)->post(route('app.vehicle-sales.credit-notes.store', $sale), [
            'document_date' => '2026-08-27',
            'reason' => 'Customer cancellation credit',
            'lines' => $sale->financialDocument->lines->map(fn ($line): array => [
                'financial_document_line_id' => $line->getKey(),
                'gross_amount' => $line->gross_amount,
            ])->all(),
        ])->assertSessionHasNoErrors();

        $this->actingAs($manager)->get(route('app.vehicle-sales.show', $sale))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('sale.remaining_credit_gross', 0)
                ->where('actions.cancel_url', route('app.vehicle-sales.cancel', $sale)));

        $this->actingAs($accounts)->post(route('app.vehicle-sales.cancel', $sale), [
            'reason' => 'Accounts cannot change inventory state.',
        ])->assertForbidden();

        $this->actingAs($manager)->post(route('app.vehicle-sales.cancel', $sale), [
            'reason' => 'Customer withdrew after invoicing.',
        ])->assertSessionHasNoErrors()->assertRedirectToRoute('app.vehicle-sales.show', $sale);

        $this->assertDatabaseHas('sales', [
            'id' => $sale->getKey(),
            'status' => 'cancelled',
            'cancelled_by_user_id' => $manager->getKey(),
            'cancellation_reason' => 'Customer withdrew after invoicing.',
        ]);
        $this->assertDatabaseHas('vehicles', [
            'id' => 100,
            'status' => 'stock',
            'archive' => false,
        ]);
        $this->assertDatabaseHas('vehicles', [
            'id' => $tradeVehicleId,
            'status' => 'archived',
            'archive' => true,
        ]);
        $this->assertDatabaseHas('vehicle_extras', [
            'id' => $tradeVehicleId,
            'advertise' => 'no',
        ]);
        $this->assertDatabaseCount('financial_documents', 2);

        $this->actingAs($manager)->get(route('app.vehicle-sales.show', $sale))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('sale.status', 'cancelled')
                ->where('sale.cancellation.cancelled_by', 'Sales Manager')
                ->where('actions.cancel_url', null));

        $replacement = app(SaveVehicleSale::class)->handle(
            Vehicle::query()->findOrFail(100),
            $this->payload(),
            $accounts,
        );
        $this->assertNotSame($sale->getKey(), $replacement->getKey());
        $this->assertSame(100, (int) $replacement->vehicle_id);

        $this->actingAs($manager)->get(route('app.vehicle-sales.show', $sale))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('vehicle_details.invoice.sale_id', $sale->id)
                ->where('sale.status', 'cancelled'));
    }

    public function test_sale_cannot_be_cancelled_until_the_invoice_is_fully_credited(): void
    {
        $this->records();
        $manager = User::query()->findOrFail(12);
        $sale = $this->completeSale();

        $this->actingAs($manager)->post(route('app.vehicle-sales.cancel', $sale), [
            'reason' => 'Attempt before crediting.',
        ])->assertSessionHasErrors('sale');

        $this->assertSame('sold', $sale->fresh()->status);
        $this->assertSame('sold', $sale->vehicle->fresh()->status);
    }

    public function test_trade_in_is_created_outside_stock_and_promoted_when_sale_is_sold(): void
    {
        $actor = $this->records();
        $payload = [...$this->payload(), 'has_trade_in' => true, 'trade_in_vehicle' => $this->tradeInPayload()];
        $sale = app(SaveVehicleSale::class)->handle(Vehicle::query()->findOrFail(100), $payload, $actor);
        $tradeIn = $sale->extra->tradeVehicle;

        $this->assertNotNull($tradeIn);
        $this->assertSame('tradein', $tradeIn->status);
        $this->assertSame(20, $tradeIn->supplier_id);
        $this->assertSame('yes', $tradeIn->extra->trade_in);
        $this->assertSame(20, $tradeIn->extra->trade_in_contact_id);

        $manager = User::query()->findOrFail(12);
        $payload['status'] = 'awaiting approval';
        $payload['trade_in_vehicle']['colour'] = 'Black';
        $sale = app(SaveVehicleSale::class)->handle($sale->vehicle, $payload, $manager, $sale);
        $payload['status'] = 'sold';
        $sale = app(SaveVehicleSale::class)->handle($sale->vehicle, $payload, $manager, $sale);

        $this->assertSame('stock', $tradeIn->fresh()->status);
        $this->assertSame('Black', $tradeIn->fresh('extra')->extra->colour);
        $this->assertSame('2026-08-25', $tradeIn->fresh()->date_bought->setTimezone(config('h2o.display_timezone'))->toDateString());
        $this->assertNotNull($sale->financial->invoice_locked_at);
    }

    public function test_removing_a_draft_trade_in_archives_and_unlinks_it(): void
    {
        $actor = $this->records();
        $sale = app(SaveVehicleSale::class)->handle(Vehicle::query()->findOrFail(100), [
            ...$this->payload(),
            'has_trade_in' => true,
            'trade_in_vehicle' => $this->tradeInPayload(),
        ], $actor);
        $tradeInId = $sale->extra->trade_vehicle_id;

        $sale = app(SaveVehicleSale::class)->handle($sale->vehicle, [
            ...$this->payload(),
            'has_trade_in' => false,
        ], $actor, $sale);

        $this->assertNull($sale->extra->trade_vehicle_id);
        $this->assertDatabaseHas('vehicles', [
            'id' => $tradeInId,
            'status' => 'archived',
            'archive' => true,
        ]);
    }

    public function test_sale_form_accepts_a_complete_trade_in_payload(): void
    {
        $actor = $this->records();

        $response = $this->actingAs($actor)->post(route('app.vehicle-sales.store', 100), [
            ...$this->payload(),
            'has_trade_in' => true,
            'trade_in_vehicle' => $this->tradeInPayload(),
        ]);

        $saleId = (int) DB::table('sales')->value('id');
        $response->assertRedirectToRoute('app.vehicle-sales.show', $saleId);
        $this->assertDatabaseHas('vehicles', [
            'registration' => '231 D 2000',
            'chassis' => 'TRADEINVIN2000',
            'status' => 'tradein',
        ]);
    }

    public function test_trade_in_optional_references_can_be_empty_selected_and_cleared_with_legacy_non_nullable_columns(): void
    {
        $actor = $this->records();
        DB::table('vehicles')->update(['model_id' => 0, 'category_id' => 0]);
        Schema::table('vehicles', function (Blueprint $table): void {
            $table->unsignedBigInteger('model_id')->nullable(false)->change();
            $table->unsignedBigInteger('category_id')->nullable(false)->default(0)->change();
        });
        DB::table('models')->insert(['id' => 5, 'make' => 'Toyota', 'name' => 'Corolla']);
        DB::table('categories')->insert(['id' => 7, 'dealer_id' => 1, 'name' => 'Passenger cars']);
        $tradeIn = [...$this->tradeInPayload(), 'model_id' => null, 'category_id' => null,
            'reg_book' => null, 'sticker_price' => null, 'odometer' => null,
            'key_location' => null, 'key_position' => null, 'import_data' => null];
        $payload = [...$this->payload(), 'has_trade_in' => true, 'trade_in_vehicle' => $tradeIn];

        $this->actingAs($actor)->post(route('app.vehicle-sales.store', 100), $payload)->assertSessionHasNoErrors();
        $sale = Sale::query()->with('extra.tradeVehicle.extra')->sole();
        $vehicle = $sale->extra->tradeVehicle;
        $this->assertSame(0, $vehicle->model_id);
        $this->assertSame(0, $vehicle->category_id);
        $this->assertSame('', $vehicle->reg_book);
        $this->assertSame(0, $vehicle->extra->odometer);
        $this->assertSame(0, $vehicle->extra->key_location);
        $this->assertSame(0, $vehicle->extra->key_position);
        $this->assertSame([], $vehicle->extra->import_data);
        $this->get(route('app.vehicle-sales.edit', $sale))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('trade_in.vehicle.model_id', null)
                ->where('trade_in.vehicle.category_id', null));

        $selected = [...$payload, 'trade_in_vehicle' => [...$tradeIn, 'model_id' => 5, 'category_id' => 7]];
        $this->put(route('app.vehicle-sales.update', $sale), $selected)->assertSessionHasNoErrors();
        $this->assertSame(5, $vehicle->fresh()->model_id);
        $this->assertSame(7, $vehicle->fresh()->category_id);
        $this->put(route('app.vehicle-sales.update', $sale), $payload)->assertSessionHasNoErrors();
        $this->assertSame(0, $vehicle->fresh()->model_id);
        $this->assertSame(0, $vehicle->fresh()->category_id);
        $this->assertSame($vehicle->id, $sale->extra->fresh()->trade_vehicle_id);
        $this->assertDatabaseCount('vehicles', 2);
    }

    public function test_trade_in_allowance_cannot_exceed_the_vehicle_sales_invoice(): void
    {
        $actor = $this->records();
        $tradeIn = $this->tradeInPayload();
        $tradeIn['purchase_price'] = '15000.01';

        $this->actingAs($actor)->post(route('app.vehicle-sales.store', 100), [
            ...$this->payload(),
            'has_trade_in' => true,
            'trade_in_vehicle' => $tradeIn,
        ])->assertSessionHasErrors('trade_in_vehicle.purchase_price');

        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseMissing('vehicles', ['registration' => '231 D 2000']);
    }

    public function test_vat_qualifying_vehicle_cannot_be_accepted_as_a_trade_in(): void
    {
        $actor = $this->records();
        DB::table('vat_types')->insert([
            'id' => 32, 'dealer_id' => 1, 'name' => 'Qualifying purchase', 'rate' => 23,
            'status' => 'active', 'scheme' => 'qualifying', 'type' => 'purchases', 'parts' => false,
        ]);
        $tradeIn = $this->tradeInPayload();
        $tradeIn['vat_type_id'] = 32;

        $this->actingAs($actor)->post(route('app.vehicle-sales.store', 100), [
            ...$this->payload(),
            'has_trade_in' => true,
            'trade_in_vehicle' => $tradeIn,
        ])->assertSessionHasErrors('trade_in_vehicle.vat_type_id');

        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseMissing('vehicles', ['registration' => '231 D 2000']);
    }

    public function test_vehicle_sale_cannot_skip_workflow_stages(): void
    {
        $this->records();
        $manager = User::query()->findOrFail(12);

        $this->actingAs($manager)->post(route('app.vehicle-sales.store', 100), [
            ...$this->payload(),
            'status' => 'awaiting approval',
        ])->assertSessionHasErrors('status');

        $this->assertDatabaseCount('sales', 0);

        $sale = app(SaveVehicleSale::class)->handle(
            Vehicle::query()->findOrFail(100),
            $this->payload(),
            $manager,
        );

        $this->actingAs($manager)->put(route('app.vehicle-sales.update', $sale), [
            ...$this->payload(),
            'status' => 'sold',
        ])->assertSessionHasErrors('status');

        $this->assertSame('awaiting invoice', $sale->fresh()->status);
        $this->assertSame('awaiting invoice', $sale->vehicle->fresh()->status);
    }

    public function test_vehicle_sale_can_only_be_finalized_on_a_date_in_the_active_period(): void
    {
        config(['h2o.display_timezone' => 'Europe/Dublin']);
        $this->records();
        $manager = User::query()->findOrFail(12);
        Dealer::query()->findOrFail($manager->dealer_id)->update([
            'active_period_start' => '2026-08-26',
            'active_period_end' => '2026-08-26',
        ]);

        $payload = $this->payload();
        $this->actingAs($manager)->post(route('app.vehicle-sales.store', 100), $payload)->assertSessionHasNoErrors();
        $sale = Sale::query()->sole();
        $url = route('app.vehicle-sales.update', $sale);
        $this->put($url, [...$payload, 'status' => 'awaiting approval'])->assertSessionHasNoErrors();

        foreach (['2026-08-25', '2026-08-27'] as $outsidePeriod) {
            $this->put($url, [...$payload, 'status' => 'sold', 'sale_date' => $outsidePeriod])
                ->assertSessionHasErrors('sale_date');

            $sale->refresh();
            $this->assertSame('awaiting approval', $sale->status);
            $this->assertSame('awaiting approval', $sale->vehicle->status);
            $this->assertNull($sale->financial->invoice_locked_at);
            $this->assertDatabaseCount('financial_documents', 0);
        }

        $this->put($url, [...$payload, 'status' => 'sold', 'sale_date' => '2026-08-26'])->assertSessionHasNoErrors();
        $sale->refresh();
        $this->assertSame('sold', $sale->status);
        $this->assertSame('2026-08-26', $sale->financialDocument?->document_date->toDateString());
    }

    public function test_only_sales_managers_and_administrators_can_advance_a_sale(): void
    {
        $this->records();
        $salesExecutive = User::query()->findOrFail(11);
        $manager = User::query()->findOrFail(12);
        $administrator = User::query()->findOrFail(13);
        $sale = app(SaveVehicleSale::class)->handle(
            Vehicle::query()->findOrFail(100),
            $this->payload(),
            $salesExecutive,
        );

        $this->assertTrue($manager->can('advance', $sale));
        $this->assertTrue($administrator->can('advance', $sale));
        $this->assertFalse($salesExecutive->can('advance', $sale));

        $this->actingAs($salesExecutive)->put(route('app.vehicle-sales.update', $sale), [
            ...$this->payload(),
            'status' => 'awaiting approval',
        ])->assertSessionHasErrors('status');

        $this->actingAs($manager)->put(route('app.vehicle-sales.update', $sale), [
            ...$this->payload(),
            'status' => 'awaiting approval',
        ])->assertSessionHasNoErrors();

        $this->assertSame('awaiting approval', $sale->fresh()->status);
        $this->assertSame('awaiting approval', $sale->vehicle->fresh()->status);
    }

    public function test_sale_form_exposes_only_the_next_valid_stage(): void
    {
        $this->records();
        $salesExecutive = User::query()->findOrFail(11);
        $manager = User::query()->findOrFail(12);

        $this->actingAs($manager)->get(route('app.vehicles.show', 100))
            ->assertInertia(fn ($page) => $page
                ->where('actions.sell_label', 'Send to awaiting invoice')
                ->where('actions.sell_url', route('app.vehicle-sales.create', 100)));

        $this->actingAs($manager)->get(route('app.vehicle-sales.create', 100))
            ->assertInertia(fn ($page) => $page
                ->where('workflow.status', 'awaiting invoice')
                ->where('workflow.next_status', null));

        $sale = app(SaveVehicleSale::class)->handle(
            Vehicle::query()->findOrFail(100),
            $this->payload(),
            $manager,
        );

        $this->actingAs($salesExecutive)->get(route('app.vehicle-sales.edit', $sale))
            ->assertInertia(fn ($page) => $page->where('workflow.next_status', null));

        $this->actingAs($manager)->get(route('app.vehicle-sales.edit', $sale))
            ->assertInertia(fn ($page) => $page
                ->where('workflow.status', 'awaiting invoice')
                ->where('workflow.next_status', 'awaiting approval')
                ->where('vehicle.first_registration', '2024-02-14')
                ->where('sale.retail_price', '16000.00')
                ->where('sale.sales_invoice', '15123.00')
                ->where('can_view_profit', true)
                ->where('financial_preview_url', route('app.vehicle-sales.financial-preview', 100)));

        $this->actingAs($manager)->get(route('app.vehicles.show', 100))
            ->assertInertia(fn ($page) => $page
                ->where('actions.sell_label', 'Complete sale')
                ->where('actions.sell_url', route('app.vehicle-sales.edit', $sale)));
    }

    public function test_sales_manager_can_preview_the_authoritative_profit_calculation(): void
    {
        $this->records();
        $manager = User::query()->findOrFail(12);

        $this->actingAs($manager)->post(route('app.vehicle-sales.financial-preview', 100), [
            'sale_date' => '2026-08-25',
            'vat_type_id' => 30,
            'retail_price' => '16000.00',
            'discount' => '1000.00',
            'finance_subsidy' => '250.00',
            'charges' => [[
                'net_amount' => '100.00',
                'vat_rate' => '23.00',
            ]],
        ])->assertOk()->assertJsonPath('financial.invoice_gross', '15123.00')
            ->assertJsonPath('financial.invoice_net', '14539.02')
            ->assertJsonPath('financial.actual_net_profit', '2439.02')
            ->assertJsonPath('financial.profit_including_finance_subsidy', '2689.02');

        $accounts = User::query()->findOrFail(10);
        $this->actingAs($accounts)->post(route('app.vehicle-sales.financial-preview', 100), [
            'sale_date' => '2026-08-25',
            'vat_type_id' => 30,
            'retail_price' => '16000.00',
            'discount' => '1000.00',
            'finance_subsidy' => '250.00',
            'charges' => [],
        ])->assertForbidden();
    }

    public function test_draft_sale_can_be_unsold_without_a_credit_note(): void
    {
        $this->records();
        $manager = User::query()->findOrFail(12);
        $sale = app(SaveVehicleSale::class)->handle(
            Vehicle::query()->findOrFail(100),
            [
                ...$this->payload(),
                'has_trade_in' => true,
                'trade_in_vehicle' => $this->tradeInPayload(),
            ],
            $manager,
        );
        $tradeVehicleId = $sale->extra->trade_vehicle_id;

        $this->actingAs($manager)->post(route('app.vehicle-sales.cancel', $sale), [
            'reason' => 'Customer withdrew before approval.',
        ])->assertSessionHasNoErrors();

        $this->assertSame('cancelled', $sale->fresh()->status);
        $this->assertSame('stock', $sale->vehicle->fresh()->status);
        $this->assertDatabaseHas('vehicles', [
            'id' => $tradeVehicleId,
            'status' => 'archived',
            'archive' => true,
        ]);
    }

    public function test_vehicle_accessories_use_retail_defaults_and_flow_through_preview_invoice_and_credit_without_consuming_stock_again(): void
    {
        $actor = $this->records();
        Schema::table('job_cards_lines', function (Blueprint $table): void {
            $table->string('description')->default('');
            $table->decimal('total', 14, 2)->default(0);
            $table->decimal('vat', 5, 2)->default(0);
        });
        $part = DB::table('parts')->insertGetId(['dealer_id' => 1, 'code' => 'ACC', 'name' => 'Towbar', 'stock' => 7]);
        DB::table('parts_extras')->insert(['id' => $part, 'price' => 50, 'retail_vat' => 23, 'xero_s_code' => 'PARTS-RETAIL']);
        $job = DB::table('job_cards')->insertGetId(['dealer_id' => 1, 'vehicle_id' => 100, 'status' => 'closed', 'number' => 55]);
        $line = DB::table('job_cards_lines')->insertGetId(['job_card_id' => $job, 'item_id' => $part, 'item_type' => 'part', 'description' => 'Towbar', 'qty' => 2, 'total' => 30, 'vat' => 13.5]);
        $this->actingAs($actor)->get(route('app.vehicle-sales.create', 100))->assertOk()->assertInertia(fn (Assert $page) => $page->where('accessory_options.0.amount', '50.00')->where('accessory_options.0.vatRate', '23.00')->where('accessory_options.0.lineId', $line));
        $accessories = [['lineId' => $line, 'qty' => '2.000', 'amount' => '50.00', 'vatRate' => '23.00', 'partId' => 999999, 'name' => 'Forged name']];
        $manager = User::findOrFail(12);
        $this->actingAs($manager)->postJson(route('app.vehicle-sales.financial-preview', 100), [...$this->payload(), 'accessories' => $accessories])->assertOk()->assertJsonPath('financial.invoice_gross', '15246.00');
        $sale = $this->completeSale(['accessories' => $accessories]);
        $this->assertSame('15246.00', $sale->financialDocument->gross_total);
        $this->assertSame('200.00', $sale->financial->sale_charges_net);
        $this->assertSame('15000.00', $sale->financial->vehicle_retail_gross);
        $this->assertSame($part, $sale->extra->sale_accessories[0]['partId']);
        $this->assertSame('Towbar', $sale->extra->sale_accessories[0]['name']);
        $invoiceLine = $sale->financialDocument->lines->firstWhere('source_line_type', 'vehicle_sale_accessory');
        $this->assertSame('2.000', $invoiceLine->quantity);
        $this->assertSame('50.00', $invoiceLine->unit_amount_net);
        $this->assertSame('123.00', $invoiceLine->gross_amount);
        $this->assertSame('PARTS-RETAIL', $invoiceLine->xero_code_snapshot);
        $this->assertDatabaseHas('parts', ['id' => $part, 'stock' => 7]);
        $this->assertDatabaseCount('part_inventory_movements', 0);
        $this->actingAs($manager)->get(route('app.vehicle-sales.show', $sale))->assertOk()->assertInertia(fn (Assert $page) => $page->where('sale.retail_price', 16000)->where('sale.accessories.0.quantity', '2.000'));
        $credit = app(PostVehicleSaleCreditNote::class)->handle($sale, ['document_date' => '2026-08-26', 'reason' => 'Accessory correction', 'lines' => [['financial_document_line_id' => $invoiceLine->id, 'gross_amount' => '123.00']]], $manager);
        $this->assertSame('123.00', $credit->gross_total);
        $this->assertDatabaseHas('parts', ['id' => $part, 'stock' => 7]);
    }

    public function test_accessory_must_come_from_a_closed_non_warranty_job_on_this_vehicle_and_cannot_be_duplicated(): void
    {
        $actor = $this->records();
        $part = DB::table('parts')->insertGetId(['dealer_id' => 1, 'code' => 'ACC', 'name' => 'Accessory']);
        $job = DB::table('job_cards')->insertGetId(['dealer_id' => 1, 'vehicle_id' => 999, 'status' => 'closed']);
        $line = DB::table('job_cards_lines')->insertGetId(['job_card_id' => $job, 'item_id' => $part, 'item_type' => 'part', 'qty' => 1]);
        $data = [...$this->payload(), 'accessories' => [['lineId' => $line, 'qty' => '1', 'amount' => '50.00', 'vatRate' => '23.00']]];
        $this->actingAs($actor)->post(route('app.vehicle-sales.store', 100), $data)->assertSessionHasErrors('accessories.0.lineId');
        DB::table('job_cards')->where('id', $job)->update(['vehicle_id' => 100, 'status' => 'active']);
        $this->post(route('app.vehicle-sales.store', 100), $data)->assertSessionHasErrors('accessories.0.lineId');
        DB::table('job_cards')->where('id', $job)->update(['status' => 'closed', 'warranty_partner_id' => 1]);
        $this->post(route('app.vehicle-sales.store', 100), $data)->assertSessionHasErrors('accessories.0.lineId');
        $this->assertDatabaseCount('sales', 0);
        $data['accessories'][] = $data['accessories'][0];
        $this->post(route('app.vehicle-sales.store', 100), $data)->assertSessionHasErrors('accessories.0.lineId');
    }

    public function test_demo_conversion_preserves_the_original_and_creates_linked_stock_and_documents_once(): void
    {
        config(['h2o.display_timezone' => 'Europe/Dublin']);
        $this->records();
        (require database_path('migrations/2026_10_06_200000_create_vehicle_purchase_bills.php'))->up();
        $actor = User::query()->findOrFail(11);
        Dealer::query()->findOrFail($actor->dealer_id)->update([
            'active_period_start' => '2026-08-25',
            'active_period_end' => '2026-08-25',
        ]);
        DB::table('vat_types')->where('id', 30)->update(['applies_to_vehicles' => true]);
        Storage::fake('local');
        Storage::fake('legacy_uploads');
        Storage::disk('legacy_uploads')->put('sys_dealers/1/cars/100/car.jpg', 'photo');
        DB::table('vehicle_extras')->where('id', 100)->update(['image' => 'car.jpg', 'last_check' => '2026-08-01']);
        $data = ['sale_date' => '2026-08-25', 'sale_price' => '15000.00', 'vehicle_type_id' => 40, 'vat_type_id' => 31, 'advertise' => false];
        $this->actingAs($actor)->get(route('app.vehicles.demo.create', 100))->assertOk();
        $response = $this->post(route('app.vehicles.demo.store', 100), $data)->assertSessionHasNoErrors();
        $demo = Vehicle::query()->where('id', '!=', 100)->with('extra')->sole();
        $response->assertRedirectToRoute('app.vehicles.show', $demo);
        self::assertSame('stock', $demo->status);
        self::assertSame('sold', Vehicle::query()->findOrFail(100)->status);
        self::assertSame(100, $demo->extra->demo_source_id);
        self::assertSame('15000.00', $demo->purchase_price);
        self::assertSame('0.00', $demo->vat);
        self::assertSame('no', $demo->extra->advertise);
        self::assertSame('2026-08-01', $demo->extra->last_check->toDateString());
        $sale = Sale::query()->with('financialDocument', 'financial')->sole();
        self::assertTrue($sale->demo);
        self::assertNotNull($sale->financial->invoice_locked_at);
        self::assertSame('15000.00', $sale->financialDocument->gross_total);
        self::assertSame('15000.00', VehiclePurchaseBill::query()->where('vehicle_id', $demo->id)->sole()->financialDocument->gross_total);
        self::assertSame(1, DB::table('applied_costs')->count());
        self::assertSame($sale->customer_id, $demo->supplier_id);
        self::assertSame('both', $sale->customer->type);
        $this->assertDatabaseHas('links', ['vehicle_id' => $demo->id, 'contact_id' => $sale->customer_id, 'status' => 'active']);
        Storage::disk('local')->assertExists(VehiclePhotos::path($demo, $demo->extra->image));
        $this->get(route('app.vehicles.show', 100))->assertOk()->assertInertia(fn (Assert $page) => $page->where('vehicle.demo_vehicles.0.id', $demo->id));
        $this->post(route('app.vehicles.demo.store', 100), $data)->assertForbidden();
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('vehicles', 2);
        $this->assertDatabaseCount('financial_documents', 2);
        $report = new Report(['dealer_id' => 1, 'section' => 'sold vehicles', 'fields' => ['registration'], 'rules' => [['field' => 'sale_status', 'operator' => '=', 'value' => ['demo']]]]);
        $report->section = ReportSection::SoldVehicles->value;
        $result = app(ReportRunner::class)->run($report, from: '2026-08-01', to: '2026-08-31');
        self::assertSame(1, $result['rows']->total());
        $sale->update(['demo' => false]);
        self::assertSame(0, app(ReportRunner::class)->run($report, from: '2026-08-01', to: '2026-08-31')['rows']->total());
    }

    public function test_demo_qualifying_purchase_and_bill_use_the_selected_vat_without_copying_original_purchase_costs(): void
    {
        $actor = $this->records();
        (require database_path('migrations/2026_10_06_200000_create_vehicle_purchase_bills.php'))->up();
        DB::table('vat_types')->whereIn('id', [30, 31])->update(['scheme' => 'qualifying', 'rate' => 23, 'applies_to_vehicles' => true]);
        $settings = app(DealerIntegrationSettings::class);
        $settings->connectXero(1, 'tenant', 'refresh');
        $settings->updateXeroAccountCodes(1, ['used_vehicle_purchases' => '310', 'used_vehicle_sales' => '210']);
        config(['services.xero.client_id' => 'test-client', 'services.xero.client_secret' => 'test-secret']);
        Http::preventStrayRequests();
        Http::fake([
            'https://identity.xero.com/connect/token' => Http::response(['access_token' => 'access', 'refresh_token' => 'rotated']),
            'https://api.xero.com/api.xro/2.0/Contacts' => fn (Request $request) => Http::response(['Contacts' => [[
                ...$request['Contacts'][0], 'ContactID' => '11111111-1111-4111-8111-111111111111',
            ]]]),
            'https://api.xero.com/api.xro/2.0/Accounts' => Http::response(['Accounts' => [
                ['Code' => '210', 'Status' => 'ACTIVE', 'TaxType' => 'OUTPUT23'],
                ['Code' => '310', 'Status' => 'ACTIVE', 'TaxType' => 'INPUT23'],
            ]]),
            'https://api.xero.com/api.xro/2.0/TaxRates' => Http::response(['TaxRates' => [
                ['TaxType' => 'OUTPUT23', 'Status' => 'ACTIVE', 'EffectiveRate' => 23],
                ['TaxType' => 'INPUT23', 'Status' => 'ACTIVE', 'EffectiveRate' => 23],
            ]]),
            'https://api.xero.com/api.xro/2.0/Invoices' => fn (Request $request) => Http::response(['Invoices' => [[
                ...$request['Invoices'][0], 'InvoiceID' => $request['Invoices'][0]['Type'] === 'ACCREC'
                    ? '22222222-2222-4222-8222-222222222222' : '33333333-3333-4333-8333-333333333333',
                'Total' => 12300, 'TotalTax' => 2300,
            ]]]),
        ]);
        $this->actingAs($actor)->post(route('app.vehicles.demo.store', 100), ['sale_date' => '2026-08-25', 'sale_price' => '12300.00', 'vehicle_type_id' => 40, 'vat_type_id' => 31, 'advertise' => true])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');
        $demo = Vehicle::query()->where('id', '!=', 100)->sole();
        self::assertSame('2300.00', $demo->vat);
        self::assertSame('10000.00', $demo->total_cost);
        $bill = VehiclePurchaseBill::query()->sole()->financialDocument;
        self::assertSame('10000.00', $bill->net_total);
        self::assertSame('2300.00', $bill->vat_total);
        self::assertSame(0, $demo->appliedCosts()->count());
        self::assertSame('22222222-2222-4222-8222-222222222222', Sale::query()->sole()->xero_id);
        self::assertSame('33333333-3333-4333-8333-333333333333', $demo->xero_id);
        self::assertSame(['ACCREC', 'ACCPAY'], Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/Invoices'))
            ->map(fn (array $exchange) => $exchange[0]['Invoices'][0]['Type'])->values()->all());
    }

    public function test_demo_failure_after_copying_photos_rolls_back_stock_documents_and_files(): void
    {
        $actor = $this->records();
        DB::table('vat_types')->where('id', 30)->update(['applies_to_vehicles' => true]);
        Storage::fake('local');
        Storage::fake('legacy_uploads');
        Storage::disk('legacy_uploads')->put('sys_dealers/1/cars/100/car.jpg', 'photo');
        DB::table('vehicle_extras')->where('id', 100)->update(['image' => 'car.jpg']);
        $this->actingAs($actor)->post(route('app.vehicles.demo.store', 100), ['sale_date' => '2026-08-25', 'sale_price' => '15000.00', 'vehicle_type_id' => 40, 'vat_type_id' => 31, 'advertise' => false])->assertStatus(500);
        $this->assertDatabaseCount('vehicles', 1);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('financial_documents', 0);
        self::assertSame([], Storage::disk('local')->allFiles());
        self::assertSame('stock', Vehicle::query()->findOrFail(100)->status);
    }

    public function test_demo_rejects_other_dealer_categories_and_rolls_back_when_matching_sales_vat_is_missing(): void
    {
        $actor = $this->records();
        $data = ['sale_date' => '2026-08-25', 'sale_price' => '15000.00', 'vehicle_type_id' => 40, 'vat_type_id' => 31, 'advertise' => true];
        DB::table('vehicle_types')->where('id', 40)->update(['dealer_id' => 2]);
        $this->actingAs($actor)->post(route('app.vehicles.demo.store', 100), $data)->assertSessionHasErrors('vehicle_type_id');
        DB::table('vehicle_types')->where('id', 40)->update(['dealer_id' => 1]);
        DB::table('vat_types')->where('id', 30)->update(['status' => 'inactive']);
        $this->post(route('app.vehicles.demo.store', 100), $data)->assertSessionHasErrors('vat_type_id');
        $this->assertDatabaseCount('vehicles', 1);
        $this->assertDatabaseCount('sales', 0);
        self::assertSame('stock', Vehicle::query()->findOrFail(100)->status);
        $this->post(route('app.vehicles.demo.store', 100), [...$data, 'sale_date' => '2099-01-01'])->assertSessionHasErrors('sale_date');
    }

    private function records(): User
    {
        DB::table('dealers')->insert([
            'id' => 1, 'name' => 'Dealer', 'email' => 'dealer@example.test', 'contact_number' => '1',
        ]);
        DB::table('users')->insert([
            ['id' => 10, 'name' => 'Accounts User', 'email' => 'accounts@example.test', 'password' => 'x', 'status' => 'active', 'permissions' => 'accounts', 'type' => 'accounts', 'dealer_id' => 1],
            ['id' => 11, 'name' => 'Sales Executive', 'email' => 'sales@example.test', 'password' => 'x', 'status' => 'active', 'permissions' => 'sales executive', 'type' => 'sales executive', 'dealer_id' => 1],
            ['id' => 12, 'name' => 'Sales Manager', 'email' => 'manager@example.test', 'password' => 'x', 'status' => 'active', 'permissions' => 'sales manager', 'type' => 'sales manager', 'dealer_id' => 1],
            ['id' => 13, 'name' => 'Administrator', 'email' => 'administrator@example.test', 'password' => 'x', 'status' => 'active', 'permissions' => 'administrator', 'type' => 'sales manager', 'dealer_id' => 1],
        ]);
        DB::table('contacts')->insert([
            'id' => 20, 'kind' => 'person', 'first_name' => 'Jane', 'last_name' => 'Buyer',
            'email' => 'jane@example.test', 'phone_number' => '1', 'status' => 'active',
            'dealer_id' => 1, 'type' => 'customer',
        ]);
        DB::table('vat_types')->insert([
            'id' => 30, 'dealer_id' => 1, 'name' => 'Margin', 'rate' => 0, 'status' => 'active',
            'scheme' => 'margin', 'type' => 'sales',
        ]);
        DB::table('vat_types')->insert([
            'id' => 31, 'dealer_id' => 1, 'name' => 'Purchase Margin', 'rate' => 0, 'status' => 'active',
            'scheme' => 'margin', 'type' => 'purchases', 'parts' => false,
        ]);
        DB::table('vehicle_types')->insert([
            'id' => 40, 'dealer_id' => 1, 'name' => 'Used vehicle', 'type' => 'used vehicle', 'status' => 'active',
        ]);
        DB::table('vehicles')->insert([
            'id' => 100, 'dealer_id' => 1, 'registration' => '251-D-1', 'make_name' => 'Test',
            'model_name' => 'Car', 'status' => 'stock', 'purchase_price' => 12000,
            'sticker_price' => 16000, 'date_bought' => '2026-01-01 00:00:00',
        ]);
        DB::table('vehicle_extras')->insert([
            'id' => 100,
            'first_reg' => '2024-02-14 00:00:00',
        ]);
        DB::table('applied_costs')->insert([
            'dealer_id' => 1, 'vehicle_id' => 100, 'status' => 'active', 'amount' => 100,
            'vat' => 23, 'gross_amount' => 123, 'vat_rate' => 23, 'applied_by' => 'Accounts User',
            'cost_category_key_snapshot' => 'reconditioning',
        ]);

        return User::query()->findOrFail(10);
    }

    private function completeSale(array $overrides = []): Sale
    {
        $manager = User::query()->findOrFail(12);
        $payload = [...$this->payload(), ...$overrides];
        $save = app(SaveVehicleSale::class);
        $sale = $save->handle(
            Vehicle::query()->findOrFail(100),
            [...$payload, 'status' => 'awaiting invoice'],
            $manager,
        );
        $sale = $save->handle(
            $sale->vehicle,
            [...$payload, 'status' => 'awaiting approval'],
            $manager,
            $sale,
        );

        return $save->handle(
            $sale->vehicle,
            [...$payload, 'status' => 'sold'],
            $manager,
            $sale,
        );
    }

    private function payload(): array
    {
        return [
            'customer_id' => 20,
            'salesperson_id' => 11,
            'vat_type_id' => 30,
            'status' => 'awaiting invoice',
            'sale_date' => '2026-08-25',
            'expected_date' => null,
            'retail_price' => '16000.00',
            'discount' => '1000.00',
            'finance_subsidy' => '250.00',
            'odometer' => 50000,
            'odometer_type' => 'km',
            'warranty_expiry' => null,
            'key_terms' => null,
            'payment_partner_id' => null,
            'finance_details' => [],
            'has_trade_in' => false,
            'charges' => [[
                'description' => 'Delivery charge',
                'net_amount' => '100.00',
                'vat_type_id' => null,
                'vat_rate' => '23.00',
            ]],
        ];
    }

    private function tradeInPayload(): array
    {
        return [
            'registration' => '231 D 2000',
            'chassis' => 'TRADEINVIN2000',
            'model_id' => null,
            'make_name' => 'Toyota',
            'model_name' => 'Corolla',
            'trim' => 'Luna',
            'reg_book' => 'RB-2000',
            'date_bought' => '2026-08-20',
            'vat_type_id' => 31,
            'vehicle_type_id' => 40,
            'category_id' => null,
            'purchase_price' => '8000.00',
            'sticker_price' => '10000.00',
            'ready_for_sale' => false,
            'colour' => 'Silver',
            'engine' => '1798',
            'emissions' => '102',
            'body' => 'Hatchback',
            'year' => 231,
            'first_reg' => '2023-02-01',
            'nct_expiry' => '2027-02-01',
            'fuel' => 'Hybrid',
            'odometer' => 42000,
            'odometer_type' => 'km',
            'key_location' => null,
            'key_position' => null,
            'advertise' => false,
            'imported' => false,
            'import_data' => [],
            'owners' => 1,
            'doors' => 5,
            'bhp' => 120,
            'mpg' => 60,
            'seats' => 5,
            'transmission' => 'Automatic',
            'custom_fields' => [],
        ];
    }
}
