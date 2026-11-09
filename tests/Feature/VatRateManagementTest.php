<?php

namespace Tests\Feature;

use App\Models\Dealer;
use App\Models\User;
use App\Models\VatType;
use App\VatRates\VatRateDefaults;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class VatRateManagementTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTenantTestSchema();
    }

    public function test_only_dealer_administrators_can_access_vat_rate_management(): void
    {
        $dealer = Dealer::factory()->create();

        foreach (['administrator', 'super admin'] as $accessLevel) {
            $this->actingAs($this->dealerUser($dealer, $accessLevel))
                ->get(route('app.vat-rates.index'))
                ->assertOk();
        }

        foreach (['accounts', 'sales manager', 'service manager', 'parts advisor'] as $accessLevel) {
            $this->actingAs($this->dealerUser($dealer, $accessLevel))
                ->get(route('app.vat-rates.index'))
                ->assertForbidden();
        }
    }

    public function test_index_is_dealer_scoped_filterable_and_supports_system_views(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $administrator = $this->dealerUser($dealer, 'administrator');
        $matching = $this->vatRate($dealer, [
            'name' => 'Retail Parts 23%',
            'type' => 'sales',
            'parts' => true,
            'parts_type' => 'retail',
        ]);
        $this->vatRate($dealer, ['name' => 'Vehicle purchases']);
        $this->vatRate($otherDealer, ['name' => 'Other dealer Retail Parts 23%']);

        $this->actingAs($administrator)
            ->get(route('app.vat-rates.index', [
                'search' => 'Retail',
                'type' => 'sales',
                'parts' => 'retail',
            ]))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/VatRates/Index')
                ->has('vat_rates.data', 1)
                ->where('vat_rates.data.0.id', $matching->id)
                ->where('vat_rates.data.0.parts_label', 'Retail')
                ->where('list_view.listing_key', 'vat_rates')
                ->where('summary.active', 2));
    }

    public function test_administrator_can_create_a_normalized_vat_rate(): void
    {
        $dealer = Dealer::factory()->create();
        $administrator = $this->dealerUser($dealer, 'administrator');

        $this->actingAs($administrator)
            ->post(route('app.vat-rates.store'), [
                ...$this->validVatRateData(),
                'name' => '  Margin Vehicle Sales  ',
                'type' => 'sales',
                'scheme' => 'margin',
                'rate' => '23.00',
            ])
            ->assertSessionHasNoErrors();

        $vatRate = VatType::query()->sole();

        self::assertSame($dealer->id, $vatRate->dealer_id);
        self::assertSame('Margin Vehicle Sales', $vatRate->name);
        self::assertSame('0.00', $vatRate->rate);
        self::assertFalse($vatRate->parts);
        self::assertSame(['reconditioning', 'warranty'], $vatRate->cost_categories);
        self::assertTrue($vatRate->applies_to_vehicles);
        self::assertTrue($vatRate->include_in_tax_report);
        self::assertSame($administrator->id, $vatRate->created_by_user_id);
    }

    public function test_invalid_overhead_and_parts_scheme_combinations_are_rejected(): void
    {
        $dealer = Dealer::factory()->create();
        $administrator = $this->dealerUser($dealer, 'administrator');

        foreach (['overheads', 'transactions'] as $type) {
            $this->actingAs($administrator)
                ->post(route('app.vat-rates.store'), [
                    ...$this->validVatRateData(),
                    'type' => $type,
                    'scheme' => 'margin',
                ])
                ->assertSessionHasErrors('scheme');
        }

        $this->actingAs($administrator)
            ->post(route('app.vat-rates.store'), [
                ...$this->validVatRateData(),
                'name' => 'Margin Parts',
                'scheme' => 'margin',
                'parts' => true,
                'parts_type' => 'retail',
            ])
            ->assertSessionHasErrors('parts');
    }

    public function test_used_rate_locks_its_fiscal_core_but_allows_additive_scopes(): void
    {
        $dealer = Dealer::factory()->create();
        $administrator = $this->dealerUser($dealer, 'administrator');
        $vatRate = $this->vatRate($dealer);

        $this->actingAs($administrator)
            ->put(route('app.vat-rates.update', $vatRate), [
                ...$this->validVatRateData(),
                'name' => 'Updated purchase VAT',
                'rate' => '21.00',
            ])
            ->assertSessionHasNoErrors();

        self::assertSame('21.00', $vatRate->refresh()->rate);

        DB::table('sale_charges')->insert(['vat_type_id' => $vatRate->id]);

        $this->actingAs($administrator)
            ->put(route('app.vat-rates.update', $vatRate), [
                ...$this->validVatRateData(),
                'name' => 'Should not change',
            ])
            ->assertSessionHasErrors('rate');

        self::assertSame('Updated purchase VAT', $vatRate->refresh()->name);

        $this->actingAs($administrator)
            ->put(route('app.vat-rates.update', $vatRate), [
                ...$this->validVatRateData(),
                'name' => 'Used purchase VAT',
                'rate' => '21.00',
                'cost_categories' => [
                    'reconditioning',
                    'warranty',
                    'administration',
                ],
            ])
            ->assertSessionHasNoErrors();

        self::assertSame('Used purchase VAT', $vatRate->refresh()->name);
        self::assertSame(
            ['reconditioning', 'warranty', 'administration'],
            $vatRate->cost_categories,
        );
    }

    public function test_replacement_archives_used_rate_and_preserves_historical_reference(): void
    {
        $dealer = Dealer::factory()->create();
        $administrator = $this->dealerUser($dealer, 'administrator');
        $source = $this->vatRate($dealer, [
            'name' => 'Vehicle Sales VAT',
            'type' => 'sales',
            'applies_to_vehicles' => true,
            'cost_categories' => ['reconditioning', 'warranty'],
        ]);
        $chargeId = DB::table('sale_charges')->insertGetId(['vat_type_id' => $source->id]);
        $costId = DB::table('costs')->insertGetId([
            'dealer_id' => $dealer->id,
            'name' => 'Retail preparation',
            'description' => '',
            'category' => 'Reconditioning',
            'category_key' => 'reconditioning',
            'status' => 'active',
            'default_amount' => 100,
            'vat_rate' => 23,
            'sales_vat_type_id' => $source->id,
            'is_internal_warranty' => false,
        ]);

        $this->actingAs($administrator)
            ->post(route('app.vat-rates.store'), [
                ...$this->validVatRateData(),
                'name' => 'Vehicle Sales VAT',
                'type' => 'sales',
                'rate' => '21.00',
                'replacement_of_id' => $source->id,
            ])
            ->assertSessionHasNoErrors();

        $replacement = VatType::query()->whereKeyNot($source->id)->sole();

        self::assertSame('archived', $source->refresh()->status);
        self::assertSame($source->id, $replacement->replacement_of_id);
        self::assertSame('21.00', $replacement->rate);
        self::assertSame($source->id, DB::table('sale_charges')->where('id', $chargeId)->value('vat_type_id'));
        self::assertSame($replacement->id, DB::table('costs')->where('id', $costId)->value('sales_vat_type_id'));

        $this->actingAs($administrator)
            ->patch(route('app.vat-rates.restore', $source))
            ->assertForbidden();

        $this->actingAs($administrator)
            ->get(route('app.vat-rates.replacement', $source))
            ->assertForbidden();
    }

    public function test_rates_can_be_archived_and_restored_but_never_cross_dealer_boundaries(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $administrator = $this->dealerUser($dealer, 'administrator');
        $vatRate = $this->vatRate($dealer);
        $otherVatRate = $this->vatRate($otherDealer, ['name' => 'Other dealer rate']);

        $this->actingAs($administrator)
            ->patch(route('app.vat-rates.archive', $vatRate))
            ->assertSessionHasNoErrors();

        self::assertSame('archived', $vatRate->refresh()->status);
        self::assertSame($administrator->id, $vatRate->archived_by_user_id);

        $this->actingAs($administrator)
            ->patch(route('app.vat-rates.restore', $vatRate))
            ->assertSessionHasNoErrors();

        self::assertSame('active', $vatRate->refresh()->status);

        $this->actingAs($administrator)
            ->patch(route('app.vat-rates.archive', $otherVatRate))
            ->assertNotFound();
    }

    public function test_standard_dealer_configuration_matches_current_legacy_rates(): void
    {
        $dealer = Dealer::factory()->create();
        $administrator = $this->dealerUser($dealer, 'administrator');

        $created = VatRateDefaults::createForDealer($dealer->id, $administrator->id);

        self::assertCount(11, $created);
        self::assertSame(11, VatType::query()->where('dealer_id', $dealer->id)->count());
        self::assertSame(3, VatType::query()->where('dealer_id', $dealer->id)->where('scheme', 'margin')->count());
        self::assertSame(4, VatType::query()->where('dealer_id', $dealer->id)->where('parts', true)->count());

        $ukRate = VatType::query()->where('dealer_id', $dealer->id)->where('name', 'UK zero rated vehicle')->sole();
        self::assertFalse($ukRate->include_in_tax_report);

        $serviceRate = VatType::query()->where('dealer_id', $dealer->id)->where('name', 'VAT Rate Service 23%')->sole();
        self::assertSame(['reconditioning', 'administration', 'taxes_and_charges', 'warranty', 'service_aftersales', 'transactions', 'quote_add_on'], $serviceRate->cost_categories);

        $overheadRate = VatType::query()->where('dealer_id', $dealer->id)->where('name', 'VAT Transactions 13.5%')->sole();
        self::assertSame('transactions', $overheadRate->type);
        self::assertSame(['transactions'], $overheadRate->cost_categories);

        $labourRate = VatType::query()->where('dealer_id', $dealer->id)->where('name', 'New Labour VAT')->sole();
        self::assertSame('13.50', $labourRate->rate);
        self::assertSame(['reconditioning', 'service_aftersales'], $labourRate->cost_categories);
    }

    public function test_non_vehicle_margin_rate_keeps_its_rate_when_edited(): void
    {
        $dealer = Dealer::factory()->create();
        $administrator = $this->dealerUser($dealer, 'administrator');

        $this->actingAs($administrator)->post(route('app.vat-rates.store'), [
            ...$this->validVatRateData(),
            'name' => 'New Labour VAT',
            'scheme' => 'margin',
            'rate' => '13.50',
            'parts' => false,
            'applies_to_vehicles' => false,
        ])->assertSessionHasNoErrors();

        $vatRate = VatType::query()->sole();
        self::assertSame('13.50', $vatRate->rate);

        $this->actingAs($administrator)->put(route('app.vat-rates.update', $vatRate), [
            ...$this->validVatRateData(),
            'name' => 'New Labour VAT',
            'scheme' => 'margin',
            'rate' => '13.50',
            'parts' => false,
            'applies_to_vehicles' => false,
        ])->assertSessionHasNoErrors();

        self::assertSame('13.50', $vatRate->refresh()->rate);
    }

    private function vatRate(Dealer $dealer, array $attributes = []): VatType
    {
        return VatType::query()->create([
            'dealer_id' => $dealer->id,
            'name' => 'VAT Qualifying Purchase',
            'rate' => '23.00',
            'status' => 'active',
            'scheme' => 'qualifying',
            'type' => 'purchases',
            'parts' => false,
            'parts_type' => null,
            'cost_categories' => [],
            'applies_to_vehicles' => false,
            'include_in_tax_report' => true,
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

    private function validVatRateData(): array
    {
        return [
            'name' => 'VAT Qualifying Purchase',
            'type' => 'purchases',
            'scheme' => 'qualifying',
            'rate' => '23.00',
            'parts' => false,
            'parts_type' => '',
            'cost_categories' => ['reconditioning', 'warranty'],
            'applies_to_vehicles' => true,
            'include_in_tax_report' => true,
            'replacement_of_id' => null,
        ];
    }
}
