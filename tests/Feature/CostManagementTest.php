<?php

namespace Tests\Feature;

use App\Costs\CostCategory;
use App\Models\Cost;
use App\Models\Dealer;
use App\Models\User;
use App\Models\VatType;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class CostManagementTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTenantTestSchema();
    }

    public function test_only_accounts_and_dealer_administrators_can_access_costs(): void
    {
        $dealer = Dealer::factory()->create();

        foreach (['accounts', 'administrator', 'super admin'] as $accessLevel) {
            $this->actingAs($this->dealerUser($dealer, $accessLevel))
                ->get(route('app.costs.index'))
                ->assertOk();
        }

        foreach (['sales manager', 'service manager', 'parts advisor'] as $accessLevel) {
            $this->actingAs($this->dealerUser($dealer, $accessLevel))
                ->get(route('app.costs.index'))
                ->assertForbidden();
        }
    }

    public function test_cost_index_is_dealer_scoped_and_filters_category_and_status(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'accounts');

        $matching = $this->cost($dealer, [
            'name' => 'Road tax',
            'category_key' => CostCategory::TaxesAndCharges,
            'category' => CostCategory::TaxesAndCharges->label(),
        ]);
        $this->cost($dealer, [
            'name' => 'Archived road tax',
            'category_key' => CostCategory::TaxesAndCharges,
            'category' => CostCategory::TaxesAndCharges->label(),
            'status' => 'archived',
        ]);
        $this->cost($dealer, ['name' => 'Warranty']);
        $this->cost($otherDealer, [
            'name' => 'Other dealer road tax',
            'category_key' => CostCategory::TaxesAndCharges,
            'category' => CostCategory::TaxesAndCharges->label(),
        ]);

        $this->actingAs($user)
            ->get(route('app.costs.index', [
                'search' => 'road',
                'category' => CostCategory::TaxesAndCharges->value,
                'status' => 'active',
            ]))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/Costs/Index')
                ->has('costs.data', 1)
                ->where('costs.data.0.id', $matching->id)
                ->where('costs.data.0.category', CostCategory::TaxesAndCharges->value)
                ->where('filters.status', 'active'));
    }

    public function test_accounts_user_can_create_and_update_a_cost_with_normalized_rules(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'accounts');
        $purchaseVat = $this->vatType($dealer, 'purchases', [
            CostCategory::TaxesAndCharges->value,
            CostCategory::Administration->value,
        ]);
        $salesVat = $this->vatType($dealer, 'sales', [
            CostCategory::TaxesAndCharges->value,
            CostCategory::Administration->value,
        ]);
        $overheadVat = $this->vatType($dealer, 'overheads', [
            CostCategory::TaxesAndCharges->value,
            CostCategory::Administration->value,
        ]);

        $this->actingAs($user)
            ->post(route('app.costs.store'), [
                'name' => '  Registration fee  ',
                'description' => '  Registration administration  ',
                'category' => CostCategory::TaxesAndCharges->value,
                'default_amount' => '125.50',
                'is_internal_warranty' => true,
                'vat_rate' => '23.00',
                'purchase_vat_type_id' => $purchaseVat->id,
                'sales_vat_type_id' => $salesVat->id,
                'overhead_vat_type_id' => $overheadVat->id,
                'xero_code' => '404',
            ])
            ->assertRedirectToRoute('app.costs.index')
            ->assertSessionHasNoErrors();

        $cost = Cost::query()->sole();

        self::assertSame('Registration fee', $cost->name);
        self::assertSame(CostCategory::TaxesAndCharges, $cost->category_key);
        self::assertSame('Taxes & Charges', $cost->category);
        self::assertTrue($cost->is_internal_warranty);
        self::assertSame('0.00', $cost->vat_rate);
        self::assertSame($purchaseVat->id, $cost->purchase_vat_type_id);
        self::assertSame($salesVat->id, $cost->sales_vat_type_id);
        self::assertSame($overheadVat->id, $cost->overhead_vat_type_id);
        self::assertSame('404', $cost->xero_code);

        $this->actingAs($user)
            ->put(route('app.costs.update', $cost), [
                'name' => 'Administration fee',
                'description' => '',
                'category' => CostCategory::Administration->value,
                'default_amount' => '150.00',
                'is_internal_warranty' => false,
                'vat_rate' => '23.00',
                'purchase_vat_type_id' => $purchaseVat->id,
                'sales_vat_type_id' => $salesVat->id,
                'overhead_vat_type_id' => $overheadVat->id,
                'xero_code' => '999',
            ])
            ->assertRedirectToRoute('app.costs.index')
            ->assertSessionHasNoErrors();

        $cost->refresh();
        self::assertSame(CostCategory::Administration, $cost->category_key);
        self::assertFalse($cost->is_internal_warranty);
        self::assertNull($cost->xero_code);
        self::assertSame('23.00', $cost->vat_rate);
    }

    public function test_costs_can_be_archived_and_restored_without_deleting_history(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'administrator');
        $cost = $this->cost($dealer);

        $this->actingAs($user)
            ->patch(route('app.costs.archive', $cost))
            ->assertRedirect(route('app.costs.index', ['status' => 'archived']));

        self::assertSame('archived', $cost->refresh()->status);

        $this->actingAs($user)
            ->patch(route('app.costs.restore', $cost))
            ->assertRedirectToRoute('app.costs.index');

        self::assertSame('active', $cost->refresh()->status);
    }

    public function test_cost_from_another_dealer_cannot_be_changed(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'administrator');
        $cost = $this->cost($otherDealer);

        $this->actingAs($user)
            ->patch(route('app.costs.archive', $cost))
            ->assertNotFound();

        self::assertSame('active', $cost->refresh()->status);
    }

    public function test_transaction_cost_accepts_its_transaction_vat_default(): void
    {
        $dealer = Dealer::factory()->create();
        $vat = $this->vatType($dealer, 'transactions', ['transactions']);
        $this->actingAs($this->dealerUser($dealer, 'accounts'))->post(route('app.costs.store'), [
            'name' => 'Transaction cost', 'description' => '', 'category' => 'transactions',
            'default_amount' => '100.00', 'vat_rate' => '23.00', 'overhead_vat_type_id' => $vat->id,
            'purchase_vat_type_id' => null, 'sales_vat_type_id' => null, 'xero_code' => '200',
        ])->assertSessionHasNoErrors();
        $cost = Cost::query()->sole();
        self::assertSame(CostCategory::Transactions, $cost->category_key);
        self::assertSame($vat->id, $cost->overhead_vat_type_id);
    }

    private function cost(Dealer $dealer, array $attributes = []): Cost
    {
        return Cost::query()->create([
            'dealer_id' => $dealer->id,
            'name' => 'Standard cost',
            'description' => 'Reusable cost',
            'category' => CostCategory::Warranty->label(),
            'category_key' => CostCategory::Warranty,
            'status' => 'active',
            'default_amount' => '100.00',
            'vat_rate' => '23.00',
            'xero_code' => '200',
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

    private function vatType(Dealer $dealer, string $type, array $categories): VatType
    {
        return VatType::query()->create([
            'dealer_id' => $dealer->id,
            'name' => ucfirst($type).' VAT',
            'rate' => '23.00',
            'status' => 'active',
            'scheme' => 'qualifying',
            'type' => $type,
            'parts' => false,
            'parts_type' => null,
            'cost_categories' => $categories,
            'applies_to_vehicles' => false,
            'include_in_tax_report' => true,
        ]);
    }
}
