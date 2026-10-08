<?php

namespace Tests\Feature;

use App\Analytics\DateRange;
use App\Analytics\ProfitLossStatement;
use App\Automations\AutomationCatalog;
use App\Automations\AutomationRunner;
use App\Automations\AutomationTemplateRenderer;
use App\Models\Automation;
use App\Models\AutomationScheduledAction;
use App\Models\Contact;
use App\Models\Cost;
use App\Models\Dealer;
use App\Models\EmailTemplate;
use App\Models\JobCard;
use App\Models\JobCardTemplate;
use App\Models\Report;
use App\Models\User;
use App\Models\Vehicle;
use App\Scheduler\SaveScheduleEntry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class AnalyticsReportingAutomationTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTenantTestSchema();
        $this->createAnalyticsSchema();
    }

    public function test_report_can_be_created_and_run_for_the_current_dealer(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales executive');
        Contact::query()->create([
            'dealer_id' => $dealer->id,
            'kind' => 'person',
            'first_name' => 'Ava',
            'last_name' => 'Murphy',
            'email' => 'ava@example.test',
            'phone_number' => '0710000000',
            'mobile' => '0870000000',
            'status' => 'contact',
            'type' => 'customer',
            'created_date' => '2026-01-10 10:00:00',
        ]);

        $this->actingAs($user)->post(route('app.reports.store'), [
            'title' => 'Active customers',
            'description' => 'Customer contact details.',
            'section' => 'contacts',
            'status' => 'active',
            'fields' => ['first_name', 'last_name', 'email'],
            'rules' => [],
            'share' => [],
        ])->assertSessionHasNoErrors();

        $report = Report::query()->sole();

        $this->actingAs($user)->get(route('app.reports.show', $report))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/Reports/Show')
                ->where('report.title', 'Active customers')
                ->where('result.rows.total', 1)
                ->where('result.rows.data.0.first_name', 'Ava')
                ->where('result.rows.data.0.email', 'ava@example.test'));
    }

    public function test_report_csv_exports_dates_in_the_legacy_day_month_year_format(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales executive');
        Contact::query()->create([
            'dealer_id' => $dealer->id,
            'kind' => 'person',
            'first_name' => 'Ava',
            'last_name' => 'Murphy',
            'email' => 'ava@example.test',
            'phone_number' => '0710000000',
            'status' => 'contact',
            'type' => 'customer',
            'created_date' => '2026-01-10 10:00:00',
        ]);
        $report = Report::query()->create([
            'dealer_id' => $dealer->id,
            'title' => 'Contact dates',
            'section' => 'contacts',
            'created_date' => now('UTC'),
            'created_by' => $user->name,
            'created_by_user_id' => $user->id,
            'status' => 'active',
            'fields' => ['first_name', 'created_date'],
            'rules' => [],
            'share' => [],
        ]);

        $response = $this->actingAs($user)->get(route('app.reports.export', $report));

        $response->assertOk();
        self::assertStringContainsString('10/01/2026', $response->streamedContent());
    }

    public function test_vehicle_equity_reports_treat_blank_balances_as_zero_and_include_vehicle_costs(): void
    {
        $dealer = Dealer::factory()->create();
        $vehicle = Vehicle::query()->create(['dealer_id' => $dealer->id, 'registration' => 'EQUITY42185', 'chassis' => 'EQUITYVIN', 'make_name' => 'Ford', 'model_name' => 'Focus',
            'status' => 'stock', 'stock_number' => 42185, 'date_bought' => '2026-08-01', 'purchase_price' => '31000.00']);
        DB::table('vehicle_extras')->insert(['id' => $vehicle->id]);
        DB::table('applied_costs')->insert(['dealer_id' => $dealer->id, 'vehicle_id' => $vehicle->id, 'status' => 'active',
            'amount' => '1044.64', 'vat' => '196.56', 'gross_amount' => '1241.20', 'date_applied' => '2026-08-01']);
        foreach (['stock', 'stock number'] as $section) {
            $report = Report::query()->create(['dealer_id' => $dealer->id, 'title' => 'Vehicle equity', 'section' => $section,
                'created_by' => 'Test accounts', 'created_date' => now('UTC'),
                'status' => 'active', 'fields' => ['registration', 'vehicle_equity'], 'rules' => [], 'share' => []]);
            foreach ([[null, 32241.2], ['', 32241.2], [0, 32241.2], [10000, 22241.2]] as [$balance, $expected]) {
                DB::table('vehicle_extras')->where('id', $vehicle->id)->update(['stocking_balance' => $balance]);
                $runner = app(\App\Reports\ReportRunner::class);
                $result = $runner->run($report, from: '2026-08-01', to: '2026-08-31');
                self::assertSame($expected, (float) $result['rows']->items()[0]['vehicle_equity']);
                $export = $runner->export($report, '2026-08-01', '2026-08-31');
                self::assertSame($expected, (float) $export['rows']->first()['vehicle_equity']);
            }
        }
    }

    public function test_shared_report_permissions_and_financial_reporting_roles_are_enforced(): void
    {
        $dealer = Dealer::factory()->create();
        $owner = $this->dealerUser($dealer, 'sales executive');
        $shared = $this->dealerUser($dealer, 'service advisor');
        $unshared = $this->dealerUser($dealer, 'sales manager');
        $accounts = $this->dealerUser($dealer, 'accounts');
        $administrator = $this->dealerUser($dealer, 'administrator');
        $report = Report::query()->create([
            'dealer_id' => $dealer->id,
            'title' => 'Shared contacts',
            'section' => 'contacts',
            'created_date' => now('UTC'),
            'created_by' => $owner->name,
            'created_by_user_id' => $owner->id,
            'status' => 'active',
            'fields' => ['first_name'],
            'rules' => [],
            'share' => [$shared->id],
        ]);

        $this->actingAs($shared)->get(route('app.reports.show', $report))->assertOk();
        $this->actingAs($unshared)->get(route('app.reports.show', $report))->assertForbidden();
        $this->actingAs($accounts)->get(route('app.profit-loss.index'))->assertOk();
        $this->actingAs($administrator)->get(route('app.profit-loss.index'))->assertOk();
        $this->actingAs($unshared)->get(route('app.profit-loss.index'))->assertForbidden();
    }

    public function test_profit_loss_csv_download_respects_the_period_dealer_and_financial_permissions(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        foreach ([[$dealer, '2026-02-10', 1000], [$dealer, '2026-03-10', 9000], [$otherDealer, '2026-02-10', 8000]] as [$owner, $date, $amount]) {
            $vehicle = Vehicle::query()->create([
                'dealer_id' => $owner->id, 'registration' => 'CSV-'.$amount, 'chassis' => 'VIN-'.$amount,
                'make_name' => 'Toyota', 'model_name' => 'Corolla', 'trim' => 'Luna', 'status' => 'sold',
                'purchase_price' => 600, 'vat' => 0,
            ]);
            DB::table('sales')->insert([
                'dealer_id' => $owner->id, 'vehicle_id' => $vehicle->id, 'date' => $date.' 12:00:00',
                'status' => 'sold', 'retail_price' => $amount, 'net_invoice' => $amount, 'vat' => 0,
            ]);
        }
        $url = route('app.profit-loss.export', ['from' => '2026-02-01', 'to' => '2026-02-28']);
        $response = $this->actingAs($this->dealerUser($dealer, 'accounts'))->get($url);
        $response->assertOk()->assertDownload('profit-loss-2026-02-01-2026-02-28.csv');
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $csv = $response->streamedContent();
        self::assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $rows = array_map(fn ($line) => str_getcsv($line, ',', '"', ''), explode("\n", trim(substr($csv, 3))));
        self::assertSame(['Section', 'Account', 'Total', 'Sales Department', 'Service Department'], $rows[0]);
        self::assertContains(['Income', 'Vehicle sales', '1000', '1000', '0'], $rows);
        self::assertContains(['Cost of Sales', 'Vehicles sold: acquisition cost', '-600', '-600', '0'], $rows);
        self::assertContains(['Net Profit', 'Total', '400', '400', '0'], $rows);
        $this->actingAs($this->dealerUser($dealer, 'sales executive'))->get($url)->assertForbidden();
    }

    public function test_dashboard_compares_the_previous_period_with_dealer_scoped_sales(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $administrator = $this->dealerUser($dealer, 'administrator');

        foreach ([
            [$dealer->id, '2026-03-05 12:00:00', '261-D-101'],
            [$dealer->id, '2026-03-12 12:00:00', '261-D-102'],
            [$dealer->id, '2026-03-13 12:00:00', '261-D-103'],
            [$dealer->id, '2025-03-12 12:00:00', '251-D-105'],
            [$otherDealer->id, '2026-03-05 12:00:00', '261-D-104'],
        ] as [$dealerId, $date, $registration]) {
            $vehicle = Vehicle::query()->create([
                'dealer_id' => $dealerId,
                'registration' => $registration,
                'make_name' => 'Toyota',
                'model_name' => 'Corolla',
                'status' => 'sold',
            ]);
            DB::table('sales')->insert([
                'dealer_id' => $dealerId,
                'vehicle_id' => $vehicle->id,
                'date' => $date,
                'status' => 'sold',
                'net_invoice' => 10000,
                'net_profit' => 1000,
            ]);
        }

        $this->actingAs($administrator)->get(route('app.dashboard.performance', [
            'from' => '2026-03-10',
            'to' => '2026-03-16',
            'compare' => 'previous_period',
        ]))->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->component('App/Dashboards/Performance')
            ->where('metrics.targets.units_sold.actual', 2)
            ->where('comparison.range.from', '2026-03-03')
            ->where('comparison.range.to', '2026-03-09')
            ->where('comparison.actuals.units_sold', 1));

        $this->actingAs($administrator)->get(route('app.dashboard.performance', [
            'from' => '2026-03-10',
            'to' => '2026-03-16',
            'compare' => 'previous_year',
        ]))->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->component('App/Dashboards/Performance')
            ->where('comparison.range.from', '2025-03-10')
            ->where('comparison.range.to', '2025-03-16')
            ->where('comparison.actuals.units_sold', 1));
    }

    public function test_closed_pipeline_breakdown_uses_work_categories_and_respects_dealer_and_date_filters(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $administrator = $this->dealerUser($dealer, 'administrator');
        $retailId = DB::table('job_card_work_categories')->insertGetId(['name' => 'Retail Work']);
        $warrantyId = DB::table('job_card_work_categories')->insertGetId(['name' => 'Internal Warranty']);
        $pipelineId = DB::table('job_card_pipelines')->insertGetId([
            'dealer_id' => $dealer->id,
            'name' => 'In workshop',
            'job_status' => 'active',
            'status' => 'active',
        ]);
        $serviceCostId = DB::table('costs')->insertGetId([
            'dealer_id' => $dealer->id,
            'category' => 'Service Aftersales',
            'category_key' => 'service_aftersales',
            'name' => 'Labour',
            'description' => '',
            'default_amount' => 0,
            'vat_rate' => 0,
        ]);
        $addJob = function (int $dealerId, int $categoryId, string $date, int $hours, float $labour) use ($pipelineId, $serviceCostId): void {
            $jobId = DB::table('job_cards')->insertGetId([
                'dealer_id' => $dealerId,
                'job_card_pipeline_id' => $pipelineId,
                'job_card_work_category_id' => $categoryId,
                'date' => $date,
                'status' => 'closed',
                'total' => $labour + 20,
            ]);
            DB::table('job_cards_lines')->insert([
                ['job_card_id' => $jobId, 'item_id' => $serviceCostId, 'item_type' => 'cost', 'qty' => $hours, 'total' => $labour, 'net_amount_snapshot' => $labour, 'code' => ''],
                ['job_card_id' => $jobId, 'item_id' => null, 'item_type' => 'part', 'qty' => 1, 'total' => 20, 'net_amount_snapshot' => 20, 'code' => 'Reconditioning'],
            ]);
        };
        $addJob($dealer->id, $retailId, '2026-03-12 12:00:00', 2, 100);
        $addJob($dealer->id, $warrantyId, '2026-03-13 12:00:00', 1, 50);
        $addJob($dealer->id, $retailId, '2026-02-12 12:00:00', 4, 200);
        $addJob($otherDealer->id, $retailId, '2026-03-12 12:00:00', 5, 300);

        $this->actingAs($administrator)->get(route('app.dashboard.performance', [
            'from' => '2026-03-10', 'to' => '2026-03-16',
        ]))->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->where('metrics.service.closed_pipeline.totals.jobs', 2)
            ->where('metrics.service.closed_pipeline.totals.hours', 3)
            ->where('metrics.service.closed_pipeline.rows.0.name', 'Retail Work')
            ->where('metrics.service.closed_pipeline.rows.0.hours_percent', 66.7)
            ->where('metrics.service.closed_pipeline.rows.0.labour', 100)
            ->where('metrics.service.closed_pipeline.rows.0.parts', 20)
            ->where('metrics.service.closed_pipeline.rows.0.reconditioning', 20));

        $this->actingAs($administrator)->get(route('app.dashboard.performance', [
            'from' => '2026-03-10', 'to' => '2026-03-16', 'work_category_id' => $retailId,
        ]))->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->where('metrics.service.closed_pipeline.totals.jobs', 1)
            ->where('metrics.service.closed_pipeline.rows.0.name', 'Retail Work')
            ->where('metrics.service.closed_pipeline.rows.0.hours_percent', 100));
    }

    public function test_warranty_exposure_uses_expired_warranty_cost_history_and_current_live_buckets(): void
    {
        Carbon::setTestNow('2026-09-29 12:00:00');
        try {
            $dealer = Dealer::factory()->create();
            $otherDealer = Dealer::factory()->create();
            $administrator = $this->dealerUser($dealer, 'administrator');
            $addSale = function (int $dealerId, string $registration, string $expiry, bool $warranty = true, string $costStatus = 'active'): void {
                $vehicle = Vehicle::query()->create([
                    'dealer_id' => $dealerId,
                    'registration' => $registration,
                    'make_name' => 'Toyota',
                    'model_name' => 'Corolla',
                    'status' => 'sold',
                ]);
                $saleId = DB::table('sales')->insertGetId([
                    'dealer_id' => $dealerId,
                    'vehicle_id' => $vehicle->id,
                    'date' => '2026-01-01 12:00:00',
                    'status' => 'sold',
                ]);
                DB::table('sales_extras')->insert(['id' => $saleId, 'warranty_expiry' => $expiry]);
                DB::table('applied_costs')->insert([
                    'dealer_id' => $dealerId,
                    'vehicle_id' => $vehicle->id,
                    'status' => $costStatus,
                    'is_internal_warranty_snapshot' => $warranty,
                ]);
            };
            $addSale($dealer->id, '261 D 101', '2026-06-30 12:00:00');
            $addSale($dealer->id, '261 D 102', '2026-08-01 12:00:00');
            $addSale($dealer->id, '261 D 103', '2026-11-01 12:00:00');
            $addSale($dealer->id, '261 D 104', '2027-02-01 12:00:00');
            $addSale($dealer->id, '261 D 105', '2027-05-01 12:00:00');
            $addSale($dealer->id, '261 D 106', '2026-11-01 12:00:00', false);
            $addSale($dealer->id, '261 D 107', '2026-11-01 12:00:00', true, 'deleted');
            $addSale($otherDealer->id, '261 D 108', '2026-11-01 12:00:00');
            $categoryId = DB::table('job_card_work_categories')->insertGetId(['name' => 'Internal Warranty']);
            $jobId = DB::table('job_cards')->insertGetId([
                'dealer_id' => $dealer->id,
                'job_card_work_category_id' => $categoryId,
                'registration' => '261D101',
                'date' => '2026-04-01 12:00:00',
                'status' => 'closed',
                'total' => 100,
            ]);
            DB::table('job_cards_lines')->insert([
                'job_card_id' => $jobId,
                'item_type' => 'cost',
                'qty' => 1,
                'total' => 100,
                'net_amount_snapshot' => 100,
            ]);

            $this->actingAs($administrator)->get(route('app.dashboard.performance', [
                'from' => '2026-09-01', 'to' => '2026-09-30',
            ]))->assertOk()->assertInertia(fn (Assert $page): Assert => $page
                ->where('metrics.sales.warranty_exposure.live_count', 3)
                ->where('metrics.sales.warranty_exposure.expired_count', 2)
                ->where('metrics.sales.warranty_exposure.lifetime_average', 50)
                ->where('metrics.sales.warranty_exposure.total', 150)
                ->where('metrics.sales.warranty_exposure.within_three_months', 50)
                ->where('metrics.sales.warranty_exposure.three_to_six_months', 50)
                ->where('metrics.sales.warranty_exposure.after_six_months', 50));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_administrator_can_create_a_dealer_scoped_stock_automation(): void
    {
        $dealer = Dealer::factory()->create();
        $administrator = $this->dealerUser($dealer, 'administrator');
        $cost = Cost::query()->create([
            'dealer_id' => $dealer->id,
            'category' => 'Preparation',
            'category_key' => 'reconditioning',
            'status' => 'active',
            'name' => 'Valeting',
            'description' => 'Vehicle valet',
            'default_amount' => 100,
            'vat_rate' => 23,
        ]);

        $this->actingAs($administrator)->post(route('app.automations.store'), [
            'title' => 'Prepare high value stock',
            'section' => 'stock',
            'status' => 'active',
            'rules' => [[
                'title' => 'Purchase Price',
                'option' => '>=',
                'value' => '25000',
                'condition' => 'and',
            ]],
            'actions' => [[
                'title' => 'Add Cost',
                'value' => (string) $cost->id,
                'timing' => '',
            ]],
        ])->assertSessionHasNoErrors();

        $automation = Automation::query()->sole();
        self::assertSame($dealer->id, $automation->dealer_id);
        self::assertSame($administrator->id, $automation->created_by_user_id);
        self::assertSame('25000', $automation->rules[0]['value']);
        self::assertSame((string) $cost->id, $automation->actions[0]['value']);
    }

    public function test_stock_automation_creates_a_job_card_with_the_default_pipeline(): void
    {
        $dealer = Dealer::factory()->create();
        $administrator = $this->dealerUser($dealer, 'administrator');
        $pipelineId = DB::table('job_card_pipelines')->insertGetId([
            'dealer_id' => $dealer->id,
            'name' => 'Preparation',
            'status' => 'active',
            'is_default' => true,
        ]);
        DB::table('job_card_work_categories')->insert([
            'name' => 'Internal Work',
            'status' => 'active',
            'job_status' => 'active',
            'mandatory' => true,
        ]);
        $template = JobCardTemplate::query()->create([
            'dealer_id' => $dealer->id,
            'title' => 'Stock preparation',
            'status' => 'active',
            'lines' => '[]',
            'faults' => '[]',
        ]);
        $vehicle = Vehicle::query()->create([
            'dealer_id' => $dealer->id,
            'registration' => '261-D-1000',
            'chassis' => 'TESTVIN1000',
            'make_name' => 'Toyota',
            'model_name' => 'Corolla',
            'status' => 'stock',
            'purchase_price' => 25000,
            'date_bought' => '2026-09-01 10:00:00',
            'created_date' => '2026-09-01 10:00:00',
        ]);
        $vehicle->extra()->create([
            'fuel' => 'Hybrid',
            'odometer' => 100,
            'odometer_type' => 'km',
        ]);
        Automation::query()->create([
            'dealer_id' => $dealer->id,
            'created_by_user_id' => $administrator->id,
            'section' => 'stock',
            'title' => 'Create preparation job',
            'status' => 'active',
            'rules' => [],
            'actions' => [[
                'title' => 'Add Job Card',
                'value' => (string) $template->id,
                'timing' => '',
            ]],
        ]);

        $result = app(AutomationRunner::class)->vehicleCreated($vehicle, $administrator);

        self::assertSame('completed', $result[0]['status']);
        $jobCard = JobCard::query()->sole();
        self::assertSame($pipelineId, $jobCard->job_card_pipeline_id);
        self::assertSame($vehicle->id, $jobCard->vehicle_id);
        self::assertSame('Automation: Create preparation job', $jobCard->created_by);
        self::assertDatabaseHas('job_cards_extras', ['id' => $jobCard->id, 'odometer' => 100]);
    }

    public function test_stock_automation_rolls_back_earlier_actions_when_a_later_action_fails(): void
    {
        $dealer = Dealer::factory()->create();
        $administrator = $this->dealerUser($dealer, 'administrator');
        DB::table('job_card_pipelines')->insert([
            'dealer_id' => $dealer->id,
            'name' => 'Preparation',
            'status' => 'active',
            'is_default' => true,
        ]);
        DB::table('job_card_work_categories')->insert([
            'name' => 'Internal Work',
            'status' => 'active',
            'job_status' => 'active',
            'mandatory' => true,
        ]);
        $template = JobCardTemplate::query()->create([
            'dealer_id' => $dealer->id,
            'title' => 'Stock preparation',
            'status' => 'active',
            'lines' => '[]',
            'faults' => '[]',
        ]);
        $vehicle = Vehicle::query()->create([
            'dealer_id' => $dealer->id,
            'registration' => '261-D-2000',
            'chassis' => 'TESTVIN2000',
            'make_name' => 'Toyota',
            'model_name' => 'Yaris',
            'status' => 'stock',
            'purchase_price' => 18000,
            'date_bought' => '2026-09-01 10:00:00',
            'created_date' => '2026-09-01 10:00:00',
        ]);
        Automation::query()->create([
            'dealer_id' => $dealer->id,
            'created_by_user_id' => $administrator->id,
            'section' => 'stock',
            'title' => 'Invalid legacy sequence',
            'status' => 'active',
            'rules' => [],
            'actions' => [
                ['title' => 'Add Job Card', 'value' => (string) $template->id, 'timing' => ''],
                ['title' => 'Unknown Legacy Action', 'value' => '1', 'timing' => ''],
            ],
        ]);
        Log::spy();

        $result = app(AutomationRunner::class)->vehicleCreated($vehicle, $administrator);

        self::assertSame('failed', $result[0]['status']);
        self::assertDatabaseCount('job_cards', 0);
        self::assertDatabaseHas('automation_runs', ['status' => 'failed']);
    }

    public function test_workshop_booking_automation_sends_only_workshop_templates_and_renders_booking_tokens(): void
    {
        config()->set('h2o.display_timezone', 'Europe/Dublin');

        $dealer = Dealer::factory()->create([
            'contact_number' => '01 555 0100',
            'reply_to_email' => 'workshop@example.test',
        ]);
        $administrator = $this->dealerUser($dealer, 'administrator');
        $technician = $this->dealerUser($dealer, 'technician');
        $contact = Contact::query()->create([
            'dealer_id' => $dealer->id,
            'kind' => 'person',
            'first_name' => 'Ava',
            'last_name' => 'Murphy',
            'email' => 'ava@example.test',
            'phone_number' => '0710000000',
            'status' => 'contact',
            'type' => 'customer',
        ]);
        $workshopTemplate = EmailTemplate::query()->create([
            'dealer_id' => $dealer->id,
            'name' => 'Workshop Booking',
            'subject' => 'Booking [REGISTRATION NUMBER] on [DATE BOOKED IN]',
            'content' => 'Booked at [TIME BOOKED IN]. Sent [DATE] [TIME].',
            'status' => 'active',
        ]);
        EmailTemplate::query()->create([
            'dealer_id' => $dealer->id,
            'name' => 'Lead Quote',
            'subject' => 'Not available to workshop automations',
            'content' => 'Quote',
            'status' => 'active',
        ]);
        $jobCard = JobCard::query()->create([
            'dealer_id' => $dealer->id,
            'contact_id' => $contact->id,
            'date' => '2026-09-22 13:30:00',
            'number' => 145,
            'status' => 'active',
            'contact_name' => 'Ava Murphy',
            'contact_email' => 'ava@example.test',
            'registration' => '261-D-145',
            'vehicle_make' => 'Toyota',
            'vehicle_model' => 'Corolla',
        ]);
        $entry = app(SaveScheduleEntry::class)->handle([
            'job_card_id' => $jobCard->id,
            'technician_id' => $technician->id,
            'start' => '2026-09-22T14:30',
            'length' => 60,
            'status' => 'active',
            'details' => null,
        ], $administrator);
        Carbon::setTestNow(Carbon::parse('2026-09-21 08:00:00', 'UTC'));
        Automation::query()->create([
            'dealer_id' => $dealer->id,
            'created_by_user_id' => $administrator->id,
            'section' => 'workshop scheduler',
            'title' => 'Workshop booking confirmation',
            'status' => 'active',
            'rules' => [],
            'actions' => [[
                'title' => 'Send Email',
                'value' => (string) $workshopTemplate->id,
                'timing' => 'immediately',
            ]],
        ]);

        $catalogTemplates = collect(app(AutomationCatalog::class)->actions('workshop scheduler', $dealer->id)[0]['values']);
        self::assertSame([(string) $workshopTemplate->id], $catalogTemplates->pluck('value')->all());

        $result = app(AutomationRunner::class)->scheduleSaved($entry, $administrator, 'schedule.created');

        self::assertSame('completed', $result[0]['status']);
        $scheduled = AutomationScheduledAction::query()->sole();
        self::assertSame(
            now('UTC')->format('Y-m-d H:i:s'),
            (string) DB::table('automation_scheduled_actions')->where('id', $scheduled->id)->value('due_at'),
        );

        $rendered = app(AutomationTemplateRenderer::class)->render($workshopTemplate, $jobCard, $entry);
        self::assertSame('Booking 261-D-145 on 22/09/2026', $rendered['subject']);
        self::assertSame('Booked at 14:30. Sent 21/09/2026 09:00.', $rendered['content']);
        self::assertSame('workshop@example.test', $rendered['reply_to']);
    }

    public function test_profit_and_loss_applies_job_card_credits_to_the_original_line_type(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'service manager');
        $categoryId = DB::table('job_card_work_categories')->insertGetId([
            'name' => 'Retail Work',
            'status' => 'active',
            'job_status' => 'closed',
            'mandatory' => false,
        ]);
        $jobCardId = DB::table('job_cards')->insertGetId([
            'dealer_id' => $dealer->id,
            'contact_id' => 1,
            'date' => '2026-02-01 10:00:00',
            'closure_document_date' => '2026-02-10',
            'job_card_work_category_id' => $categoryId,
            'number' => 10,
            'status' => 'closed',
        ]);
        $labourLineId = DB::table('job_cards_lines')->insertGetId([
            'job_card_id' => $jobCardId,
            'item_type' => 'cost',
            'qty' => 1,
            'total' => 100,
            'net_amount_snapshot' => 100,
            'description' => 'Labour',
        ]);
        $partLineId = DB::table('job_cards_lines')->insertGetId([
            'job_card_id' => $jobCardId,
            'item_type' => 'part',
            'qty' => 2,
            'total' => 100,
            'net_amount_snapshot' => 100,
            'unit_cost_net_snapshot' => 20,
            'description' => 'Parts',
        ]);
        $creditId = DB::table('job_card_credit_notes')->insertGetId([
            'dealer_id' => $dealer->id,
            'job_card_id' => $jobCardId,
            'number' => 1,
            'document_date' => '2026-02-15',
            'reason' => 'Partial correction',
            'net_total' => 65,
            'vat_total' => 0,
            'gross_total' => 65,
            'posted_at' => '2026-02-15 12:00:00',
            'posted_by_user_id' => $user->id,
        ]);
        DB::table('job_card_credit_note_lines')->insert([
            [
                'job_card_credit_note_id' => $creditId,
                'job_card_line_id' => $labourLineId,
                'quantity' => 0.25,
                'net_amount' => 25,
                'vat_amount' => 0,
                'gross_amount' => 25,
                'return_to_stock' => false,
            ],
            [
                'job_card_credit_note_id' => $creditId,
                'job_card_line_id' => $partLineId,
                'quantity' => 1,
                'net_amount' => 40,
                'vat_amount' => 0,
                'gross_amount' => 40,
                'return_to_stock' => true,
            ],
        ]);

        $statement = app(ProfitLossStatement::class)->build(
            $dealer->id,
            DateRange::make('2026-02-01', '2026-02-28'),
        );
        $income = collect($statement['sections'])->firstWhere('key', 'income')['rows'];
        $costs = collect($statement['sections'])->firstWhere('key', 'cost_of_sales')['rows'];

        self::assertSame(75.0, (float) collect($income)->firstWhere('label', 'Workshop labour')['total']);
        self::assertSame(60.0, (float) collect($income)->firstWhere('label', 'Workshop parts')['total']);
        self::assertSame(-20.0, (float) collect($costs)->firstWhere('label', 'Workshop parts at acquisition cost')['total']);
    }

    private function createAnalyticsSchema(): void
    {
        Schema::create('job_card_work_categories', function (Blueprint $table): void {
            $table->unsignedBigInteger('dealer_id')->nullable();
            $table->string('billing_category', 50)->nullable();
            $table->id();
            $table->string('name');
            $table->string('status')->default('active');
            $table->string('job_status')->default('active');
            $table->boolean('mandatory')->default(false);
        });
        Schema::table('job_cards', function (Blueprint $table): void {
            $table->foreignId('job_card_work_category_id')->nullable();
            $table->date('closure_document_date')->nullable();
            $table->decimal('closure_net_total', 14, 2)->nullable();
            $table->decimal('closure_vat_total', 14, 2)->nullable();
            $table->decimal('closure_parts_cost_net', 14, 2)->nullable();
            $table->integer('legacy_type_id')->nullable();
            $table->string('vehicle_make')->nullable();
            $table->string('vehicle_trim')->nullable();
            $table->string('vehicle_model')->nullable();
            $table->string('vehicle_vin')->nullable();
            $table->string('vehicle_engine')->nullable();
            $table->string('vehicle_fuel')->nullable();
            $table->string('contact_email')->nullable();
            $table->date('date_first_reg')->nullable();
        });
        Schema::table('job_cards_lines', function (Blueprint $table): void {
            $table->string('description')->nullable();
            $table->string('additional_description')->nullable();
            $table->decimal('price', 14, 2)->default(0);
            $table->decimal('vat', 5, 2)->default(0);
            $table->decimal('discount', 5, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->string('code')->default('');
            $table->boolean('processed')->default(false);
            $table->integer('order')->default(0);
            $table->decimal('net_amount_snapshot', 14, 2)->nullable();
            $table->decimal('vat_amount_snapshot', 14, 2)->nullable();
            $table->decimal('unit_cost_net_snapshot', 14, 2)->nullable();
        });
        Schema::create('job_cards_extras', function (Blueprint $table): void {
            $table->foreignId('id')->primary();
            $table->foreignId('technician_id')->default(0);
            $table->integer('odometer')->nullable();
            $table->string('odometer_type')->nullable();
            $table->text('instructions')->nullable();
            $table->text('files')->default('[]');
        });
        Schema::create('job_cards_faults', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_card_id');
            $table->text('description');
        });
        Schema::create('job_cards_vehicle_details', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_card_id');
            foreach (['mileage', 'odometer_type', 'tyre_size', 'lf', 'rf', 'lr', 'rr', 'spare', 'nut_location', 'fb', 'rb', 'oil_type', 'oil_amount', 'gear_oil', 'coolant_amount', 'ad_blue_amount'] as $column) {
                $table->string($column)->nullable();
            }
        });
        Schema::create('schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->foreignId('job_id');
            $table->foreignId('user_id');
            $table->foreignId('completed_by_id')->nullable();
            $table->timestamp('start');
            $table->timestamp('created_date')->nullable();
            $table->integer('length');
            $table->string('status')->default('active');
            $table->string('details')->nullable();
        });
        Schema::create('schedule_time_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id');
            $table->foreignId('job_card_id')->nullable();
            $table->dateTime('start');
            $table->dateTime('end')->nullable();
        });
        Schema::create('target_hours', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->foreignId('user_id');
            $table->dateTime('start');
            $table->dateTime('end');
            $table->string('type');
        });
        Schema::create('targets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->integer('year');
            $table->smallInteger('month');
            $table->foreignId('field_id');
            $table->foreignId('user_id')->nullable();
            $table->integer('split_id')->default(0);
            $table->decimal('value', 10, 2)->default(0);
        });
        Schema::create('job_cards_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_card_id');
            $table->foreignId('dealer_id');
            $table->string('user')->nullable();
            $table->string('event');
            $table->timestamp('date');
            $table->text('new_data')->nullable();
            $table->text('updated_data')->nullable();
        });
    }

    private function dealerUser(Dealer $dealer, string $accessLevel): User
    {
        return User::factory()->forDealer($dealer)->create([
            'permissions' => $accessLevel,
            'type' => $accessLevel,
        ]);
    }
}
