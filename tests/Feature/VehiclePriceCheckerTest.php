<?php

namespace Tests\Feature;

use App\Models\Dealer;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleExtra;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class VehiclePriceCheckerTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTenantTestSchema();
        Carbon::setTestNow(Carbon::parse('2026-09-14 10:00:00', 'Europe/Dublin'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_current_stock_exposes_price_check_status_days_and_authorized_action(): void
    {
        $dealer = Dealer::factory()->create(['price_check' => 15]);
        $vehicle = $this->vehicle($dealer);
        $this->extra($vehicle, 'green', '2026-09-10');

        $this->actingAs($this->user($dealer, 'accounts'))
            ->get(route('app.vehicles.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('vehicles.data.0.price_checker', 'green')
                ->where('vehicles.data.0.price_checker_days', 11)
                ->where('vehicles.data.0.price_checker_url', route('app.vehicles.price-checker.update', $vehicle)));

        $this->actingAs($this->user($dealer, 'sales executive'))
            ->get(route('app.vehicles.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('vehicles.data.0.price_checker_url', null));
    }

    public function test_accounts_and_sales_managers_can_confirm_a_price_check(): void
    {
        $dealer = Dealer::factory()->create();
        $vehicle = $this->vehicle($dealer);
        $this->extra($vehicle, 'red', '2026-09-01');

        $this->actingAs($this->user($dealer, 'accounts'))
            ->patch(route('app.vehicles.price-checker.update', $vehicle))
            ->assertRedirect()
            ->assertSessionHas('status', 'Vehicle price check confirmed.');

        $extra = VehicleExtra::query()->findOrFail($vehicle->id);
        $this->assertSame('green', $extra->price_check);
        $this->assertSame('2026-09-14', $extra->last_check?->toDateString());

        $this->actingAs($this->user($dealer, 'sales executive'))
            ->patch(route('app.vehicles.price-checker.update', $vehicle))
            ->assertForbidden();
    }

    public function test_price_check_action_is_dealer_scoped(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $vehicle = $this->vehicle($otherDealer);
        $this->extra($vehicle, 'red', '2026-09-01');

        $this->actingAs($this->user($dealer, 'sales manager'))
            ->patch(route('app.vehicles.price-checker.update', $vehicle))
            ->assertNotFound();
    }

    public function test_scheduled_command_marks_only_due_active_dealer_stock_as_red(): void
    {
        $dealer = Dealer::factory()->create(['price_check' => 15]);
        $inactiveDealer = Dealer::factory()->create(['price_check' => 15, 'status' => 'inactive']);

        $due = $this->vehicle($dealer, ['registration' => '261-D-100']);
        $fresh = $this->vehicle($dealer, ['registration' => '261-D-101']);
        $sold = $this->vehicle($dealer, ['registration' => '261-D-102', 'status' => 'sold']);
        $inactive = $this->vehicle($inactiveDealer, ['registration' => '261-D-103']);

        $this->extra($due, 'green', '2026-08-30');
        $this->extra($fresh, 'green', '2026-09-10');
        $this->extra($sold, 'green', '2026-08-01');
        $this->extra($inactive, 'green', '2026-08-01');

        $this->artisan('vehicles:update-price-checker')
            ->expectsOutput('Updated 1 overdue vehicle price check(s).')
            ->assertSuccessful();

        $this->assertDatabaseHas('vehicle_extras', [
            'id' => $due->id,
            'price_check' => 'red',
            'last_check' => '2026-09-14',
        ]);
        $this->assertDatabaseHas('vehicle_extras', ['id' => $fresh->id, 'price_check' => 'green']);
        $this->assertDatabaseHas('vehicle_extras', ['id' => $sold->id, 'price_check' => 'green']);
        $this->assertDatabaseHas('vehicle_extras', ['id' => $inactive->id, 'price_check' => 'green']);
    }

    public function test_vehicle_details_tolerate_blank_legacy_financial_text_values(): void
    {
        $dealer = Dealer::factory()->create();
        $vehicle = $this->vehicle($dealer, ['purchase_price' => '31000.00']);
        $this->extra($vehicle, 'green', '2026-09-10');
        DB::table('applied_costs')->insert([
            'dealer_id' => $dealer->id, 'vehicle_id' => $vehicle->id, 'status' => 'active',
            'amount' => '1044.64', 'vat' => '196.56', 'gross_amount' => '1241.20',
        ]);

        DB::table('vehicle_extras')->where('id', $vehicle->id)->update([
            'stocking_balance' => '',
            'stock_provision' => '',
        ]);

        $this->actingAs($this->user($dealer, 'accounts'))
            ->get(route('app.vehicles.show', $vehicle))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('vehicle.accounting.stocking_balance', null)
                ->where('vehicle.accounting.vehicle_equity', 32241.2));
    }

    public function test_vehicle_equity_uses_zero_for_missing_balances_and_deducts_finance_balances(): void
    {
        $dealer = Dealer::factory()->create();
        $vehicle = $this->vehicle($dealer, ['purchase_price' => '32241.20']);
        $this->actingAs($this->user($dealer, 'accounts'));
        $this->get(route('app.vehicles.show', $vehicle))->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->where('vehicle.accounting.vehicle_equity', 32241.2));
        $extra = $this->extra($vehicle, 'green', '2026-09-10');
        foreach ([[null, 32241.2], [0, 32241.2], [10000, 22241.2], [32241.20, 0], [33000, -758.8]] as [$balance, $expected]) {
            $extra->update(['stocking_balance' => $balance]);
            $this->get(route('app.vehicles.show', $vehicle))->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page->where('vehicle.accounting.vehicle_equity', $expected));
        }
    }

    /** @param array<string, mixed> $overrides */
    private function vehicle(Dealer $dealer, array $overrides = []): Vehicle
    {
        return Vehicle::query()->create(array_replace([
            'dealer_id' => $dealer->id,
            'registration' => fake()->unique()->bothify('26#-D-####'),
            'chassis' => fake()->unique()->bothify('VIN##########'),
            'make_name' => 'Toyota',
            'model_name' => 'Corolla',
            'status' => 'stock',
            'stock_number' => fake()->unique()->numberBetween(1, 1000),
            'date_bought' => '2026-08-01',
        ], $overrides));
    }

    private function extra(Vehicle $vehicle, string $status, ?string $lastCheck): VehicleExtra
    {
        return VehicleExtra::query()->create([
            'id' => $vehicle->id,
            'price_check' => $status,
            'last_check' => $lastCheck,
        ]);
    }

    private function user(Dealer $dealer, string $role): User
    {
        return User::factory()->forDealer($dealer)->create([
            'permissions' => $role,
            'type' => $role,
        ]);
    }
}
