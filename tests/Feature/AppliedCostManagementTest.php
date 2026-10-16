<?php

namespace Tests\Feature;

use App\Costs\CostCategory;
use App\Models\AppliedCost;
use App\Models\Cost;
use App\Models\Dealer;
use App\Models\User;
use App\Models\VatType;
use App\Models\Vehicle;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class AppliedCostManagementTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTenantTestSchema();
    }

    public function test_accounts_and_administrators_can_apply_costs_but_service_roles_cannot(): void
    {
        $dealer = Dealer::factory()->create();
        $vehicle = $this->vehicle($dealer);

        foreach (['accounts', 'administrator', 'super admin'] as $accessLevel) {
            $this->actingAs($this->dealerUser($dealer, $accessLevel))
                ->get(route('app.vehicles.costs.create', $vehicle))
                ->assertOk();
        }

        foreach (['sales manager', 'service manager', 'parts advisor'] as $accessLevel) {
            $this->actingAs($this->dealerUser($dealer, $accessLevel))
                ->get(route('app.vehicles.costs.create', $vehicle))
                ->assertForbidden();
        }
    }

    public function test_applying_a_cost_saves_financial_and_catalog_snapshots(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'accounts');
        $vehicle = $this->vehicle($dealer);
        $purchaseVat = $this->vatType($dealer, 'purchases', '13.50');
        $cost = $this->cost($dealer, [
            'name' => 'Valeting',
            'description' => 'Full vehicle valet',
            'default_amount' => '100.00',
            'is_internal_warranty' => true,
            'vat_rate' => '23.00',
            'purchase_vat_type_id' => $purchaseVat->id,
            'xero_code' => '320',
        ]);

        $this->actingAs($user)
            ->post(route('app.vehicles.costs.store', $vehicle), [
                'cost_id' => $cost->id,
                'net_amount' => '125.50',
                'date_applied' => '2026-08-20',
                'description' => 'Valet before display',
            ])
            ->assertRedirectToRoute('app.vehicles.show', $vehicle)
            ->assertSessionHasNoErrors();

        $appliedCost = AppliedCost::query()->sole();

        self::assertSame('125.50', $appliedCost->amount);
        self::assertSame('16.94', $appliedCost->vat);
        self::assertSame('142.44', $appliedCost->gross_amount);
        self::assertSame('13.50', $appliedCost->vat_rate);
        self::assertSame($purchaseVat->id, $appliedCost->vat_type_id);
        self::assertSame('Valeting', $appliedCost->cost_name_snapshot);
        self::assertSame('reconditioning', $appliedCost->cost_category_key_snapshot);
        self::assertSame('Reconditioning', $appliedCost->cost_category_snapshot);
        self::assertTrue($appliedCost->is_internal_warranty_snapshot);
        self::assertSame('Full vehicle valet', $appliedCost->cost_description_snapshot);
        self::assertSame('320', $appliedCost->xero_code_snapshot);
        self::assertSame($user->id, $appliedCost->created_by_user_id);
        self::assertSame($vehicle->id, $appliedCost->vehicle_id);
        self::assertSame($dealer->id, $appliedCost->dealer_id);

        $cost->update([
            'name' => 'Renamed catalog item',
            'is_internal_warranty' => false,
            'vat_rate' => '13.50',
        ]);

        self::assertSame('Valeting', $appliedCost->refresh()->cost_name_snapshot);
        self::assertTrue($appliedCost->is_internal_warranty_snapshot);
        self::assertSame('13.50', $appliedCost->vat_rate);
    }

    public function test_cost_from_another_dealer_cannot_be_applied(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'accounts');
        $vehicle = $this->vehicle($dealer);
        $cost = $this->cost($otherDealer);

        $this->actingAs($user)
            ->post(route('app.vehicles.costs.store', $vehicle), [
                'cost_id' => $cost->id,
                'net_amount' => '100.00',
                'date_applied' => '2026-08-20',
                'description' => '',
            ])
            ->assertSessionHasErrors('cost_id');

        $this->assertDatabaseCount('applied_costs', 0);
    }

    public function test_applied_cost_can_be_updated_and_reversed_with_an_audit_reason(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'administrator');
        $vehicle = $this->vehicle($dealer);
        $cost = $this->cost($dealer);
        $appliedCost = $this->appliedCost($dealer, $vehicle, $cost, $user);

        $this->actingAs($user)
            ->put(route('app.vehicles.costs.update', [$vehicle, $appliedCost]), [
                'cost_id' => $cost->id,
                'net_amount' => '200.00',
                'date_applied' => '2026-08-21',
                'description' => 'Updated amount',
            ])
            ->assertRedirectToRoute('app.vehicles.show', $vehicle)
            ->assertSessionHasNoErrors();

        $appliedCost->refresh();
        self::assertSame('200.00', $appliedCost->amount);
        self::assertSame('46.00', $appliedCost->vat);
        self::assertSame('246.00', $appliedCost->gross_amount);
        self::assertSame($user->id, $appliedCost->updated_by_user_id);

        $this->actingAs($user)
            ->patch(route('app.vehicles.costs.reverse', [$vehicle, $appliedCost]), [
                'reason' => 'Entered against the wrong vehicle',
            ])
            ->assertRedirectToRoute('app.vehicles.show', $vehicle)
            ->assertSessionHasNoErrors();

        $appliedCost->refresh();
        self::assertSame('reversed', $appliedCost->status);
        self::assertSame('Entered against the wrong vehicle', $appliedCost->reversal_reason);
        self::assertSame($user->id, $appliedCost->reversed_by_user_id);
        self::assertNotNull($appliedCost->reversed_at);
        $this->assertDatabaseCount('applied_costs', 1);
    }

    public function test_vehicle_page_exposes_active_cost_snapshots_and_hides_reversed_costs(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales manager');
        $creator = $this->dealerUser($dealer, 'accounts');
        $vehicle = $this->vehicle($dealer);
        $cost = $this->cost($dealer);
        $active = $this->appliedCost($dealer, $vehicle, $cost, $creator);
        $reversed = $this->appliedCost($dealer, $vehicle, $cost, $creator, [
            'status' => 'reversed',
            'cost_name_snapshot' => 'Reversed entry',
        ]);

        $this->actingAs($user)
            ->get(route('app.vehicles.show', $vehicle))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/Vehicles/Show')
                ->has('vehicle.applied_costs', 1)
                ->where('vehicle.applied_costs.0.id', $active->id)
                ->where('vehicle.counts.costs', 1)
                ->where('actions.cost_create_url', null));

        $this->actingAs($this->dealerUser($dealer, 'service manager'))
            ->get(route('app.vehicles.show', $vehicle))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('vehicle.permissions.can_view_purchase_accounting', false)
                ->has('vehicle.applied_costs', 0));

        self::assertNotSame($active->id, $reversed->id);
    }

    /** @param array<string, mixed> $attributes */
    private function cost(Dealer $dealer, array $attributes = []): Cost
    {
        return Cost::query()->create([
            'dealer_id' => $dealer->id,
            'name' => 'Reconditioning cost',
            'description' => 'Reusable cost',
            'category' => CostCategory::Reconditioning->label(),
            'category_key' => CostCategory::Reconditioning,
            'status' => 'active',
            'default_amount' => '100.00',
            'vat_rate' => '23.00',
            'xero_code' => '200',
            ...$attributes,
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function vehicle(Dealer $dealer, array $attributes = []): Vehicle
    {
        return Vehicle::query()->create([
            'dealer_id' => $dealer->id,
            'registration' => '261-D-1234',
            'make_name' => 'Toyota',
            'model_name' => 'Corolla',
            ...$attributes,
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function appliedCost(
        Dealer $dealer,
        Vehicle $vehicle,
        Cost $cost,
        User $user,
        array $attributes = [],
    ): AppliedCost {
        return AppliedCost::query()->create([
            'dealer_id' => $dealer->id,
            'vehicle_id' => $vehicle->id,
            'cost_id' => $cost->id,
            'status' => 'active',
            'amount' => '100.00',
            'vat' => '23.00',
            'gross_amount' => '123.00',
            'date_applied' => '2026-08-20 00:00:00',
            'applied_by' => $user->name,
            'vat_rate' => '23.00',
            'cost_name_snapshot' => $cost->name,
            'cost_category_key_snapshot' => $cost->category_key->value,
            'cost_category_snapshot' => $cost->category,
            'is_internal_warranty_snapshot' => $cost->is_internal_warranty,
            'cost_description_snapshot' => $cost->description,
            'xero_code_snapshot' => $cost->xero_code,
            'created_by_user_id' => $user->id,
            'updated_by_user_id' => $user->id,
            ...$attributes,
        ]);
    }

    private function dealerUser(Dealer $dealer, string $accessLevel): User
    {
        return User::factory()->forDealer($dealer)->create([
            'permissions' => $accessLevel,
            'type' => $accessLevel,
        ]);
    }

    private function vatType(Dealer $dealer, string $type, string $rate): VatType
    {
        return VatType::query()->create([
            'dealer_id' => $dealer->id,
            'name' => ucfirst($type).' VAT '.$rate,
            'rate' => $rate,
            'status' => 'active',
            'scheme' => 'qualifying',
            'type' => $type,
            'parts' => false,
            'parts_type' => null,
            'cost_categories' => [CostCategory::Reconditioning->value],
            'applies_to_vehicles' => false,
            'include_in_tax_report' => true,
        ]);
    }
}
