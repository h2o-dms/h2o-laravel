<?php

namespace Tests\Feature;

use App\Models\Dealer;
use App\Models\JobCardWorkCategory;
use App\Models\Target;
use App\Models\User;
use App\Models\VehicleType;
use App\Targets\TargetMetric;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class TargetManagementTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTenantTestSchema();
        $this->createTargetSchema();
    }

    public function test_only_dealer_administrators_can_access_targets(): void
    {
        $dealer = Dealer::factory()->create();

        foreach (['administrator', 'super admin'] as $accessLevel) {
            $this->actingAs($this->dealerUser($dealer, $accessLevel))
                ->get(route('app.targets.index'))
                ->assertOk();
        }

        foreach (['accounts', 'sales manager', 'service manager'] as $accessLevel) {
            $this->actingAs($this->dealerUser($dealer, $accessLevel))
                ->get(route('app.targets.index'))
                ->assertForbidden();
        }
    }

    public function test_target_board_only_exposes_dimensions_from_the_current_dealer(): void
    {
        $dealer = Dealer::factory()->create(['currency' => 'EUR']);
        $otherDealer = Dealer::factory()->create();
        $administrator = $this->dealerUser($dealer, 'administrator');
        $salesperson = $this->dealerUser($dealer, 'sales executive', 'sales executive');
        $this->dealerUser($dealer, 'accounts', 'accounts');
        $otherSalesperson = $this->dealerUser($otherDealer, 'sales executive', 'sales executive');
        $category = $this->vehicleCategory($dealer, 'Retail');
        $otherCategory = $this->vehicleCategory($otherDealer, 'Other dealer category');
        $year = now(config('h2o.display_timezone'))->year;

        Target::query()->create([
            'dealer_id' => $dealer->id,
            'year' => $year,
            'month' => 1,
            'field_id' => TargetMetric::UnitsSold->value,
            'user_id' => null,
            'split_id' => 0,
            'value' => 12,
        ]);
        Target::query()->create([
            'dealer_id' => $otherDealer->id,
            'year' => $year,
            'month' => 1,
            'field_id' => TargetMetric::UnitsSold->value,
            'user_id' => null,
            'split_id' => 0,
            'value' => 99,
        ]);

        $this->actingAs($administrator)
            ->get(route('app.targets.index', [
                'year' => $year,
                'type' => 'sales',
                'field' => TargetMetric::UnitsSold->value,
            ]))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/Targets/Index')
                ->where('years.0', $year + 1)
                ->where('selection.year', $year)
                ->where('field.name', 'Units Sold')
                ->has('dimensions.splits', 1)
                ->where('dimensions.splits.0.id', $category->id)
                ->missing('dimensions.splits.1')
                ->has('dimensions.users', 1)
                ->where('dimensions.users.0.id', $salesperson->id)
                ->missing('dimensions.users.1')
                ->has('values', 1)
                ->where('values.0.value', '12.00'));

        self::assertNotSame($otherCategory->id, $category->id);
        self::assertNotSame($otherSalesperson->id, $salesperson->id);
    }

    public function test_service_target_board_uses_canonical_categories_and_technicians(): void
    {
        $dealer = Dealer::factory()->create();
        $administrator = $this->dealerUser($dealer, 'administrator');
        $technician = $this->dealerUser($dealer, 'service manager', 'technician');
        $this->dealerUser($dealer, 'service manager', 'service advisor');

        JobCardWorkCategory::query()->create([
            'name' => 'Internal Work',
            'status' => 'active',
            'job_status' => 'active',
            'mandatory' => false,
        ]);
        JobCardWorkCategory::query()->create([
            'name' => 'Closed Job Cards',
            'status' => 'active',
            'job_status' => 'closed',
            'mandatory' => false,
        ]);

        $this->actingAs($administrator)
            ->get(route('app.targets.index', [
                'type' => 'service',
                'field' => TargetMetric::HoursSold->value,
            ]))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/Targets/Index')
                ->where('dimensions.split_label', 'Job Card Category')
                ->has('dimensions.splits', 1)
                ->where('dimensions.splits.0.label', 'Internal Work')
                ->has('dimensions.users', 1)
                ->where('dimensions.users.0.id', $technician->id));
    }

    public function test_administrator_can_save_and_update_balanced_target_cells(): void
    {
        $dealer = Dealer::factory()->create();
        $administrator = $this->dealerUser($dealer, 'administrator');
        $salesperson = $this->dealerUser($dealer, 'sales executive', 'sales executive');
        $category = $this->vehicleCategory($dealer, 'Retail');
        $year = now(config('h2o.display_timezone'))->year;

        $payload = [
            'year' => $year,
            'field_id' => TargetMetric::UnitsSold->value,
            'targets' => [
                ['month' => 1, 'user_id' => 0, 'split_id' => 0, 'value' => 10],
                ['month' => 1, 'user_id' => 0, 'split_id' => $category->id, 'value' => 10],
                ['month' => 1, 'user_id' => $salesperson->id, 'split_id' => 0, 'value' => 10],
            ],
        ];

        $this->actingAs($administrator)
            ->put(route('app.targets.update'), $payload)
            ->assertRedirectToRoute('app.targets.index', [
                'year' => $year,
                'type' => 'sales',
                'field' => TargetMetric::UnitsSold->value,
            ])
            ->assertSessionHasNoErrors();

        self::assertSame(3, Target::query()->where('dealer_id', $dealer->id)->count());
        self::assertDatabaseHas('targets', [
            'dealer_id' => $dealer->id,
            'year' => $year,
            'month' => 1,
            'field_id' => TargetMetric::UnitsSold->value,
            'user_id' => null,
            'split_id' => 0,
            'value' => 10,
        ]);

        foreach ($payload['targets'] as &$target) {
            $target['value'] = 14;
        }
        unset($target);

        $this->actingAs($administrator)
            ->put(route('app.targets.update'), $payload)
            ->assertSessionHasNoErrors();

        self::assertSame(3, Target::query()->where('dealer_id', $dealer->id)->count());
        self::assertSame(
            ['14.00'],
            Target::query()->where('dealer_id', $dealer->id)->distinct()->pluck('value')->all(),
        );
    }

    public function test_required_breakdowns_must_match_the_monthly_target(): void
    {
        $dealer = Dealer::factory()->create();
        $administrator = $this->dealerUser($dealer, 'administrator');
        $category = $this->vehicleCategory($dealer, 'Retail');

        $this->actingAs($administrator)
            ->from(route('app.targets.index'))
            ->put(route('app.targets.update'), [
                'year' => now(config('h2o.display_timezone'))->year,
                'field_id' => TargetMetric::UnitsSold->value,
                'targets' => [
                    ['month' => 1, 'user_id' => null, 'split_id' => 0, 'value' => 10],
                    ['month' => 1, 'user_id' => null, 'split_id' => $category->id, 'value' => 8],
                ],
            ])
            ->assertRedirect(route('app.targets.index'))
            ->assertSessionHasErrors('targets');

        self::assertSame(0, Target::query()->count());
    }

    public function test_average_targets_may_use_independent_breakdown_values(): void
    {
        $dealer = Dealer::factory()->create();
        $administrator = $this->dealerUser($dealer, 'administrator');
        $category = $this->vehicleCategory($dealer, 'Retail');

        $this->actingAs($administrator)
            ->put(route('app.targets.update'), [
                'year' => now(config('h2o.display_timezone'))->year,
                'field_id' => TargetMetric::AverageProfit->value,
                'targets' => [
                    ['month' => 1, 'user_id' => null, 'split_id' => 0, 'value' => 1000],
                    ['month' => 1, 'user_id' => null, 'split_id' => $category->id, 'value' => 750],
                ],
            ])
            ->assertSessionHasNoErrors();

        self::assertSame(2, Target::query()->count());
    }

    public function test_target_dimensions_from_another_dealer_are_rejected(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $administrator = $this->dealerUser($dealer, 'administrator');
        $otherCategory = $this->vehicleCategory($otherDealer, 'Other dealer category');

        $this->actingAs($administrator)
            ->put(route('app.targets.update'), [
                'year' => now(config('h2o.display_timezone'))->year,
                'field_id' => TargetMetric::UnitsSold->value,
                'targets' => [
                    ['month' => 1, 'user_id' => null, 'split_id' => $otherCategory->id, 'value' => 5],
                ],
            ])
            ->assertSessionHasErrors('targets.0.split_id');

        self::assertSame(0, Target::query()->count());
    }

    private function createTargetSchema(): void
    {
        Schema::create('job_card_work_categories', function (Blueprint $table): void {
            $table->unsignedBigInteger('dealer_id')->nullable();
            $table->string('billing_category', 50)->nullable();
            $table->id();
            $table->string('name');
            $table->foreignId('legacy_dealer_id')->nullable();
            $table->string('status')->default('active');
            $table->string('job_status')->default('active');
            $table->boolean('mandatory')->default(false);
        });

        Schema::create('target_fields', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 50);
            $table->string('type', 20);
            $table->string('unit', 20);
            $table->string('calculation', 20)->nullable();
            $table->string('status')->default('active');
        });

        Schema::create('targets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->integer('year');
            $table->smallInteger('month');
            $table->foreignId('field_id');
            $table->foreignId('user_id')->nullable();
            $table->integer('split_id');
            $table->decimal('value', 10, 2)->default(0);
            $table->integer('user_dimension_key')->storedAs('COALESCE(user_id, 0)');
            $table->unique(
                ['dealer_id', 'year', 'month', 'field_id', 'user_dimension_key', 'split_id'],
                'targets_dimension_unique',
            );
        });

        DB::table('target_fields')->insert(array_map(
            static fn (TargetMetric $metric): array => [
                'id' => $metric->value,
                'name' => $metric->label(),
                'type' => $metric->type(),
                'unit' => $metric->unit(),
                'calculation' => $metric->calculation(),
                'status' => 'active',
            ],
            TargetMetric::cases(),
        ));
    }

    private function dealerUser(Dealer $dealer, string $accessLevel, ?string $operationalRole = null): User
    {
        return User::factory()->forDealer($dealer)->create([
            'permissions' => $accessLevel,
            'type' => $operationalRole ?? $accessLevel,
        ]);
    }

    private function vehicleCategory(Dealer $dealer, string $name): VehicleType
    {
        return VehicleType::query()->create([
            'dealer_id' => $dealer->id,
            'name' => $name,
            'type' => 'used',
            'status' => 'active',
        ]);
    }
}
