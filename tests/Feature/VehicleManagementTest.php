<?php

namespace Tests\Feature;

use App\Integrations\DealerIntegrationSettings;
use App\Models\AppliedCost;
use App\Models\Contact;
use App\Models\Cost;
use App\Models\Dealer;
use App\Models\JobCard;
use App\Models\Lead;
use App\Models\LeadVehicle;
use App\Models\Note;
use App\Models\Sale;
use App\Models\SaleExtra;
use App\Models\SaleFinancial;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleDocument;
use App\Models\VehicleExtra;
use App\Models\VehicleModel;
use App\Models\VehiclePurchaseBill;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class VehicleManagementTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTenantTestSchema();
    }

    public function test_operational_users_can_view_current_stock_but_unapproved_roles_cannot_write(): void
    {
        $dealer = Dealer::factory()->create();

        foreach (['accounts', 'parts advisor', 'sales executive', 'sales manager', 'service manager', 'administrator', 'super admin'] as $accessLevel) {
            $this->actingAs($this->dealerUser($dealer, $accessLevel))
                ->get(route('app.vehicles.index'))
                ->assertOk();
        }

        $this->actingAs($this->dealerUser($dealer, 'technician'))
            ->get(route('app.vehicles.index'))
            ->assertForbidden();

        $this->actingAs($this->dealerUser($dealer, 'technician'))
            ->get(route('app.vehicles.create'))
            ->assertForbidden();
    }

    public function test_current_stock_is_dealer_scoped_and_excludes_sold_archived_and_trade_in_records_by_default(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales executive');
        $stock = $this->vehicle($dealer, ['registration' => '261-D-100', 'status' => 'stock']);
        $awaitingInvoice = $this->vehicle($dealer, ['registration' => '261-D-101', 'status' => 'awaiting invoice']);
        $this->vehicle($dealer, ['registration' => '261-D-102', 'status' => 'sold']);
        $this->vehicle($dealer, ['registration' => '261-D-103', 'status' => 'archived']);
        $this->vehicle($dealer, ['registration' => '261-D-104', 'status' => 'tradein']);
        $this->vehicle($otherDealer, ['registration' => '261-G-999', 'status' => 'stock']);

        $this->actingAs($user)
            ->get(route('app.vehicles.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/Vehicles/Index')
                ->has('vehicles.data', 2)
                ->where('summary.current_stock', 2)
                ->where('summary.in_stock', 1)
                ->where('summary.awaiting_invoice', 1)
                ->where('vehicles.data.0.id', $awaitingInvoice->id)
                ->where('vehicles.data.1.id', $stock->id));
    }

    public function test_authorized_user_can_add_a_vehicle_with_a_serial_stock_number_and_calculated_purchase_vat(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales executive');
        $salesperson = $this->dealerUser($dealer, 'sales manager');
        $supplier = Contact::factory()->forDealer($dealer)->create(['type' => 'supplier', 'status' => 'active']);
        $options = $this->vehicleOptions($dealer);
        $this->vehicle($dealer, ['stock_number' => 410]);

        $response = $this->actingAs($user)->post(route('app.vehicles.store'), $this->payload($supplier, $options, [
            'registration' => ' 261 d 1234 ',
            'chassis' => ' vin 123 456 ',
            'purchase_price' => 1230,
            'salesperson_id' => $salesperson->id,
        ]));

        $vehicle = Vehicle::query()->where('registration', '261 D 1234')->sole();

        $response->assertRedirectToRoute('app.vehicles.show', $vehicle);
        $response->assertSessionMissing('xero_export');
        $this->assertSame($dealer->id, $vehicle->dealer_id);
        $this->assertSame(411, $vehicle->stock_number);
        $this->assertSame('VIN123456', $vehicle->chassis);
        $this->assertSame('stock', $vehicle->status);
        $this->assertDatabaseHas('vehicle_logs', ['vehicle_id' => $vehicle->id, 'field' => 'vehicleStickerPrice', 'event' => 'created', 'new_value' => '27950.00']);
        $this->assertSame($salesperson->id, $vehicle->salesperson_id);
        $this->assertSame('230.00', $vehicle->vat);
        $this->assertDatabaseHas('vehicle_extras', [
            'id' => $vehicle->id,
            'colour' => 'Blue',
            'advertise' => 'yes',
        ]);
    }

    public function test_adding_stock_offers_xero_only_for_an_active_connection_and_sends_once_after_confirmation(): void
    {
        (require database_path('migrations/2026_10_06_200000_create_vehicle_purchase_bills.php'))->up();
        config(['services.xero.client_id' => 'test-client', 'services.xero.client_secret' => 'test-secret']);
        Http::preventStrayRequests();
        Http::fake([
            'https://identity.xero.com/connect/token' => Http::response(['access_token' => 'access', 'refresh_token' => 'rotated']),
            'https://api.xero.com/api.xro/2.0/Accounts' => Http::response(['Accounts' => [['Code' => '310', 'Status' => 'ACTIVE', 'TaxType' => 'INPUT23']]]),
            'https://api.xero.com/api.xro/2.0/TaxRates' => Http::response(['TaxRates' => [
                ['TaxType' => 'INPUT23', 'Status' => 'ACTIVE', 'EffectiveRate' => 23],
                ['TaxType' => 'OUTPUT23', 'Status' => 'ACTIVE', 'EffectiveRate' => 23],
            ]]),
            'https://api.xero.com/api.xro/2.0/Invoices' => function (Request $request) {
                return Http::response(['Invoices' => [[...$request['Invoices'][0],
                    'InvoiceID' => '22222222-2222-4222-8222-222222222222', 'Total' => 1230, 'TotalTax' => 230,
                ]]]);
            },
        ]);
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales executive');
        $supplier = Contact::factory()->forDealer($dealer)->create([
            'type' => 'supplier', 'status' => 'active', 'xero_id' => '11111111-1111-4111-8111-111111111111',
        ]);
        $settings = app(DealerIntegrationSettings::class);
        $settings->connectXero($dealer->id, 'tenant-a', 'refresh-token');
        $settings->updateXeroAccountCodes($dealer->id, ['used_vehicle_purchases' => '310']);
        $payload = $this->payload($supplier, $this->vehicleOptions($dealer), ['purchase_price' => 1230, 'supplier_reference' => 'SUP-123']);

        $this->actingAs($user)->post(route('app.vehicles.store'), $payload)->assertSessionHas('xero_export');
        $vehicle = Vehicle::query()->sole();
        $url = session('xero_export.url');
        $this->assertDatabaseCount('vehicle_purchase_bills', 0);
        Http::assertNothingSent();

        $this->actingAs($this->dealerUser($dealer, 'sales executive'))->postJson($url)->assertForbidden();
        $this->actingAs($user)->postJson($url.'&changed=1')->assertForbidden();
        $settings->connectXero($dealer->id, 'tenant-b', 'refresh-token');
        $this->postJson($url)->assertUnprocessable();
        $settings->disconnectXero($dealer->id);
        $this->postJson($url)->assertUnprocessable();
        Http::assertNothingSent();

        $settings->connectXero($dealer->id, 'tenant-a', 'refresh-token');
        $this->postJson($url)->assertNoContent();
        $this->postJson($url)->assertNoContent();
        self::assertSame('22222222-2222-4222-8222-222222222222', $vehicle->refresh()->xero_id);
        self::assertSame('synced', VehiclePurchaseBill::query()->sole()->financialDocument->xero_sync_status);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/Invoices')
            && $request['Invoices'][0]['Status'] === 'SUBMITTED'
            && $request['Invoices'][0]['InvoiceNumber'] === 'SUP-123'
            && $request['Invoices'][0]['LineItems'][0]['TaxType'] === 'INPUT23');
        Http::assertSentCount(4);
    }

    public function test_supplier_reference_can_be_created_edited_cleared_and_validated(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales manager');
        $supplier = Contact::factory()->forDealer($dealer)->create(['type' => 'supplier', 'status' => 'active']);
        $payload = $this->payload($supplier, $this->vehicleOptions($dealer), ['supplier_reference' => 'SUP-2026/123']);

        $this->actingAs($user)->post(route('app.vehicles.store'), $payload)->assertSessionHasNoErrors();
        $vehicle = Vehicle::query()->sole();
        self::assertSame('SUP-2026/123', $vehicle->supplier_reference);
        $this->get(route('app.vehicles.edit', $vehicle))->assertInertia(fn (Assert $page) => $page
            ->where('vehicle.supplier_reference', 'SUP-2026/123'));
        $this->get(route('app.vehicles.show', $vehicle))->assertInertia(fn (Assert $page) => $page
            ->where('vehicle.purchase.supplier_reference', 'SUP-2026/123'));
        $this->get(route('app.vehicles.index'))->assertInertia(fn (Assert $page) => $page
            ->where('vehicles.data.0.supplier_reference', 'SUP-2026/123'));

        $this->put(route('app.vehicles.update', $vehicle), array_replace($payload, ['supplier_reference' => str_repeat('R', 255)]))
            ->assertSessionHasNoErrors();
        self::assertSame(str_repeat('R', 255), $vehicle->fresh()->supplier_reference);
        $this->put(route('app.vehicles.update', $vehicle), array_replace($payload, ['supplier_reference' => str_repeat('R', 256)]))
            ->assertSessionHasErrors('supplier_reference');
        self::assertSame(str_repeat('R', 255), $vehicle->fresh()->supplier_reference);
        $this->put(route('app.vehicles.update', $vehicle), array_replace($payload, ['supplier_reference' => '']))
            ->assertSessionHasNoErrors();
        self::assertNull($vehicle->fresh()->supplier_reference);
    }

    public function test_registration_and_chassis_must_be_unique_only_within_the_dealers_active_stock_cycle(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales manager');
        $supplier = Contact::factory()->forDealer($dealer)->create(['type' => 'supplier', 'status' => 'active']);
        $options = $this->vehicleOptions($dealer);
        $this->vehicle($dealer, [
            'registration' => '251-D-500',
            'chassis' => 'HISTORICALVIN',
            'status' => 'sold',
        ]);

        $this->actingAs($user)
            ->post(route('app.vehicles.store'), $this->payload($supplier, $options, [
                'registration' => '251-D-500',
                'chassis' => 'HISTORICALVIN',
            ]))
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->post(route('app.vehicles.store'), $this->payload($supplier, $options, [
                'registration' => '251-D-500',
                'chassis' => 'HISTORICALVIN',
            ]))
            ->assertSessionHasErrors(['registration', 'chassis']);
    }

    public function test_vehicle_can_be_created_and_updated_with_optional_fields_left_empty(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales executive');
        $supplier = Contact::factory()->forDealer($dealer)->create(['type' => 'supplier', 'status' => 'active']);
        $options = $this->vehicleOptions($dealer);
        $payload = $this->payload($supplier, $options, [
            'category_id' => null, 'model_id' => null, 'salesperson_id' => null,
            'reg_book' => null, 'sticker_price' => null, 'odometer' => null,
            'key_location' => null, 'key_position' => null, 'import_data' => null,
        ]);

        $this->actingAs($user)->post(route('app.vehicles.store'), $payload)->assertSessionHasNoErrors();
        $vehicle = Vehicle::query()->sole();
        $this->assertDatabaseHas('vehicles', ['id' => $vehicle->id, 'model_id' => 0, 'category_id' => 0,
            'salesperson_id' => null, 'reg_book' => '', 'sticker_price' => 0]);
        $this->assertDatabaseHas('vehicle_extras', ['id' => $vehicle->id, 'odometer' => 0, 'key_location' => 0, 'key_position' => 0]);
        $this->assertSame([], $vehicle->extra->import_data);
        $this->get(route('app.vehicles.edit', $vehicle))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('vehicle.model_id', null)->where('vehicle.category_id', null));

        $this->put(route('app.vehicles.update', $vehicle), $this->payload($supplier, $options))->assertSessionHasNoErrors();
        $this->assertSame($options['categoryId'], $vehicle->fresh()->category_id);
        $this->put(route('app.vehicles.update', $vehicle), $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('vehicles', ['id' => $vehicle->id, 'category_id' => 0, 'model_id' => 0]);
        $this->assertDatabaseHas('vehicle_extras', ['id' => $vehicle->id, 'key_location' => 0, 'key_position' => 0]);
    }

    public function test_vehicle_relationship_options_cannot_cross_dealer_boundaries(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales executive');
        $supplier = Contact::factory()->forDealer($otherDealer)->create(['type' => 'supplier', 'status' => 'active']);
        $salesperson = $this->dealerUser($otherDealer, 'sales executive');
        $options = $this->vehicleOptions($otherDealer);
        $model = VehicleModel::create(['dealer_id' => $otherDealer->id, 'make' => 'AgriCo', 'name' => 'Field 80']);

        $this->actingAs($user)
            ->post(route('app.vehicles.store'), $this->payload($supplier, $options, [
                'salesperson_id' => $salesperson->id,
                'model_id' => $model->id,
            ]))
            ->assertSessionHasErrors([
                'supplier_id',
                'vat_type_id',
                'vehicle_type_id',
                'category_id',
                'salesperson_id',
                'model_id',
                'key_location',
            ]);

        $this->assertDatabaseCount('vehicles', 0);
    }

    public function test_key_position_cannot_be_used_by_two_current_stock_vehicles(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'accounts');
        $supplier = Contact::factory()->forDealer($dealer)->create(['type' => 'supplier', 'status' => 'active']);
        $options = $this->vehicleOptions($dealer);
        $vehicle = $this->vehicle($dealer, ['status' => 'stock']);
        DB::table('vehicle_extras')->insert([
            'id' => $vehicle->id,
            'year' => 261,
            'key_location' => $options['keyboardId'],
            'key_position' => 4,
        ]);

        $this->actingAs($user)
            ->post(route('app.vehicles.store'), $this->payload($supplier, $options, ['key_position' => 4]))
            ->assertSessionHasErrors('key_position');
    }

    public function test_vehicle_details_are_scoped_and_sold_vehicles_are_read_only(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales manager');
        $sold = $this->vehicle($dealer, ['status' => 'sold']);
        $otherVehicle = $this->vehicle($otherDealer);

        $this->actingAs($user)
            ->get(route('app.vehicles.show', $sold))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/Vehicles/Show')
                ->where('vehicle.id', $sold->id)
                ->where('actions.edit_url', null));

        $this->actingAs($user)
            ->get(route('app.vehicles.show', $otherVehicle))
            ->assertNotFound();
        $this->actingAs($user)
            ->put(route('app.vehicles.update', $sold), [])
            ->assertForbidden();
    }

    public function test_vehicle_detail_contains_the_complete_legacy_sections_using_the_canonical_sale(): void
    {
        $dealer = Dealer::factory()->create(['currency' => 'EUR']);
        $accountsUser = $this->dealerUser($dealer, 'accounts');
        $salesperson = $this->dealerUser($dealer, 'sales executive');
        $supplier = Contact::factory()->forDealer($dealer)->create([
            'kind' => 'company',
            'name' => 'H2O Vehicle Supply',
            'type' => 'supplier',
            'status' => 'active',
        ]);
        $customer = Contact::factory()->forDealer($dealer)->create([
            'first_name' => 'Aoife',
            'last_name' => 'Murphy',
            'type' => 'customer',
            'status' => 'active',
        ]);
        $options = $this->vehicleOptions($dealer);
        $tradeIn = $this->vehicle($dealer, [
            'registration' => '221-D-4000',
            'status' => 'tradein',
            'purchase_price' => 4000,
        ]);
        $vehicle = $this->vehicle($dealer, [
            'registration' => '261-D-9876',
            'status' => 'awaiting invoice',
            'stock_number' => 812,
            'reg_book' => 'RB-261-9876',
            'date_bought' => '2026-06-01 00:00:00',
            'supplier_id' => $supplier->id,
            'supplier_name' => 'H2O Vehicle Supply',
            'vat_type_id' => $options['vatTypeId'],
            'type_id' => $options['vehicleTypeId'],
            'category_id' => $options['categoryId'],
            'purchase_price' => 24600,
            'vat' => 4600,
            'sticker_price' => 30000,
            'xero_id' => 'PUR-812',
        ]);
        VehicleExtra::query()->create([
            'id' => $vehicle->id,
            'year' => 261,
            'colour' => 'Midnight Blue',
            'engine' => '1998',
            'body' => 'SUV',
            'first_reg' => '2026-01-15 00:00:00',
            'nct_expiry' => '2030-01-15 00:00:00',
            'fuel' => 'hybrid petrol',
            'odometer' => 12400,
            'odometer_type' => 'km',
            'key_location' => $options['keyboardId'],
            'key_position' => 7,
            'advertise' => 'yes',
            'imported' => 'yes',
            'import_data' => [
                'original registration' => 'UK26 H2O',
                'currency' => 'sterling',
                'price' => '18500',
                'exchange rate' => '0.84',
            ],
            'custom' => [],
            'trade_in' => 'no',
            'key_location_text' => '',
            'price_check' => 'green',
            'last_check' => '2026-08-20',
            'features' => [],
            'exciting_features' => [],
            'emissions' => '118',
            'owners' => '1',
            'doors' => '5',
            'bhp' => '190',
            'mpg' => '52',
            'seats' => '5',
            'road_tax' => '190',
            'tax_class' => 'Private',
            'transmission' => 'Automatic',
            'stocking_balance' => 18000,
        ]);
        DB::table('applied_costs')->insert([
            'dealer_id' => $dealer->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'active',
            'amount' => 500,
            'vat' => 115,
            'gross_amount' => 615,
            'date_applied' => '2026-06-05 00:00:00',
            'applied_by' => $accountsUser->name,
            'vat_rate' => 23,
            'cost_name_snapshot' => 'Preparation',
            'cost_category_key_snapshot' => 'reconditioning',
            'cost_category_snapshot' => 'Reconditioning',
        ]);

        Sale::query()->create([
            'vehicle_id' => $vehicle->id,
            'dealer_id' => $dealer->id,
            'customer_id' => $customer->id,
            'customer_name' => 'Older duplicate',
            'status' => 'awaiting invoice',
            'retail_price' => 28000,
        ]);
        $sale = Sale::query()->create([
            'vehicle_id' => $vehicle->id,
            'dealer_id' => $dealer->id,
            'customer_id' => $customer->id,
            'customer_name' => 'Aoife Murphy',
            'salesperson_id' => $salesperson->id,
            'salesperson_name' => $salesperson->name,
            'status' => 'awaiting invoice',
            'date' => '2026-08-20 00:00:00',
            'expected_date' => '2026-08-25 00:00:00',
            'retail_price' => 30000,
            'discount' => 500,
            'vat' => 500,
            'net_invoice' => 29500,
            'finance_subsidy' => 350,
            'xero_id' => 'INV-0812',
        ]);
        SaleExtra::query()->create([
            'id' => $sale->id,
            'date_recorded' => '2026-08-20 10:30:00',
            'recorded_by' => $accountsUser->name,
            'vat_type_id' => $options['vatTypeId'],
            'vat_scheme' => 'margin',
            'odometer' => '12400',
            'odometer_type' => 'km',
            'warranty_expiry' => '2027-08-20 00:00:00',
            'payment_method' => 'Finance Ireland',
            'trade_in' => 'yes',
            'trade_vehicle_id' => $tradeIn->id,
            'custom_fields' => [],
            'invoiced_method' => [
                'settlement' => '1000',
                'cash deposit' => '2000',
                'repayment' => '350',
                'term' => '48',
            ],
            'deposit_payments' => [
                ['payment' => 750],
                ['payment' => '250.00'],
            ],
            'xero_tracking' => [],
            'company' => 'Dublin',
            'sale_costs' => [],
        ]);
        SaleFinancial::query()->create([
            'sale_id' => $sale->id,
            'dealer_id' => $dealer->id,
            'vat_type_id' => $options['vatTypeId'],
            'currency' => 'EUR',
            'jurisdiction' => 'IE',
            'vat_scheme' => 'margin',
            'sale_vat_rate' => 23,
            'margin_vat_rate' => 23,
            'vehicle_retail_gross' => 30000,
            'invoice_net' => 29500,
            'invoice_vat' => 500,
            'invoice_gross' => 30000,
            'purchase_net' => 20000,
            'purchase_vat' => 4600,
            'purchase_gross' => 24600,
            'total_cost_net' => 26452,
            'total_cost_vat' => 4715,
            'total_cost_gross' => 31167,
            'margin_vat' => 500,
            'accounting_gross_profit' => 5400,
            'accounting_net_profit' => 4390,
            'actual_net_profit' => 3048,
            'finance_subsidy' => 350,
            'profit_including_finance_subsidy' => 3398,
            'calculation_version' => 1,
            'input_hash' => str_repeat('a', 64),
            'calculated_at' => '2026-08-20 11:00:00',
        ]);
        DB::table('sale_charges')->insert([
            'sale_id' => $sale->id,
            'dealer_id' => $dealer->id,
            'vat_type_id' => $options['vatTypeId'],
            'description' => 'Paint protection',
            'net_amount' => 100,
            'vat_rate' => 23,
            'vat_amount' => 23,
            'gross_amount' => 123,
            'sort_order' => 1,
            'status' => 'active',
        ]);
        Sale::query()->create([
            'vehicle_id' => $vehicle->id,
            'dealer_id' => Dealer::factory()->create()->id,
            'customer_name' => 'Cross-dealer import error',
            'status' => 'awaiting invoice',
            'retail_price' => 99999,
        ]);

        $this->actingAs($accountsUser)
            ->get(route('app.vehicles.show', $vehicle))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/Vehicles/Show')
                ->where('vehicle.original_registration', 'UK26 H2O')
                ->where('vehicle.key_location_text', 'Main board, position 7')
                ->where('vehicle.purchase.price_excluding_vat', 20000)
                ->where('vehicle.purchase.cost_excluding_taxes', 20500)
                ->where('vehicle.purchase.cost_including_taxes', 25215)
                ->where('vehicle.accounting.source', 'normalized')
                ->where('vehicle.accounting.vehicle_equity', 13167)
                ->where('vehicle.accounting.actual_net_profit', 3048)
                ->where('vehicle.accounting.profit_including_finance_subsidy', 3398)
                ->where('vehicle.accounting.balance_due', 24000)
                ->where('vehicle.invoice.sale_id', $sale->id)
                ->where('vehicle.invoice.customer.name', 'Aoife Murphy')
                ->where('vehicle.invoice.trade_in_vehicle.registration', '221-D-4000')
                ->where('vehicle.invoice.charges.0.description', 'Paint protection')
                ->where('vehicle.invoice.calculation_source', 'normalized'));

        VehicleExtra::query()->whereKey($vehicle->id)->update(['stocking_balance' => null]);
        $this->get(route('app.vehicles.show', $vehicle))->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('vehicle.accounting.source', 'normalized')
                ->where('vehicle.accounting.vehicle_equity', 31167));
    }

    public function test_vehicle_financial_sections_follow_legacy_role_visibility(): void
    {
        $dealer = Dealer::factory()->create();
        $vehicle = $this->vehicle($dealer, ['status' => 'awaiting invoice', 'purchase_price' => 1230]);
        DB::table('applied_costs')->insert([
            'dealer_id' => $dealer->id, 'vehicle_id' => $vehicle->id, 'status' => 'active',
            'amount' => 500, 'vat' => 115, 'gross_amount' => 615, 'date_applied' => '2026-07-10',
            'cost_name_snapshot' => 'Preparation',
        ]);
        $customer = Contact::factory()->forDealer($dealer)->create([
            'first_name' => 'Visible',
            'last_name' => 'Customer',
        ]);
        Sale::query()->create([
            'vehicle_id' => $vehicle->id,
            'dealer_id' => $dealer->id,
            'customer_id' => $customer->id,
            'customer_name' => 'Visible Customer',
            'status' => 'awaiting invoice',
            'retail_price' => 10000,
        ]);

        $this->actingAs($this->dealerUser($dealer, 'sales executive'))
            ->get(route('app.vehicles.show', $vehicle))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('vehicle.permissions.can_view_purchase_accounting', false)
                ->where('vehicle.permissions.can_view_invoice', true)
                ->missing('vehicle.purchase_price')
                ->missing('vehicle.vat')
                ->missing('vehicle.total_cost')
                ->missing('vehicle.supplier')
                ->has('vehicle.applied_costs', 0)
                ->where('vehicle.purchase', null)
                ->where('vehicle.accounting', null)
                ->where('vehicle.invoice.customer.name', 'Visible Customer'));

        $this->get(route('app.vehicles.index'))->assertInertia(fn (Assert $page): Assert => $page
            ->missing('vehicles.data.0.purchase_price')->missing('vehicles.data.0.vat')
            ->missing('vehicles.data.0.total_cost')->missing('vehicles.data.0.supplier'));
        $this->actingAs($this->dealerUser($dealer, 'sales manager'))->get(route('app.vehicles.index'))
            ->assertInertia(fn (Assert $page): Assert => $page->where('vehicles.data.0.purchase_price', 1230));

        $this->actingAs($this->dealerUser($dealer, 'technician'))
            ->get(route('app.vehicles.show', $vehicle))
            ->assertForbidden();
    }

    public function test_vehicle_detail_exposes_notes_documents_job_cards_and_viewing_leads(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales manager');
        $vehicle = $this->vehicle($dealer);
        $lead = Lead::query()->create([
            'dealer_id' => $dealer->id,
            'first_name' => 'Niamh',
            'last_name' => 'Byrne',
            'mobile_number' => '0871234567',
            'status' => 'open',
        ]);

        Note::query()->create([
            'dealer_id' => $dealer->id,
            'notable_type' => 'vehicle',
            'notable_id' => $vehicle->id,
            'content' => 'Trade-in: Claire Kirwan<br />clairebrucekirwan@gmail.com<br />0876686039<br />',
            'author_user_id' => $user->id,
            'author_name' => $user->name,
            'status' => 'active',
            'created_at' => '2026-08-20 10:00:00',
        ]);
        Note::query()->create([
            'dealer_id' => $dealer->id,
            'notable_type' => 'vehicle',
            'notable_id' => $vehicle->id,
            'content' => 'Removed note',
            'status' => 'deleted',
        ]);
        Note::query()->create([
            'dealer_id' => $dealer->id,
            'notable_type' => 'vehicle',
            'notable_id' => $vehicle->id,
            'content' => " \n",
            'status' => 'active',
        ]);
        Note::query()->create([
            'dealer_id' => $otherDealer->id,
            'notable_type' => 'vehicle',
            'notable_id' => $vehicle->id,
            'content' => 'Cross-dealer note',
            'status' => 'active',
        ]);
        $document = VehicleDocument::query()->create([
            'dealer_id' => $dealer->id,
            'vehicle_id' => $vehicle->id,
            'name' => 'Registration certificate',
            'file' => 'doc_registration.pdf',
            'mime' => 'application/pdf',
            'size' => 1536,
            'created' => '2026-08-20 11:00:00',
            'created_by_id' => $user->id,
        ]);
        VehicleDocument::query()->create([
            'dealer_id' => $otherDealer->id,
            'vehicle_id' => $vehicle->id,
            'name' => 'Cross-dealer document',
            'file' => 'hidden.pdf',
        ]);
        JobCard::query()->create([
            'dealer_id' => $dealer->id,
            'vehicle_id' => $vehicle->id,
            'number' => 4102,
            'date' => '2026-08-19 09:00:00',
            'status' => 'active',
            'total' => 246,
        ]);
        JobCard::query()->create([
            'dealer_id' => $otherDealer->id,
            'vehicle_id' => $vehicle->id,
            'number' => 9999,
            'status' => 'active',
        ]);
        LeadVehicle::query()->create([
            'dealer_id' => $dealer->id,
            'lead_id' => $lead->id,
            'vehicle_id' => $vehicle->id,
            'registration' => $vehicle->registration,
            'make' => $vehicle->make_name,
            'model' => $vehicle->model_name,
            'saved' => '2026-08-18 14:30:00',
            'status' => 'active',
        ]);

        $this->actingAs($user)
            ->get(route('app.vehicles.show', $vehicle))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('vehicle.counts.job_cards', 1)
                ->where('vehicle.counts.documents', 1)
                ->where('vehicle.counts.leads', 1)
                ->where('vehicle.counts.notes', 1)
                ->where('vehicle.job_cards.0.number', 4102)
                ->where('vehicle.notes.0.content', "Trade-in: Claire Kirwan\nclairebrucekirwan@gmail.com\n0876686039")
                ->where('vehicle.notes.0.author', $user->name)
                ->where('vehicle.documents.0.id', $document->id)
                ->where('vehicle.documents.0.name', 'Registration certificate')
                ->where('vehicle.viewed_by_leads.0.name', 'Niamh Byrne')
                ->where('actions.note_store_url', route('app.vehicles.notes.store', $vehicle))
                ->where('actions.document_store_url', route('app.vehicles.documents.store', $vehicle)));
    }

    public function test_authorized_users_can_add_and_remove_vehicle_notes(): void
    {
        $dealer = Dealer::factory()->create();
        $manager = $this->dealerUser($dealer, 'sales manager');
        $technician = $this->dealerUser($dealer, 'technician');
        $vehicle = $this->vehicle($dealer);

        $this->actingAs($manager)
            ->post(route('app.vehicles.notes.store', $vehicle), ['content' => '  Follow up after service.  '])
            ->assertSessionHasNoErrors()
            ->assertRedirectToRoute('app.vehicles.show', $vehicle);

        $note = Note::query()->sole();
        $this->assertSame('Follow up after service.', $note->content);
        $this->assertSame($manager->id, $note->author_user_id);

        $this->actingAs($technician)
            ->post(route('app.vehicles.notes.store', $vehicle), ['content' => 'Not allowed'])
            ->assertForbidden();

        $this->actingAs($manager)
            ->delete(route('app.vehicles.notes.destroy', [$vehicle, $note]))
            ->assertRedirectToRoute('app.vehicles.show', $vehicle);

        $this->assertSame('deleted', $note->fresh()->status);
    }

    public function test_authorized_users_can_upload_download_and_remove_vehicle_documents(): void
    {
        Storage::fake('local');
        Storage::fake('legacy_uploads');

        $dealer = Dealer::factory()->create();
        $manager = $this->dealerUser($dealer, 'sales manager');
        $technician = $this->dealerUser($dealer, 'technician');
        $vehicle = $this->vehicle($dealer);

        $this->actingAs($technician)
            ->post(route('app.vehicles.documents.store', $vehicle), [
                'name' => 'Inspection report',
                'file' => UploadedFile::fake()->create('inspection.pdf', 80, 'application/pdf'),
            ])
            ->assertForbidden();

        $this->actingAs($manager)
            ->post(route('app.vehicles.documents.store', $vehicle), [
                'name' => 'Inspection report',
                'file' => UploadedFile::fake()->create('inspection.pdf', 80, 'application/pdf'),
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirectToRoute('app.vehicles.show', $vehicle);

        $document = VehicleDocument::query()->sole();
        Storage::disk('local')->assertExists($document->file);
        $this->assertSame($manager->id, $document->created_by_id);

        $this->actingAs($manager)
            ->get(route('app.vehicles.documents.download', [$vehicle, $document]))
            ->assertOk()
            ->assertDownload('Inspection report.pdf');

        $storedFile = $document->file;

        $this->actingAs($manager)
            ->delete(route('app.vehicles.documents.destroy', [$vehicle, $document]))
            ->assertRedirectToRoute('app.vehicles.show', $vehicle);

        $this->assertDatabaseMissing('vehicle_documents', ['id' => $document->id]);
        Storage::disk('local')->assertMissing($storedFile);

        $legacyKey = "sys_dealers/{$dealer->id}/vehicles/{$vehicle->id}/legacy_scan.pdf";
        Storage::disk('legacy_uploads')->put($legacyKey, 'legacy document');
        $legacyDocument = VehicleDocument::query()->create([
            'dealer_id' => $dealer->id,
            'vehicle_id' => $vehicle->id,
            'name' => 'Legacy scan',
            'file' => 'legacy_scan.pdf',
        ]);

        $this->actingAs($manager)
            ->get(route('app.vehicles.documents.download', [$vehicle, $legacyDocument]))
            ->assertOk()
            ->assertDownload('Legacy scan.pdf');

        $this->actingAs($manager)
            ->delete(route('app.vehicles.documents.destroy', [$vehicle, $legacyDocument]))
            ->assertRedirectToRoute('app.vehicles.show', $vehicle);

        Storage::disk('legacy_uploads')->assertExists($legacyKey);
    }

    public function test_updating_vehicle_details_preserves_unmanaged_extra_metadata(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales manager');
        $supplier = Contact::factory()->forDealer($dealer)->create(['type' => 'supplier', 'status' => 'active']);
        $options = $this->vehicleOptions($dealer);
        $vehicle = $this->vehicle($dealer, [
            'registration' => '261-D-777',
            'chassis' => 'PRESERVEEXTRADATA',
        ]);
        VehicleExtra::query()->create([
            'id' => $vehicle->id,
            'colour' => 'Blue',
            'engine' => '1798',
            'body' => 'Hatchback',
            'year' => 261,
            'fuel' => 'hybrid petrol',
            'image' => 'vehicles/preserved.jpg',
            'features' => ['heated_seats'],
            'exciting_features' => ['panoramic_roof'],
        ]);

        $this->actingAs($user)
            ->put(route('app.vehicles.update', $vehicle), $this->payload($supplier, $options, [
                'registration' => $vehicle->registration,
                'chassis' => $vehicle->chassis,
                'colour' => 'Red',
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirectToRoute('app.vehicles.show', $vehicle);

        $extra = VehicleExtra::query()->findOrFail($vehicle->id);

        $this->assertSame('Red', $extra->colour);
        $this->assertSame('vehicles/preserved.jpg', $extra->image);
        $this->assertSame(['heated_seats'], $extra->features);
        $this->assertSame(['panoramic_roof'], $extra->exciting_features);
        $this->assertDatabaseHas('vehicle_logs', ['vehicle_id' => $vehicle->id, 'field' => 'vehicleStickerPrice', 'event' => 'updated', 'old_value' => '0.00', 'new_value' => '27950.00']);
    }

    public function test_only_sales_managers_and_administrators_can_archive_stock_vehicles(): void
    {
        $dealer = Dealer::factory()->create();

        foreach (['accounts', 'sales executive'] as $accessLevel) {
            $vehicle = $this->vehicle($dealer);

            $this->actingAs($this->dealerUser($dealer, $accessLevel))
                ->patch(route('app.vehicles.archive', $vehicle), ['reason' => 'Not suitable for sale'])
                ->assertForbidden();

            $this->assertSame('stock', $vehicle->fresh()->status);
        }

        foreach (['sales manager', 'administrator', 'super admin'] as $accessLevel) {
            $vehicle = $this->vehicle($dealer);

            $this->actingAs($this->dealerUser($dealer, $accessLevel))
                ->patch(route('app.vehicles.archive', $vehicle), ['reason' => 'Not suitable for sale'])
                ->assertRedirectToRoute('app.vehicles.show', $vehicle);

            $this->assertSame('archived', $vehicle->fresh()->status);
        }
    }

    public function test_archiving_requires_a_reason_disables_advertising_and_records_an_audit_note(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales manager');
        $vehicle = $this->vehicle($dealer);
        VehicleExtra::query()->create([
            'id' => $vehicle->id,
            'year' => 261,
            'advertise' => 'yes',
        ]);

        $this->actingAs($user)
            ->patch(route('app.vehicles.archive', $vehicle), ['reason' => '   '])
            ->assertSessionHasErrors('reason');

        $this->assertSame('stock', $vehicle->fresh()->status);

        $this->actingAs($user)
            ->patch(route('app.vehicles.archive', $vehicle), ['reason' => 'Vehicle failed commercial review'])
            ->assertSessionHasNoErrors()
            ->assertRedirectToRoute('app.vehicles.show', $vehicle);

        $vehicle->refresh();

        $this->assertSame('archived', $vehicle->status);
        $this->assertTrue($vehicle->archive);
        $this->assertSame('Vehicle failed commercial review', $vehicle->archive_reason);
        $this->assertSame("{$user->name} - {$user->id}", $vehicle->archive_by);
        $this->assertSame('no', VehicleExtra::query()->findOrFail($vehicle->id)->advertise);
        $this->assertDatabaseHas('notes', [
            'dealer_id' => $dealer->id,
            'notable_type' => 'vehicle',
            'notable_id' => $vehicle->id,
            'content' => 'Vehicle failed commercial review',
            'author_user_id' => $user->id,
            'status' => 'active',
        ]);

        $this->actingAs($user)
            ->patch(route('app.vehicles.archive', $vehicle), ['reason' => 'Archive again'])
            ->assertForbidden();
    }

    private function dealerUser(Dealer $dealer, string $accessLevel): User
    {
        return User::factory()->forDealer($dealer)->create([
            'permissions' => $accessLevel,
            'type' => $accessLevel,
        ]);
    }

    private function vehicle(Dealer $dealer, array $overrides = []): Vehicle
    {
        return Vehicle::query()->create(array_replace([
            'dealer_id' => $dealer->id,
            'registration' => fake()->unique()->bothify('25#-D-####'),
            'chassis' => fake()->unique()->bothify('VIN##########'),
            'make_name' => 'Toyota',
            'model_name' => 'Corolla',
            'trim' => 'Luna',
            'status' => 'stock',
            'stock_number' => fake()->unique()->numberBetween(1, 400),
            'date_bought' => now(),
        ], $overrides));
    }

    public function test_vehicle_creation_saves_valid_supplier_invoice_costs_and_rejects_other_dealers_costs(): void
    {
        $dealer = Dealer::factory()->create();
        $actor = $this->dealerUser($dealer, 'accounts');
        $supplier = Contact::factory()->forDealer($dealer)->create(['type' => 'supplier']);
        $options = $this->vehicleOptions($dealer);
        $cost = Cost::query()->create(['dealer_id' => $dealer->id, 'name' => 'Delivery', 'description' => '', 'category' => 'Administration', 'category_key' => 'administration', 'status' => 'active', 'default_amount' => 10, 'vat_rate' => 23]);
        $payload = $this->payload($supplier, $options, ['purchase_costs' => [['cost_id' => $cost->id, 'net_amount' => '10.00']]]);
        $this->actingAs($actor)->post(route('app.vehicles.store'), $payload)->assertSessionHasNoErrors();
        $applied = AppliedCost::query()->sole();
        self::assertTrue($applied->is_supplier_invoice);
        self::assertSame('10.00', $applied->amount);
        self::assertSame('2.30', $applied->vat);
        $cost->update(['dealer_id' => $dealer->id + 1]);
        $this->post(route('app.vehicles.store'), [...$payload, 'registration' => '261-D-SECOND', 'chassis' => 'SECONDVIN'])
            ->assertSessionHasErrors('purchase_costs.0.cost_id');
        self::assertSame(1, Vehicle::query()->count());
    }

    private function vehicleOptions(Dealer $dealer): array
    {
        $modelId = DB::table('models')->insertGetId(['make' => 'Toyota', 'name' => 'Corolla']);
        $vehicleTypeId = DB::table('vehicle_types')->insertGetId([
            'dealer_id' => $dealer->id,
            'type' => 'used vehicle',
            'name' => 'Used vehicle',
            'status' => 'active',
        ]);
        $categoryId = DB::table('categories')->insertGetId([
            'dealer_id' => $dealer->id,
            'name' => 'Retail stock',
            'order' => 1,
        ]);
        $vatTypeId = DB::table('vat_types')->insertGetId([
            'dealer_id' => $dealer->id,
            'name' => 'VAT qualifying',
            'rate' => 23,
            'status' => 'active',
            'type' => 'purchases',
            'parts' => false,
        ]);
        $keyboardId = DB::table('keyboards')->insertGetId([
            'dealer_id' => $dealer->id,
            'name' => 'Main board',
            'positions' => 20,
            'status' => 'active',
        ]);

        return compact('modelId', 'vehicleTypeId', 'categoryId', 'vatTypeId', 'keyboardId');
    }

    private function payload(Contact $supplier, array $options, array $overrides = []): array
    {
        return array_replace_recursive([
            'registration' => '261-D-1234',
            'chassis' => 'VIN123456789',
            'model_id' => $options['modelId'],
            'make_name' => 'Toyota',
            'model_name' => 'Corolla',
            'trim' => 'Luna',
            'reg_book' => 'C123456789',
            'date_bought' => now()->format('Y-m-d'),
            'supplier_id' => $supplier->id,
            'supplier_name' => trim("{$supplier->first_name} {$supplier->last_name}"),
            'vat_type_id' => $options['vatTypeId'],
            'vehicle_type_id' => $options['vehicleTypeId'],
            'category_id' => $options['categoryId'],
            'purchase_price' => 24600,
            'sticker_price' => 27950,
            'ready_for_sale' => false,
            'colour' => 'Blue',
            'engine' => '1798',
            'emissions' => '109',
            'body' => 'Hatchback',
            'year' => 261,
            'first_reg' => '2026-01-10',
            'nct_expiry' => '2030-01-10',
            'fuel' => 'hybrid petrol',
            'odometer' => 1200,
            'odometer_type' => 'km',
            'key_location' => $options['keyboardId'],
            'key_position' => 4,
            'advertise' => true,
            'imported' => false,
            'import_data' => [],
            'owners' => 1,
            'doors' => 5,
            'bhp' => 140,
            'mpg' => 62,
            'seats' => 5,
            'transmission' => 'Automatic',
        ], $overrides);
    }
}
