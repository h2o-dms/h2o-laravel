<?php

namespace Tests\Feature;

use App\Models\Dealer;
use App\Models\Part;
use App\Models\PartExtra;
use App\Models\User;
use App\Parts\PartInventoryLedger;
use App\Parts\PartMovementType;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class PartManagementTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTenantTestSchema();
    }

    public function test_service_parts_roles_and_administrators_can_access_parts(): void
    {
        $dealer = Dealer::factory()->create();

        foreach (['accounts', 'parts advisor', 'service advisor', 'service manager', 'administrator', 'super admin'] as $accessLevel) {
            $this->actingAs($this->dealerUser($dealer, $accessLevel))
                ->get(route('app.parts.index'))
                ->assertOk();
        }

        foreach (['sales executive', 'sales manager', 'technician'] as $accessLevel) {
            $this->actingAs($this->dealerUser($dealer, $accessLevel))
                ->get(route('app.parts.index'))
                ->assertForbidden();
        }
    }

    public function test_part_index_is_dealer_scoped_and_supports_stock_filters_and_views(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'parts advisor');
        $matching = $this->part($dealer, ['code' => 'FILTER-1', 'stock' => '5.000']);
        $this->part($dealer, ['code' => 'ZERO-1', 'stock' => '0.000']);
        $this->part($otherDealer, ['code' => 'FILTER-OTHER', 'stock' => '9.000']);

        $this->actingAs($user)
            ->get(route('app.parts.index', ['search' => 'FILTER', 'stock' => 'in_stock']))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/Parts/Index')
                ->has('parts.data', 1)
                ->where('parts.data.0.id', $matching->id)
                ->where('parts.data.0.code', 'FILTER-1')
                ->where('list_view.listing_key', 'parts')
                ->where('summary.active_parts', 2));
    }

    public function test_stock_valuation_preserves_the_value_at_each_local_day_end(): void
    {
        config(['h2o.display_timezone' => 'Europe/Dublin']);
        $this->travelTo(CarbonImmutable::parse('2026-07-01 12:00:00', 'UTC'));
        $dealer = Dealer::factory()->create();
        $actor = $this->dealerUser($dealer, 'administrator');
        $part = $this->part($dealer, ['stock' => '2.500']);
        $this->part($dealer, ['stock' => '3.000', 'status' => 'archived']);
        $this->part(Dealer::factory()->create(), ['stock' => '40.000']);
        (require database_path('migrations/2026_11_11_130100_record_initial_part_stock_values.php'))->up();
        $this->actingAs($actor);

        $this->get(route('app.parts.index', ['valuation_date' => '2026-06-30']))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('stock_valuation.available_from', '2026-07-01')->where('stock_valuation.value', null));
        $this->get(route('app.parts.index', ['valuation_date' => '2026-07-01']))
            ->assertInertia(fn (Assert $page): Assert => $page->where('stock_valuation.value', '25.00'));

        $this->travelTo(CarbonImmutable::parse('2026-07-01 22:59:59', 'UTC'));
        $this->put(route('app.parts.update', $part), [
            ...$this->validPartData(), 'code' => $part->code, 'cost_price' => '12.00',
        ])->assertSessionHasNoErrors();

        $this->travelTo(CarbonImmutable::parse('2026-07-01 23:00:00', 'UTC'));
        app(PartInventoryLedger::class)->post(
            $part, PartMovementType::RetailSale, '-0.500', 'valuation-test-sale',
            CarbonImmutable::parse('2026-07-01 12:00:00', 'UTC'),
        );
        $this->travelTo(CarbonImmutable::parse('2026-07-03 12:00:00', 'UTC'));
        $this->patch(route('app.parts.archive', $part))->assertSessionHasNoErrors();
        $this->travelTo(CarbonImmutable::parse('2026-07-04 12:00:00', 'UTC'));
        $this->patch(route('app.parts.restore', $part))->assertSessionHasNoErrors();

        foreach (['2026-07-01' => '30.00', '2026-07-02' => '24.00', '2026-07-03' => '0.00', '2026-07-04' => '24.00'] as $date => $expected) {
            $this->get(route('app.parts.index', ['valuation_date' => $date]))->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('stock_valuation.date', $date)->where('stock_valuation.value', $expected));
        }
        $this->get(route('app.parts.index', ['valuation_date' => '2026-07-05']))->assertSessionHasErrors('valuation_date');
    }

    public function test_part_index_ignores_scalar_legacy_custom_values(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'parts advisor');
        $part = $this->part($dealer, ['code' => 'LEGACY-CUSTOM']);

        DB::table('parts_extras')
            ->where('id', $part->id)
            ->update(['custom' => '0']);

        self::assertSame(0, $part->extra()->firstOrFail()->custom);

        $this->actingAs($user)
            ->get(route('app.parts.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/Parts/Index')
                ->where('parts.data.0.id', $part->id)
                ->where('parts.data.0.custom_fields', []));
    }

    public function test_authorized_user_can_create_a_part_but_cannot_set_stock_directly(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'service manager');

        $this->actingAs($user)
            ->post(route('app.parts.store'), [
                ...$this->validPartData(),
                'code' => '  abc-123  ',
                'stock' => '99.000',
            ])
            ->assertSessionHasNoErrors();

        $part = Part::query()->sole();
        $extra = $part->extra;

        self::assertSame('ABC-123', $part->code);
        self::assertSame('0.000', $part->stock);
        self::assertNotNull($extra);
        self::assertSame('10.00', $extra->cost_price);
        self::assertSame('20.00', $extra->price);
        self::assertSame('24.60', $extra->retail_price);
        self::assertSame([], $extra->custom);
        $this->assertDatabaseCount('part_inventory_movements', 0);
    }

    public function test_active_part_code_must_be_unique_inside_the_same_dealer(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'parts advisor');
        $this->part($dealer, ['code' => 'DUP-1']);
        $this->part($otherDealer, ['code' => 'OTHER-1']);

        $this->actingAs($user)
            ->post(route('app.parts.store'), [
                ...$this->validPartData(),
                'code' => 'dup-1',
            ])
            ->assertSessionHasErrors('code');

        $this->actingAs($user)
            ->post(route('app.parts.store'), [
                ...$this->validPartData(),
                'code' => 'OTHER-1',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('parts', 3);
    }

    public function test_existing_duplicate_code_can_be_saved_but_new_conflicts_are_rejected(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'administrator');
        $part = $this->part($dealer, ['code' => 'DUPLICATE']);
        $this->part($dealer, ['code' => 'DUPLICATE']);
        $this->part($dealer, ['code' => 'OTHER']);
        $this->actingAs($user)->put(route('app.parts.update', $part), [...$this->validPartData(), 'code' => 'duplicate'])->assertSessionHasNoErrors();
        $this->put(route('app.parts.update', $part), [...$this->validPartData(), 'code' => 'OTHER'])->assertSessionHasErrors('code');
        self::assertSame('DUPLICATE', $part->fresh()->code);
    }

    public function test_part_can_be_updated_archived_and_restored_without_changing_stock(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'administrator');
        $part = $this->part($dealer, ['stock' => '7.500']);

        $this->actingAs($user)
            ->put(route('app.parts.update', $part), [
                ...$this->validPartData(),
                'code' => 'UPDATED-1',
                'name' => 'Updated part',
                'price' => '40.00',
            ])
            ->assertRedirectToRoute('app.parts.show', $part)
            ->assertSessionHasNoErrors();

        $part->refresh();
        self::assertSame('UPDATED-1', $part->code);
        self::assertSame('7.500', $part->stock);
        self::assertSame('49.20', $part->extra?->retail_price);

        $this->actingAs($user)
            ->patch(route('app.parts.archive', $part))
            ->assertSessionHasNoErrors();

        self::assertSame('archived', $part->refresh()->status);
        self::assertSame('7.500', $part->stock);

        $this->actingAs($user)
            ->patch(route('app.parts.restore', $part))
            ->assertSessionHasNoErrors();

        self::assertSame('active', $part->refresh()->status);
    }

    public function test_part_from_another_dealer_cannot_be_viewed_or_changed(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'administrator');
        $part = $this->part($otherDealer);

        $this->actingAs($user)->get(route('app.parts.show', $part))->assertNotFound();
        $this->actingAs($user)->patch(route('app.parts.archive', $part))->assertNotFound();

        self::assertSame('active', $part->refresh()->status);
    }

    public function test_only_administrators_can_post_audited_inventory_adjustments(): void
    {
        $dealer = Dealer::factory()->create();
        $part = $this->part($dealer, ['stock' => '3.000']);
        $advisor = $this->dealerUser($dealer, 'parts advisor');
        $administrator = $this->dealerUser($dealer, 'administrator');
        $token = 'da2b488a-39eb-49fe-a125-93618b293cd1';

        $this->actingAs($advisor)
            ->post(route('app.parts.inventory.adjust', $part), [
                'quantity' => '2.000',
                'reason' => 'Physical stock count correction.',
                'idempotency_token' => $token,
            ])
            ->assertForbidden();

        $this->actingAs($administrator)
            ->post(route('app.parts.inventory.adjust', $part), [
                'quantity' => '2.000',
                'reason' => 'Physical stock count correction.',
                'idempotency_token' => $token,
            ])
            ->assertRedirectToRoute('app.parts.show', $part)
            ->assertSessionHasNoErrors();

        self::assertSame('5.000', $part->refresh()->stock);
        $this->assertDatabaseHas('part_inventory_movements', [
            'dealer_id' => $dealer->id,
            'part_id' => $part->id,
            'movement_type' => 'manual_adjustment',
            'quantity' => 2,
            'balance_after' => 5,
            'posted_by_user_id' => $administrator->id,
            'notes' => 'Physical stock count correction.',
        ]);

        $this->actingAs($administrator)
            ->post(route('app.parts.inventory.adjust', $part), [
                'quantity' => '2.000',
                'reason' => 'Physical stock count correction.',
                'idempotency_token' => $token,
            ])
            ->assertSessionHasNoErrors();

        self::assertSame('5.000', $part->refresh()->stock);
        $this->assertDatabaseCount('part_inventory_movements', 1);
    }

    private function part(Dealer $dealer, array $attributes = []): Part
    {
        $part = Part::query()->create([
            'dealer_id' => $dealer->id,
            'status' => 'active',
            'code' => 'PART-1',
            'name' => 'Test part',
            'stock' => '1.000',
            ...$attributes,
        ]);

        PartExtra::query()->create([
            'id' => $part->id,
            'stock' => 0,
            'cost_price' => '10.00',
            'price' => '20.00',
            'retail_vat' => '23.00',
            'service_vat' => '13.50',
            'retail_price' => '24.60',
            'custom' => [],
        ]);

        return $part;
    }

    private function validPartData(): array
    {
        return [
            'code' => 'PART-NEW',
            'name' => 'New part',
            'replacement_code' => 'REP-1',
            'bin_number' => 'A-01',
            'cost_price' => '10.00',
            'price' => '20.00',
            'retail_vat' => '23.00',
            'service_vat' => '13.50',
            'xero_purchase_code' => '200',
            'xero_job_card_sales_code' => '205',
            'xero_counter_sales_code' => '206',
        ];
    }

    private function dealerUser(Dealer $dealer, string $accessLevel): User
    {
        return User::factory()->forDealer($dealer)->create([
            'permissions' => $accessLevel,
            'type' => $accessLevel,
        ]);
    }
}
