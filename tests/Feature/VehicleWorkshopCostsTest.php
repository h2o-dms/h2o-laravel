<?php

namespace Tests\Feature;

use App\Models\Dealer;
use App\Models\JobCard;
use App\Models\JobCardWorkCategory;
use App\Models\Report;
use App\Models\User;
use App\Models\VatType;
use App\Models\Vehicle;
use App\Models\VehicleExtra;
use App\Reports\ReportRunner;
use App\Sales\Financials\BuildVehicleSaleFinancialInput;
use App\Sales\Financials\SaleFinancialCalculator;
use App\Vehicles\VehicleWorkshopCosts;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class VehicleWorkshopCostsTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
        Schema::create('job_card_work_categories', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('dealer_id')->nullable();
            $table->string('name');
            $table->string('billing_category')->nullable();
        });
        Schema::table('job_cards', function (Blueprint $table): void {
            $table->unsignedBigInteger('job_card_work_category_id')->nullable();
            $table->date('closure_document_date')->nullable();
            $table->decimal('closure_parts_cost_net', 14, 2)->nullable();
        });
        Schema::table('job_cards_lines', function (Blueprint $table): void {
            $table->decimal('total', 14, 2)->default(0);
            $table->decimal('vat', 5, 2)->default(0);
        });
    }

    public function test_imported_closed_job_card_parts_match_vehicle_39630_totals_on_details_reports_and_sale_preview(): void
    {
        $dealer = Dealer::factory()->create();
        $vehicle = $this->vehicle($dealer);
        VehicleExtra::query()->create(['id' => $vehicle->id, 'stocking_balance' => '25000.00']);
        DB::table('applied_costs')->insert(['dealer_id' => $dealer->id, 'vehicle_id' => $vehicle->id, 'status' => 'active',
            'amount' => '1736.24', 'vat' => '207.73', 'gross_amount' => '1943.97', 'date_applied' => '2026-02-27']);
        foreach ([
            ['Internal Work', [['48.38', '23.00']]],
            ['Internal Work', [['5.00', '13.50'], ['7.50', '13.50'], ['3.04', '13.50'], ['0.47', '13.50'], ['14.05', '13.50'], ['52.33', '13.50'], ['271.86', '23.00']]],
            ['Internal Warranty', [['128.23', '23.00']]],
        ] as [$category, $parts]) {
            $job = $this->job($vehicle, $category);
            foreach ($parts as [$amount, $vat]) {
                $job->jobCardLines()->create(['item_type' => 'part', 'total' => $amount, 'vat' => $vat]);
            }
        }
        $totals = app(VehicleWorkshopCosts::class)->totals($dealer->id, [$vehicle->id])->get($vehicle->id);
        self::assertSame(['net' => '530.86', 'vat' => '114.27', 'gross' => '645.13'], $totals->toArray());
        $user = User::factory()->forDealer($dealer)->create(['type' => 'accounts', 'permissions' => 'accounts']);
        $this->actingAs($user)->get(route('app.vehicles.show', $vehicle))->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('vehicle.purchase.parts_cost_excluding_vat', 530.86)
                ->where('vehicle.purchase.parts_cost_vat', 114.27)
                ->where('vehicle.accounting.vehicle_equity', 10974.1)
                ->where('vehicle.accounting.cost_excluding_taxes', 35652.1)
                ->where('vehicle.accounting.total_cost_including_taxes', 35974.1));
        foreach (['stock', 'stock number'] as $section) {
            $report = Report::query()->create(['dealer_id' => $dealer->id, 'title' => 'Workshop cost', 'created_by' => 'Accounts',
                'section' => $section, 'fields' => ['vehicle_equity'], 'rules' => [], 'share' => []]);
            $result = app(ReportRunner::class)->run($report, from: '2026-01-01', to: '2026-12-31');
            self::assertSame(10974.1, (float) $result['rows']->items()[0]['vehicle_equity']);
            $export = app(ReportRunner::class)->export($report, '2026-01-01', '2026-12-31');
            self::assertSame(10974.1, (float) $export['rows']->first()['vehicle_equity']);
        }
        $vat = VatType::query()->create(['dealer_id' => $dealer->id, 'name' => 'Margin sale', 'type' => 'sales', 'rate' => 0, 'scheme' => 'margin']);
        $input = app(BuildVehicleSaleFinancialInput::class)->preview($vehicle, $vat, Carbon::parse('2026-10-08'), '40000.00', '0.00', '0.00', []);
        self::assertSame($totals->toArray(), $input->partsCost->toArray());
        $calculation = app(SaleFinancialCalculator::class)->calculate($input)->toDatabase();
        self::assertSame('35652.10', $calculation['total_cost_net']);
        self::assertSame('35974.10', $calculation['total_cost_gross']);
    }

    public function test_only_closed_unfunded_job_cards_for_the_same_dealer_and_vehicle_contribute_parts(): void
    {
        $dealer = Dealer::factory()->create();
        $vehicle = $this->vehicle($dealer);
        foreach ([['closed', null, $dealer->id, '10.00'], ['closed', 0, $dealer->id, '20.00'],
            ['active', null, $dealer->id, '100.00'], ['awaiting approval', null, $dealer->id, '100.00'],
            ['closed', 329, $dealer->id, '100.00'], ['closed', null, Dealer::factory()->create()->id, '100.00']] as [$status, $partner, $owner, $amount]) {
            $job = $this->job($vehicle, 'Internal Work');
            $job->update(['status' => $status, 'warranty_partner_id' => $partner, 'dealer_id' => $owner]);
            $job->jobCardLines()->create(['item_type' => 'part', 'total' => $amount, 'vat' => 23]);
            $job->jobCardLines()->create(['item_type' => 'cost', 'total' => 100, 'vat' => 23]);
        }
        $other = $this->vehicle($dealer);
        $this->job($other, 'Internal Work')->jobCardLines()->create(['item_type' => 'part', 'total' => 100, 'vat' => 23]);
        $totals = app(VehicleWorkshopCosts::class)->totals($dealer->id, [$vehicle->id])->get($vehicle->id);
        self::assertSame(['net' => '30.00', 'vat' => '6.90', 'gross' => '36.90'], $totals->toArray());
    }

    public function test_new_internal_closures_use_acquisition_snapshots_once_and_historical_reports_respect_closure_dates(): void
    {
        $dealer = Dealer::factory()->create();
        $vehicle = $this->vehicle($dealer);
        foreach (['Internal Work', 'Internal Warranty', 'Retail Work'] as $name) {
            $job = $this->job($vehicle, $name);
            $job->update(['closure_parts_cost_net' => '12.50', 'closure_document_date' => '2026-10-08']);
            $job->jobCardLines()->create(['item_type' => 'part', 'total' => 100, 'vat' => 23]);
        }
        $service = app(VehicleWorkshopCosts::class);
        self::assertSame(['net' => '25.00', 'vat' => '0.00', 'gross' => '25.00'], $service->totals($dealer->id, [$vehicle->id])->get($vehicle->id)->toArray());
        self::assertTrue($service->totals($dealer->id, [$vehicle->id], '2026-10-07')->isEmpty());
        self::assertSame('25.00', $service->totals($dealer->id, [$vehicle->id], '2026-10-08')->get($vehicle->id)->gross);
    }

    private function vehicle(Dealer $dealer): Vehicle
    {
        return Vehicle::query()->create(['dealer_id' => $dealer->id, 'status' => 'stock', 'registration' => fake()->unique()->bothify('TEST####'),
            'make_name' => 'Ford', 'model_name' => 'Focus', 'purchase_price' => '33385.00', 'date_bought' => '2026-02-27']);
    }

    private function job(Vehicle $vehicle, string $name): JobCard
    {
        $category = JobCardWorkCategory::query()->firstOrCreate(['dealer_id' => $vehicle->dealer_id, 'name' => $name]);

        return JobCard::query()->create(['dealer_id' => $vehicle->dealer_id, 'vehicle_id' => $vehicle->id, 'status' => 'closed',
            'date' => '2026-02-27', 'job_card_work_category_id' => $category->id]);
    }
}
