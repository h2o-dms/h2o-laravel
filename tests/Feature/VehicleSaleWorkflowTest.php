<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Vehicle;
use App\Sales\SaveVehicleSale;
use Illuminate\Support\Facades\DB;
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
        $payload = [...$this->payload(), 'status' => 'sold'];
        $sale = app(SaveVehicleSale::class)->handle(Vehicle::query()->findOrFail(100), $payload, $actor);

        $this->assertNotNull($sale->financial->invoice_locked_at);
        $this->assertFalse($actor->can('update', $sale));
    }

    private function records(): User
    {
        DB::table('dealers')->insert([
            'id' => 1, 'name' => 'Dealer', 'email' => 'dealer@example.test', 'contact_number' => '1',
        ]);
        DB::table('users')->insert([
            ['id' => 10, 'name' => 'Accounts User', 'email' => 'accounts@example.test', 'password' => 'x', 'status' => 'active', 'permissions' => 'accounts', 'type' => 'accounts', 'dealer_id' => 1],
            ['id' => 11, 'name' => 'Sales Executive', 'email' => 'sales@example.test', 'password' => 'x', 'status' => 'active', 'permissions' => 'sales executive', 'type' => 'sales executive', 'dealer_id' => 1],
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
        DB::table('vehicles')->insert([
            'id' => 100, 'dealer_id' => 1, 'registration' => '251-D-1', 'make_name' => 'Test',
            'model_name' => 'Car', 'status' => 'stock', 'purchase_price' => 12000,
            'sticker_price' => 16000, 'date_bought' => '2026-01-01 00:00:00',
        ]);
        DB::table('applied_costs')->insert([
            'dealer_id' => 1, 'vehicle_id' => 100, 'status' => 'active', 'amount' => 100,
            'vat' => 23, 'gross_amount' => 123, 'vat_rate' => 23, 'applied_by' => 'Accounts User',
            'cost_category_key_snapshot' => 'reconditioning',
        ]);

        return User::query()->findOrFail(10);
    }

    /** @return array<string, mixed> */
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
            'trade_vehicle_id' => null,
            'charges' => [[
                'description' => 'Delivery charge',
                'net_amount' => '100.00',
                'vat_type_id' => null,
                'vat_rate' => '23.00',
            ]],
        ];
    }
}
