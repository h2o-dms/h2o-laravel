<?php

namespace Tests\Feature;

use App\Analytics\DateRange;
use App\Analytics\DealerPerformanceMetrics;
use App\Analytics\ProfitLossStatement;
use App\Automations\AutomationCatalog;
use App\Automations\AutomationRunner;
use App\Automations\AutomationTemplateRenderer;
use App\Jobs\GenerateReportExport;
use App\Models\Automation;
use App\Models\AutomationScheduledAction;
use App\Models\Contact;
use App\Models\Cost;
use App\Models\Dealer;
use App\Models\EmailTemplate;
use App\Models\JobCard;
use App\Models\JobCardTemplate;
use App\Models\Report;
use App\Models\ScheduleEntry;
use App\Models\User;
use App\Models\Vehicle;
use App\Reports\ReportRules;
use App\Reports\ReportRunner;
use App\Reports\ReportSection;
use App\Reports\ReportSummary;
use App\Scheduler\SaveScheduleEntry;
use App\Tenancy\DealerContext;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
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
            'fields' => ['first_name', 'last_name', 'email', 'first_name'],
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

    public function test_report_sorting_applies_before_pagination_and_to_export(): void
    {
        $dealer = Dealer::factory()->create();
        foreach (['Zed', 'Ava'] as $name) {
            Contact::query()->create(['dealer_id' => $dealer->id, 'first_name' => $name, 'last_name' => '', 'email' => '', 'phone_number' => '', 'status' => 'active', 'type' => 'customer']);
        }
        $report = new Report(['dealer_id' => $dealer->id, 'section' => 'contacts', 'fields' => ['first_name'], 'rules' => []]);
        $runner = app(ReportRunner::class);
        self::assertSame('Ava', $runner->run($report, perPage: 1, sort: 'first_name:asc')['rows']->items()[0]['first_name']);
        self::assertSame('Zed', $runner->run($report, perPage: 1, sort: 'first_name:desc')['rows']->items()[0]['first_name']);
        self::assertSame(['Zed', 'Ava'], $runner->export($report)['rows']->pluck('first_name')->all());
        $this->expectException(ValidationException::class);
        $runner->run($report, sort: 'first_name:desc;DELETE');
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

        self::assertStringContainsString('10/01/2026', $this->queuedReportCsv($report, $user));
    }

    public function test_vehicle_reports_display_category_names_and_keep_saved_id_filters(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'accounts');
        $type = DB::table('vehicle_types')->insertGetId(['dealer_id' => $dealer->id, 'type' => 'new vehicle', 'name' => 'New Vehicle']);
        $excludedType = DB::table('vehicle_types')->insertGetId(['dealer_id' => $dealer->id, 'type' => 'used vehicle', 'name' => 'Used Vehicle']);
        $foreignType = DB::table('vehicle_types')->insertGetId(['dealer_id' => $otherDealer->id, 'type' => 'used vehicle', 'name' => 'Other dealer category']);
        $vehicle = Vehicle::query()->create(['dealer_id' => $dealer->id, 'type_id' => $type, 'registration' => 'NAMED-CATEGORY', 'supplier_reference' => 'SUP-REPORT-123', 'make_name' => 'Toyota', 'model_name' => 'Corolla', 'status' => 'stock', 'date_bought' => '2026-08-05', 'purchase_price' => 0]);
        foreach ([$excludedType, $foreignType] as $otherType) {
            Vehicle::query()->create(['dealer_id' => $dealer->id, 'type_id' => $otherType, 'registration' => 'EXCLUDED-'.$otherType, 'make_name' => 'Toyota', 'model_name' => 'Corolla', 'status' => 'stock', 'date_bought' => '2026-08-05', 'purchase_price' => 0]);
        }
        foreach (['stock', 'sold vehicles', 'stock number'] as $section) {
            if ($section === 'sold vehicles') {
                $vehicle->update(['status' => 'sold']);
                DB::table('sales')->insert(['dealer_id' => $dealer->id, 'vehicle_id' => $vehicle->id, 'date' => '2026-08-10', 'status' => 'sold', 'retail_price' => 0]);
            }
            $report = Report::query()->create(['dealer_id' => $dealer->id, 'title' => 'Named category '.$section, 'section' => $section,
                'created_date' => now('UTC'), 'created_by' => $user->name, 'created_by_user_id' => $user->id, 'status' => 'active',
                'fields' => ['Registration', 'Vehicle Category', 'Supplier Reference'], 'rules' => [['title' => 'Vehicle Category', 'option' => '=', 'value' => [(string) $type]]], 'share' => []]);
            $result = app(ReportRunner::class)->run($report, from: '2026-08-01', to: '2026-08-31');
            self::assertSame(1, $result['rows']->total());
            self::assertSame('New Vehicle', $result['rows']->items()[0]['vehicle_type_id']);
            self::assertSame('SUP-REPORT-123', $result['rows']->items()[0]['supplier_reference']);
            self::assertSame('text', collect($result['columns'])->firstWhere('key', 'vehicle_type_id')['type']);
            $csv = $this->queuedReportCsv($report, $user, ['from' => '2026-08-01', 'to' => '2026-08-31']);
            self::assertStringContainsString('New Vehicle', $csv);
            self::assertStringContainsString('SUP-REPORT-123', $csv);
            self::assertStringNotContainsString('EXCLUDED-', $csv);
        }
        $report->update(['rules' => []]);
        $rows = app(ReportRunner::class)->run($report, from: '2026-08-01', to: '2026-08-31')['rows']->getCollection()->keyBy('registration');
        self::assertNull($rows['EXCLUDED-'.$foreignType]['vehicle_type_id']);
        self::assertSame('Used Vehicle', $rows['EXCLUDED-'.$excludedType]['vehicle_type_id']);
    }

    public function test_imported_report_creators_are_resolved_from_legacy_ids_within_the_dealer(): void
    {
        $dealer = Dealer::factory()->create();
        $owner = $this->dealerUser($dealer, 'accounts');
        $otherOwner = $this->dealerUser(Dealer::factory()->create(), 'accounts');
        $reports = [];
        foreach (['numeric' => (string) $owner->id, 'name' => 'Legacy author', 'foreign' => (string) $otherOwner->id, 'missing' => '99999999', 'linked' => (string) $otherOwner->id] as $key => $creator) {
            $reports[$key] = Report::query()->create(['dealer_id' => $dealer->id, 'title' => 'Legacy creator '.$key, 'section' => 'contacts', 'created_date' => now('UTC'), 'created_by' => $creator,
                'created_by_user_id' => $key === 'linked' ? $owner->id : null, 'status' => 'active', 'fields' => ['First Name'], 'rules' => [], 'share' => []]);
        }
        $migration = require database_path('migrations/2026_10_08_120000_link_legacy_report_creators.php');
        $migration->up();
        $migration->up();
        self::assertSame($owner->id, $reports['numeric']->fresh()->created_by_user_id);
        self::assertSame($owner->id, $reports['linked']->fresh()->created_by_user_id);
        foreach (['name', 'foreign', 'missing'] as $key) {
            self::assertNull($reports[$key]->fresh()->created_by_user_id);
        }
        $this->actingAs($owner)->get(route('app.reports.index', ['search' => 'Legacy creator numeric']))->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->where('reports.data.0.created_by', $owner->name));
        foreach (['numeric' => $owner->name, 'name' => 'Legacy author', 'foreign' => 'Unknown user', 'missing' => 'Unknown user'] as $key => $expected) {
            $this->get(route('app.reports.show', $reports[$key]))->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page->where('report.created_by', $expected));
        }
        $this->get(route('app.reports.show', $reports['numeric']))->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->where('actions.edit_url', fn ($url): bool => is_string($url) && $url !== ''));
    }

    public function test_stock_report_cards_use_all_filtered_rows_independently_of_columns_or_old_flags(): void
    {
        $dealer = Dealer::factory()->create();
        $other = Dealer::factory()->create();
        $type = DB::table('vehicle_types')->insertGetId(['dealer_id' => $dealer->id, 'type' => 'used vehicle', 'name' => 'Retail']);
        $ignored = DB::table('vehicle_types')->insertGetId(['dealer_id' => $dealer->id, 'type' => 'trade vehicle', 'name' => 'Trade', 'include_current_stock_calc' => false, 'include_vehicle_stock_calc' => false, 'include_days_in_stock_calc' => false]);
        foreach ([[$dealer, $type, 'A', 1000], [$dealer, $type, 'B', 2000], [$dealer, $ignored, 'Ignored', 9000], [$other, $type, 'Foreign', 7000]] as [$owner, $category, $registration, $purchase]) {
            Vehicle::query()->create(['dealer_id' => $owner->id, 'type_id' => $category, 'registration' => $registration, 'make_name' => 'Toyota', 'model_name' => 'Corolla', 'status' => 'stock', 'date_bought' => '2026-08-01', 'purchase_price' => $purchase, 'vat' => 0]);
        }
        $report = new Report(['dealer_id' => $dealer->id, 'title' => 'Stock cards', 'section' => 'stock', 'status' => 'active', 'fields' => ['registration'], 'rules' => [], 'share' => []]);
        $runner = app(ReportRunner::class);
        $first = $runner->run($report, page: 1, perPage: 1);
        $second = $runner->run($report, page: 2, perPage: 1);
        $cards = collect($first['summary'])->keyBy('key');
        self::assertSame(3, $first['rows']->total());
        self::assertSame(3.0, $cards['vehicles_in_stock']['value']);
        self::assertSame(12000.0, $cards['stock_value']['value']);
        self::assertSame($first['summary'], $second['summary']);
        self::assertSame($first['summary'], $runner->export($report)['summary']);
        $report->rules = [['field' => 'vehicle_type_id', 'operator' => '=', 'value' => [(string) $ignored], 'boolean' => 'and']];
        $filtered = $runner->run($report);
        self::assertSame(1, $filtered['rows']->total());
        self::assertSame(9000.0, collect($filtered['summary'])->firstWhere('key', 'stock_value')['value']);
    }

    public function test_sold_vehicle_report_cards_include_categories_profit_and_finance_regardless_of_old_flags(): void
    {
        $dealer = Dealer::factory()->create();
        $type = DB::table('vehicle_types')->insertGetId(['dealer_id' => $dealer->id, 'type' => 'used vehicle', 'name' => 'Retail']);
        $excluded = DB::table('vehicle_types')->insertGetId(['dealer_id' => $dealer->id, 'type' => 'trade vehicle', 'name' => 'Trade', 'include_vehicle_stock_calc' => false, 'include_retail_average_calc' => false]);
        foreach ([[$type, 100, 50], [$type, 300, 0], [$excluded, 200, 0]] as [$category, $profit, $finance]) {
            $vehicle = Vehicle::query()->create(['dealer_id' => $dealer->id, 'type_id' => $category, 'registration' => 'SALE'.$profit, 'make_name' => 'Toyota', 'model_name' => 'Corolla', 'status' => 'sold', 'purchase_price' => 8000]);
            DB::table('sales')->insert(['dealer_id' => $dealer->id, 'vehicle_id' => $vehicle->id, 'date' => '2026-08-10', 'status' => 'sold', 'net_invoice' => 10000, 'net_profit' => $profit, 'finance_subsidy' => $finance]);
        }
        $report = new Report(['dealer_id' => $dealer->id, 'title' => 'Sale cards', 'section' => 'sold vehicles', 'status' => 'active', 'fields' => ['registration'], 'rules' => [], 'share' => []]);
        $result = app(ReportRunner::class)->run($report, perPage: 1, from: '2026-08-01', to: '2026-08-31');
        $cards = collect($result['summary'])->keyBy('key');
        self::assertSame(3.0, $cards['vehicles_sold']['value']);
        self::assertSame(2.0, collect($result['summary'])->firstWhere('label', 'Retail')['value']);
        self::assertSame(600.0, $cards['actual_net_profit']['value']);
        self::assertSame(2.0, $cards['actual_net_profit']['percentage']);
        self::assertSame(300.0, $cards['average_net_profit']['value']);
        self::assertSame(216.67, $cards['retail_average_net_profit']['value']);
        self::assertSame(33.33, $cards['finance_penetration']['value']);
        self::assertSame($result['summary'], app(ReportRunner::class)->export($report, '2026-08-01', '2026-08-31')['summary']);

        $trade = Vehicle::query()->forDealer($dealer)->where('type_id', $excluded)->sole();
        DB::table('applied_costs')->insert(['dealer_id' => $dealer->id, 'vehicle_id' => $trade->id, 'cost_id' => 77, 'amount' => 25, 'status' => 'active']);
        $dealer->update(['dashboard_settings' => ['retailCategories' => [$excluded], 'retailCostIds' => [77]]]);
        $configured = collect(app(ReportRunner::class)->run($report, from: '2026-08-01', to: '2026-08-31')['summary'])->keyBy('key');
        self::assertSame(225.0, $configured['retail_average_net_profit']['value']);
        self::assertSame(0.0, $configured['finance_penetration']['value']);
    }

    public function test_sold_vehicle_report_distinguishes_normal_sales_from_demos(): void
    {
        $dealer = Dealer::factory()->create();
        foreach ([false, true] as $demo) {
            $vehicle = Vehicle::query()->create([
                'dealer_id' => $dealer->id, 'registration' => $demo ? 'DEMO' : 'RETAIL',
                'make_name' => 'Toyota', 'model_name' => 'Corolla', 'status' => 'sold',
            ]);
            DB::table('sales')->insert([
                'dealer_id' => $dealer->id, 'vehicle_id' => $vehicle->id,
                'date' => '2026-08-10', 'status' => 'sold', 'demo' => $demo,
            ]);
        }
        $report = new Report(['dealer_id' => $dealer->id, 'title' => 'Sale status', 'section' => 'sold vehicles',
            'status' => 'active', 'fields' => ['registration'], 'share' => []]);
        foreach ([['sold', 1], ['demo', 1], [['sold', 'demo'], 2]] as [$status, $count]) {
            $report->rules = [['field' => 'sale_status', 'operator' => '=', 'value' => $status]];
            self::assertSame($count, app(ReportRunner::class)->run($report, from: '2026-08-01', to: '2026-08-31')['rows']->total());
        }
    }

    public function test_stock_number_report_cards_reconstruct_opening_closing_and_period_movements(): void
    {
        $dealer = Dealer::factory()->create();
        foreach ([
            ['Opening', '2026-06-01', null, 'stock'],
            ['Opening sold', '2026-06-01', '2026-08-10', 'sold'],
            ['Purchased', '2026-08-01', null, 'awaiting approval'],
            ['Purchased sold', '2026-08-01', '2026-08-10', 'sold'],
            ['Previously sold', '2026-06-01', '2026-07-10', 'sold'],
            ['Future sale', '2026-08-01', '2026-09-10', 'sold'],
            ['Future purchase', '2026-09-01', null, 'stock'],
            ['Archived', '2026-06-01', null, 'archived'],
            ['Trade in', '2026-06-01', null, 'tradein'],
        ] as [$registration, $bought, $sold, $status]) {
            $vehicle = Vehicle::query()->create(['dealer_id' => $dealer->id, 'registration' => $registration, 'make_name' => 'Toyota', 'model_name' => 'Corolla', 'status' => $status, 'date_bought' => $bought, 'purchase_price' => 1000]);
            if ($sold) {
                DB::table('sales')->insert(['dealer_id' => $dealer->id, 'vehicle_id' => $vehicle->id, 'date' => $sold, 'status' => 'sold']);
            }
        }
        $report = new Report(['dealer_id' => $dealer->id, 'title' => 'Stock movement', 'section' => 'stock number', 'status' => 'active', 'fields' => ['registration'], 'rules' => [], 'share' => []]);
        $result = app(ReportRunner::class)->run($report, perPage: 1, from: '2026-08-01', to: '2026-08-31');
        $cards = collect($result['summary'])->keyBy('key');
        self::assertSame(5, $result['rows']->total());
        self::assertSame(2.0, $cards['opening_stock']['value']);
        self::assertSame(3.0, $cards['closing_stock']['value']);
        self::assertSame(1.0, $cards['awaiting_invoice']['value']);
        self::assertSame(2.0, $cards['sold_stock']['value']);
        self::assertSame(3.0, $cards['vehicles_purchased']['value']);
    }

    public function test_job_card_report_includes_the_full_last_day_and_excludes_zero_value_jobs(): void
    {
        $dealer = Dealer::factory()->create();
        $cost = DB::table('costs')->insertGetId(['dealer_id' => $dealer->id, 'name' => 'Labour', 'category' => 'Service Aftersales', 'category_key' => 'service_aftersales', 'description' => '', 'default_amount' => 100, 'vat_rate' => 0]);
        foreach ([['2026-07-01 10:00:00', 100], ['2026-07-31 23:59:59', 200], ['2026-08-01 00:00:00', 900], ['2026-07-15 10:00:00', 0]] as [$date, $total]) {
            $id = DB::table('job_cards')->insertGetId(['dealer_id' => $dealer->id, 'status' => 'closed', 'date' => $date, 'total' => $total]);
            DB::table('job_cards_lines')->insert(['job_card_id' => $id, 'item_type' => 'cost', 'item_id' => $cost, 'qty' => 1, 'total' => $total]);
            DB::table('job_cards_lines')->insert(['job_card_id' => $id, 'item_type' => 'part', 'item_id' => 10, 'qty' => 1, 'total' => $total]);
            DB::table('job_cards_lines')->insert(['job_card_id' => $id, 'item_type' => 'cost', 'legacy_item_type' => '', 'item_id' => $cost, 'qty' => 3.75, 'total' => 345.94]);
            DB::table('job_cards_lines')->insert(['job_card_id' => $id, 'item_type' => 'part', 'legacy_item_type' => '', 'item_id' => 10, 'qty' => 1, 'total' => 999]);
        }
        $report = new Report(['dealer_id' => $dealer->id, 'section' => 'job cards', 'fields' => ['job_number'], 'rules' => [
            ['title' => 'Job Date', 'option' => '>=', 'value' => '2026-07-01', 'condition' => 'and'],
            ['title' => 'Job Date', 'option' => '<=', 'value' => '2026-07-31', 'condition' => 'and'],
            ['title' => 'Job Status', 'option' => '=', 'value' => 'closed', 'condition' => 'and'],
        ]]);
        $runner = app(ReportRunner::class);
        $result = $runner->run($report, perPage: 1);
        $cards = collect($result['summary'])->keyBy('key');
        self::assertSame(2, $result['rows']->total());
        self::assertSame(2.0, $cards['job_cards_closed']['value']);
        self::assertSame(2.0, $cards['hours_sold']['value']);
        self::assertSame(300.0, $cards['parts_sold']['value']);
        self::assertSame(150.0, $cards['parts_per_job']['value']);
        self::assertSame($result['summary'], $runner->export($report)['summary']);
    }

    public function test_workshop_and_attendance_report_cards_use_weighted_totals_and_dealer_capacity(): void
    {
        $dealer = Dealer::factory()->create(['lifts' => 2]);
        $tech = $this->dealerUser($dealer, 'technician');
        $range = DateRange::make('2026-08-01', '2026-08-31');
        DB::table('opening_times')->insert(['dealer_id' => $dealer->id, 'start' => '2026-08-10 08:00:00', 'end' => '2026-08-10 16:00:00', 'type' => 'open']);
        foreach ([['Available', '08:00', '16:00'], ['Holiday', '16:00', '17:00'], ['Unavailable', '17:00', '18:00']] as [$type, $start, $end]) {
            DB::table('target_hours')->insert(['dealer_id' => $dealer->id, 'user_id' => $tech->id, 'type' => $type, 'start' => '2026-08-10 '.$start, 'end' => '2026-08-10 '.$end]);
        }
        foreach ([10, 20] as $id) {
            DB::table('schedule_time_logs')->insert(['job_card_id' => $id, 'user_id' => $tech->id, 'start' => '2026-08-10 09:00:00', 'end' => '2026-08-10 11:00:00']);
        }
        $rows = collect([
            ['record_id' => 10, 'job_status' => 'closed', 'work_category' => 'Retail Work', 'aftersales_hours' => 1, 'aftersales_labour' => 100, 'parts_net' => 40],
            ['record_id' => 20, 'job_status' => 'closed', 'work_category' => 'Internal Work', 'aftersales_hours' => 3, 'aftersales_labour' => 200, 'parts_net' => 60],
        ]);
        $builder = app(ReportSummary::class);
        $cards = collect($builder->build(ReportSection::JobCards, $dealer->id, $rows, $range, new ReportRules([])))->keyBy('key');
        foreach (['workshop_hours_open' => 16.0, 'hours_available' => 8.0, 'hours_clocked' => 4.0, 'hours_sold' => 4.0, 'recovery_rate' => 75.0, 'efficiency' => 50.0, 'productivity' => 100.0, 'parts_per_job' => 50.0, 'parts_per_hour' => 25.0] as $key => $expected) {
            self::assertSame($expected, $cards[$key]['value']);
        }
        self::assertSame(25.0, collect($cards)->firstWhere('label', 'Retail Work')['value']);
        self::assertSame(75.0, collect($cards)->firstWhere('label', 'Internal Work')['value']);
        $attendance = collect([['hours_attended' => 8, 'hours_clocked' => 4, 'hours_sold' => 4, 'holiday_hours' => 1, '_labour_net' => 300, 'idle_time' => 4, 'opportunity_lost' => 100]]);
        $cards = collect($builder->build(ReportSection::Attendance, $dealer->id, $attendance, $range, new ReportRules([])))->keyBy('key');
        self::assertSame(50.0, $cards['utilisation']['value']);
        self::assertSame(16.0, $cards['workshop_hours_open']['value']);
        self::assertSame(75.0, $cards['recovery_rate']['value']);
        self::assertSame(4.0, $cards['idle_time']['value']);
        self::assertSame(100.0, $cards['opportunity_lost']['value']);
    }

    public function test_workshop_capacity_uses_the_lift_count_in_force_for_each_part_of_a_report_period(): void
    {
        config(['h2o.display_timezone' => 'Europe/Dublin']);
        $dealer = Dealer::factory()->create(['lifts' => 2]);
        $accounts = $this->dealerUser($dealer, 'accounts');
        foreach ([
            ['2026-08-10 08:00:00', '2026-08-10 16:00:00'],
            ['2026-08-10 22:30:00', '2026-08-10 23:30:00'],
            ['2026-08-11 08:00:00', '2026-08-11 16:00:00'],
        ] as [$start, $end]) {
            DB::table('opening_times')->insert(['dealer_id' => $dealer->id, 'start' => $start, 'end' => $end, 'type' => 'open']);
        }

        $runner = app(ReportRunner::class);
        $jobCards = new Report(['dealer_id' => $dealer->id, 'section' => 'job cards', 'fields' => ['job_number']]);
        $before = $runner->run($jobCards, from: '2026-08-10', to: '2026-08-10')['summary'];
        self::assertSame(17.0, collect($before)->firstWhere('key', 'workshop_hours_open')['value']);

        $this->actingAs($accounts)->put(route('app.dealer-info.workshop.lifts.update'), [
            'effective_from' => '2026-08-11', 'lift_count' => 3, 'correct' => false,
        ])->assertSessionHasNoErrors();
        self::assertSame($before, $runner->run($jobCards, from: '2026-08-10', to: '2026-08-10')['summary']);

        foreach (['job cards', 'attendance'] as $section) {
            $report = new Report(['dealer_id' => $dealer->id, 'section' => $section]);
            $after = $runner->run($report, from: '2026-08-11', to: '2026-08-11')['summary'];
            self::assertSame(25.5, collect($after)->firstWhere('key', 'workshop_hours_open')['value']);
            $mixed = $runner->run($report, from: '2026-08-10', to: '2026-08-11')['summary'];
            self::assertSame(42.5, collect($mixed)->firstWhere('key', 'workshop_hours_open')['value']);
            self::assertSame($mixed, $runner->export($report, '2026-08-10', '2026-08-11')['summary']);
        }

        $this->put(route('app.dealer-info.workshop.lifts.update'), [
            'effective_from' => '2026-08-10', 'lift_count' => 4, 'correct' => false,
        ])->assertSessionHasNoErrors();
        $corrected = $runner->run($jobCards, from: '2026-08-10', to: '2026-08-11')['summary'];
        self::assertSame(59.5, collect($corrected)->firstWhere('key', 'workshop_hours_open')['value']);
    }

    public function test_parts_and_tax_report_cards_keep_modes_margins_and_signed_credits(): void
    {
        $dealer = Dealer::factory()->create();
        $range = DateRange::make('2026-08-01', '2026-08-31');
        $rows = collect([['part_id' => 1, 'stock' => 5, 'cost_price' => 10, 'depreciation_cost' => 40,
            'retail_sold_value' => 100, 'internal_sold_value' => 20, 'counter_sold_value' => 80,
            'retail_sold_quantity' => 4, 'internal_sold_quantity' => 1, 'counter_sold_quantity' => 4]]);
        $builder = app(ReportSummary::class);
        $cards = collect($builder->build(ReportSection::Parts, $dealer->id, $rows, $range, new ReportRules([])))->keyBy('key');
        self::assertSame(200.0, $cards['total_part_sales']['value']);
        self::assertSame(120.0, $cards['job_card_parts']['value']);
        self::assertSame(110.0, $cards['parts_profit']['value']);
        self::assertSame(58.33, $cards['job_card_margin']['value']);
        self::assertSame(50.0, $cards['counter_margin']['value']);
        $cards = collect($builder->build(ReportSection::Parts, $dealer->id, $rows, $range, new ReportRules([['title' => 'Status parts', 'value' => ['Current Stock']]])))->keyBy('key');
        self::assertSame(50.0, $cards['stock_value']['value']);
        self::assertSame(1.0, $cards['parts_in_stock']['value']);
        self::assertSame(40.0, $cards['depreciated_value']['value']);
        self::assertSame(10.0, $cards['accumulated_depreciation']['value']);
        $tax = collect([['vat_amount' => 100], ['vat_amount' => -30], ['vat_amount' => 999, 'included_in_tax_report' => false]]);
        $cards = collect($builder->build(ReportSection::Tax, $dealer->id, $tax, $range, new ReportRules([])))->keyBy('key');
        self::assertSame(100.0, $cards['vat_to_pay']['value']);
        self::assertSame(-30.0, $cards['vat_credits']['value']);
        self::assertSame(70.0, $cards['vat_due']['value']);
        foreach ([ReportSection::SalesDatabase, ReportSection::AfterSalesDatabase] as $section) {
            self::assertSame(1.0, $builder->build($section, $dealer->id, $rows, $range, new ReportRules([]))[0]['value']);
        }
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
                $runner = app(ReportRunner::class);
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
            $type = DB::table('vehicle_types')->insertGetId(['dealer_id' => $owner->id, 'type' => 'used vehicle', 'name' => 'Retail']);
            $vehicle = Vehicle::query()->create([
                'dealer_id' => $owner->id, 'registration' => 'CSV-'.$amount, 'chassis' => 'VIN-'.$amount,
                'make_name' => 'Toyota', 'model_name' => 'Corolla', 'trim' => 'Luna', 'status' => 'sold',
                'purchase_price' => 600, 'vat' => 0, 'type_id' => $type, 'date_bought' => $date.' 12:00:00',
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
        self::assertSame(['Section', 'Account', 'Total', 'Sales Department', 'Service Department', 'Row type'], $rows[0]);
        self::assertContains(['Income', 'Vehicle sales', '813.01', '813.01', '0', 'Subtotal'], $rows);
        self::assertContains(['Income', 'Vehicle sales > Retail', '813.01', '813.01', '0', 'Detail'], $rows);
        self::assertContains(['Cost of Sales', 'Vehicle purchases', '600', '600', '0', 'Subtotal'], $rows);
        self::assertContains(['Net Profit', 'Total', '213.01', '213.01', '0', 'Total'], $rows);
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
            'actions' => [
                ['title' => 'Add Job Card', 'value' => $template->id.'invalid', 'timing' => ''],
                ['title' => 'Add Job Card', 'value' => (string) $template->id, 'timing' => ''],
            ],
        ]);

        $result = app(AutomationRunner::class)->vehicleCreated($vehicle, $administrator);

        self::assertSame('completed', $result[0]['status']);
        self::assertSame(['Skipped Add Job Card at position 1 because its template is unavailable.'], $result[0]['warnings']);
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

    public function test_workshop_sms_uses_a_dealer_sender_and_sends_a_booking_only_once(): void
    {
        (require database_path('migrations/2026_12_14_100000_add_workshop_sms_settings.php'))->up();
        Http::preventStrayRequests();
        Http::fake([
            'https://rest.sendmode.com/v2/credits*' => Http::response(['statusCode' => 0, 'balance' => 10]),
            'https://rest.sendmode.com/v2/send' => Http::response(['statusCode' => 0]),
        ]);
        $dealer = Dealer::factory()->create();
        $administrator = $this->dealerUser($dealer, 'administrator');
        $technician = $this->dealerUser($dealer, 'technician');
        $this->actingAs($administrator)->put(route('app.integrations.sms.update'), [
            'api_key' => 'fake-test-key', 'senders' => [['label' => 'Workshop', 'value' => 'TESTSHOP']],
        ])->assertSessionHasNoErrors();
        $this->assertStringStartsWith('encrypted:', DB::table('integrations')->where('dealer_id', $dealer->id)->where('name', 'intSendmodeAPIKey')->value('value'));

        $template = EmailTemplate::query()->create(['dealer_id' => $dealer->id, 'name' => 'Workshop Booking',
            'channel' => 'sms', 'subject' => 'Booking text', 'content' => 'Reminder for [REGISTRATION].', 'status' => 'active']);
        $job = JobCard::query()->create(['dealer_id' => $dealer->id, 'status' => 'active', 'number' => 81, 'registration' => '261D81',
            'date' => now(), 'contact_name' => 'Test Customer', 'contact_phone' => '+353 87 111 2222']);
        $email = EmailTemplate::query()->create(['dealer_id' => $dealer->id, 'name' => 'Workshop Booking',
            'subject' => 'Booking email', 'content' => 'Your booking is confirmed.', 'status' => 'active']);
        $job->update(['contact_email' => 'customer@example.test']);
        Automation::query()->create(['dealer_id' => $dealer->id, 'title' => 'Confirm the booking', 'section' => 'workshop scheduler',
            'status' => 'active', 'rules' => [], 'actions' => [
                ['title' => 'Send Email', 'value' => $email->id, 'timing' => 'immediately'],
                ['title' => 'Send Text Message', 'value' => $template->id, 'sender' => 'TESTSHOP', 'timing' => 'immediately'],
            ]]);
        $this->post(route('app.scheduler.store'), ['job_card_id' => $job->id, 'technician_id' => $technician->id,
            'start' => now(config('h2o.display_timezone'))->addDay()->setHour(10)->setMinute(0)->format('Y-m-d\TH:i'),
            'length' => 60, 'status' => 'active', 'details' => null])->assertSessionHasNoErrors()
            ->assertSessionHas('booking_message_channels', ['email', 'sms']);
        $entry = ScheduleEntry::query()->sole();
        $this->post(route('app.scheduler.booking-email', $entry), ['channel' => 'sms'])->assertSessionHasNoErrors();
        $this->post(route('app.scheduler.booking-email', $entry), ['channel' => 'sms'])->assertSessionHasNoErrors();
        self::assertSame('send_sms', AutomationScheduledAction::query()->sole()->action);
        $this->artisan('automations:process-due')->assertSuccessful();
        $this->artisan('automations:process-due')->assertSuccessful();
        self::assertSame('sent', AutomationScheduledAction::query()->sole()->status);
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request->method() === 'POST' && json_decode($request['message'], true)['recipients'] === ['0871112222']);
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
        $scheduled->update(['status' => 'sent']);
        $entry->update(['start' => '2026-09-23 13:30:00']);
        app(AutomationRunner::class)->scheduleSaved($entry->fresh(), $administrator, 'schedule.changed');
        self::assertSame(1, AutomationScheduledAction::query()->count());
        self::assertSame('sent', $scheduled->fresh()->status);
    }

    public function test_performance_counter_parts_subtract_credits_and_exclude_quotes_from_revenue_and_margin(): void
    {
        $dealer = Dealer::factory()->create();
        $part = DB::table('parts')->insertGetId(['dealer_id' => $dealer->id, 'code' => 'COUNTER', 'name' => 'Counter part', 'status' => 'active']);
        DB::table('parts_extras')->insert(['id' => $part, 'cost_price' => 20]);
        foreach ([['invoice', 100, 2], ['credit_note', 20, 0.4], ['quote', 900, 10]] as [$type, $amount, $quantity]) {
            $sale = DB::table('parts_sales')->insertGetId(['dealer_id' => $dealer->id, 'document_type' => $type, 'status' => 'posted', 'document_date' => '2026-07-15', 'added_by' => 'Test', 'customer_name_snapshot' => 'Customer', 'net_total' => 999]);
            DB::table('parts_sales_lines')->insert(['part_sale_id' => $sale, 'part_id' => $part, 'quantity' => $quantity,
                'unit_price_net' => 50, 'unit_price_after_discount_net' => 50, 'net_amount' => $amount + 1,
                'legacy_net_amount' => $amount, 'description_snapshot' => 'Part', 'part_code_snapshot' => 'COUNTER']);
        }
        $metrics = app(DealerPerformanceMetrics::class)->build($dealer->id, DateRange::make('2026-07-01', '2026-07-31'));
        self::assertSame(80.0, $metrics['service']['counter_part_sales']);
        self::assertSame(60.0, $metrics['service']['counter_part_margin']);
        self::assertSame(1, $metrics['service']['counter_part_invoices']);
    }

    public function test_stock_value_includes_untyped_and_awaiting_vehicles_preparation_and_closed_job_parts(): void
    {
        $dealer = Dealer::factory()->create();
        $excluded = DB::table('vehicle_types')->insertGetId(['dealer_id' => $dealer->id, 'name' => 'Excluded', 'type' => 'other vehicle', 'include_current_stock_calc' => false]);
        $stock = Vehicle::query()->create(['dealer_id' => $dealer->id, 'registration' => 'VALUE', 'make_name' => 'Ford', 'model_name' => 'Focus', 'status' => 'stock', 'purchase_price' => 123, 'vat' => 23]);
        DB::table('vehicle_extras')->insert(['id' => $stock->id, 'stocking_balance' => 20]);
        Vehicle::query()->create(['dealer_id' => $dealer->id, 'registration' => 'AWAITING', 'make_name' => 'Ford', 'model_name' => 'Focus', 'status' => 'awaiting invoice', 'purchase_price' => 50]);
        Vehicle::query()->create(['dealer_id' => $dealer->id, 'registration' => 'EXCLUDED', 'make_name' => 'Ford', 'model_name' => 'Focus', 'status' => 'stock', 'type_id' => $excluded, 'purchase_price' => 1000]);
        DB::table('applied_costs')->insert(['dealer_id' => $dealer->id, 'vehicle_id' => $stock->id, 'status' => 'active', 'cost_category_key_snapshot' => 'reconditioning', 'amount' => 10, 'vat' => 2.3]);
        $job = DB::table('job_cards')->insertGetId(['dealer_id' => $dealer->id, 'vehicle_id' => $stock->id, 'status' => 'closed', 'date' => '2026-07-15']);
        DB::table('job_cards_lines')->insert(['job_card_id' => $job, 'item_type' => 'part', 'item_id' => 1, 'qty' => 1, 'total' => 5, 'vat' => 23]);
        $archived = DB::table('job_cards')->insertGetId(['dealer_id' => $dealer->id, 'vehicle_id' => $stock->id, 'status' => 'closed', 'archived' => true, 'date' => '2026-07-15']);
        DB::table('job_cards_lines')->insert(['job_card_id' => $archived, 'item_type' => 'part', 'item_id' => 1, 'qty' => 1, 'total' => 1000, 'vat' => 23]);
        foreach ([7 => 100, 8 => 300] as $month => $value) {
            DB::table('targets')->insert(['dealer_id' => $dealer->id, 'field_id' => 16, 'year' => 2026, 'month' => $month, 'user_id' => null, 'split_id' => 0, 'value' => $value]);
        }
        $metrics = app(DealerPerformanceMetrics::class)->build($dealer->id, DateRange::make('2026-07-01', '2026-08-31'));
        self::assertSame(1165.0, $metrics['stock']['total_cost_net']);
        self::assertSame(1191.45, $metrics['stock']['total_cost_gross']);
        self::assertSame(200.0, $metrics['targets']['stock_value']['target']);
        self::assertSame(1165.0, $metrics['targets']['stock_value']['actual']);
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
            'closure_net_total' => 200,
            'status' => 'closed',
        ]);
        $labourLineId = DB::table('job_cards_lines')->insertGetId([
            'job_card_id' => $jobCardId,
            'item_type' => 'cost',
            'item_id' => Cost::query()->create(['dealer_id' => $dealer->id, 'category' => 'Service Aftersales', 'name' => 'Labour', 'description' => '', 'default_amount' => 0, 'vat_rate' => 0])->id,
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
        self::assertSame(0.0, (float) collect($costs)->firstWhere('label', 'Parts purchased')['total']);
    }

    public function test_profit_loss_uses_legacy_vehicle_income_and_period_costs_without_changing_invoice_snapshots(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'accounts');
        $types = [];
        foreach ([['Retail', $dealer], ['Trade', $dealer], ['Foreign type', $otherDealer]] as [$name, $owner]) {
            $types[$name] = DB::table('vehicle_types')->insertGetId(['dealer_id' => $owner->id, 'type' => 'used vehicle', 'name' => $name]);
        }
        $sales = [];
        $reconditioning = Cost::query()->create(['dealer_id' => $dealer->id, 'category' => 'Reconditioning', 'category_key' => 'reconditioning', 'name' => 'Preparation', 'description' => '', 'default_amount' => 0, 'vat_rate' => 0]);
        foreach ([
            [$dealer, $types['Retail'], '2026-02-05', 1000, 600],
            [$dealer, $types['Trade'], '2026-02-10', 2000, 1000],
            [$dealer, null, '2026-02-12', 300, 100],
            [$dealer, $types['Foreign type'], '2026-02-13', 200, 100],
            [$dealer, $types['Retail'], '2026-01-10', 9000, 1000],
            [$otherDealer, $types['Foreign type'], '2026-02-15', 8000, 1000],
        ] as [$owner, $type, $date, $net, $cost]) {
            $vehicle = Vehicle::query()->create([
                'dealer_id' => $owner->id, 'type_id' => $type, 'registration' => 'TYPE-'.$net,
                'make_name' => 'Toyota', 'model_name' => 'Corolla', 'status' => 'sold',
                'purchase_price' => $cost, 'vat' => 0, 'date_bought' => '2026-01-01 12:00:00',
            ]);
            $sales[] = DB::table('sales')->insertGetId([
                'dealer_id' => $owner->id, 'vehicle_id' => $vehicle->id, 'date' => $date.' 12:00:00',
                'status' => 'sold', 'net_invoice' => $net, 'retail_price' => $net,
            ]);
        }
        DB::table('sale_financials')->insert([
            'sale_id' => $sales[0], 'dealer_id' => $dealer->id, 'invoice_net' => 1100,
            'purchase_net' => 650, 'reconditioning_cost_net' => 50, 'aftersales_cost_net' => 20,
            'parts_cost_net' => 30, 'warranty_cost_net' => 10,
        ]);
        DB::table('applied_costs')->insert([
            'dealer_id' => $dealer->id, 'vehicle_id' => DB::table('sales')->where('id', $sales[0])->value('vehicle_id'),
            'amount' => 999, 'cost_id' => $reconditioning->id, 'cost_category_key_snapshot' => 'reconditioning', 'date_applied' => '2026-02-10 10:00:00',
        ]);
        foreach ([[$sales[4], $dealer, 100], [$sales[5], $otherDealer, 777]] as [$sale, $owner, $net]) {
            DB::table('vehicle_sale_credit_notes')->insert([
                'dealer_id' => $owner->id, 'sale_id' => $sale, 'number' => 1, 'document_date' => '2026-02-20',
                'net_total' => $net, 'vat_total' => 0, 'gross_total' => $net, 'reason' => 'Correction',
                'posted_at' => '2026-02-20 10:00:00', 'posted_by_user_id' => $user->id,
            ]);
        }
        $statement = app(ProfitLossStatement::class)->build($dealer->id, DateRange::make('2026-02-01', '2026-02-28'));
        $income = collect($statement['sections'])->firstWhere('key', 'income');
        $vehicleSales = collect($income['rows'])->firstWhere('label', 'Vehicle sales');
        self::assertSame(['Retail' => 713.01, 'Trade' => 1626.02], array_column($vehicleSales['children'], 'total', 'label'));
        self::assertSame(2339.02, $income['totals']['total']);
        self::assertSame(2, $statement['source_counts']['vehicle_sales']);
        $costs = collect($statement['sections'])->firstWhere('key', 'cost_of_sales');
        $preparation = collect($costs['rows'])->firstWhere('label', 'Vehicle preparation costs');
        self::assertSame(999.0, $preparation['total']);
        self::assertSame(999.0, collect($preparation['children'])->firstWhere('label', 'Reconditioning (Internal)')['total']);
        self::assertSame(2799.0, $costs['totals']['total']);
        self::assertSame(-459.98, collect($statement['sections'])->firstWhere('key', 'net_profit')['totals']['total']);
        $this->assertDatabaseHas('sale_financials', ['sale_id' => $sales[0], 'invoice_net' => 1100, 'purchase_net' => 650, 'reconditioning_cost_net' => 50]);

        $this->actingAs($user)->get(route('app.profit-loss.index', ['from' => '2026-02-01', 'to' => '2026-02-28']))
            ->assertOk()->assertInertia(fn (Assert $page): Assert => $page->component('App/ProfitLoss/Index')
            ->where('statement.sections.0.rows.0.children.0.label', 'Retail')->has('statement.activity', 1));
        $csv = $this->actingAs($user)->get(route('app.profit-loss.export', ['from' => '2026-02-01', 'to' => '2026-02-28']))->streamedContent();
        self::assertStringContainsString('Vehicle sales > Retail', $csv);
        self::assertStringNotContainsString('Foreign type', $csv);
        self::assertStringContainsString('Reconditioning (Internal)', $csv);
    }

    public function test_profit_loss_details_labour_reconditioning_and_internal_work_with_scoped_credits(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'accounts');
        $labour = Cost::query()->create(['dealer_id' => $dealer->id, 'category' => 'Service Aftersales', 'category_key' => 'service_aftersales', 'name' => 'Mechanical labour', 'description' => '', 'default_amount' => 0, 'vat_rate' => 0]);
        $reconditioning = Cost::query()->create(['dealer_id' => $dealer->id, 'category' => 'Reconditioning', 'category_key' => 'reconditioning', 'name' => 'Valeting', 'description' => '', 'default_amount' => 0, 'vat_rate' => 0]);
        $lines = [];
        foreach ([
            [$dealer, 'Retail Work', null, $labour->id, 'cost', 100, '2026-02-05', 1],
            [$dealer, 'Retail Work', null, $reconditioning->id, 'cost', 70, '2026-02-05', 1],
            [$dealer, 'Retail Work', null, null, 'part', 80, '2026-02-05', 1],
            [$dealer, 'Stock preparation', 'Internal Work', $labour->id, 'cost', 200, '2026-02-06', 0],
            [$dealer, 'Stock preparation', 'Internal Work', null, 'part', 90, '2026-02-06', 0],
            [$dealer, 'Dealer warranty', 'Internal Warranty', $labour->id, 'cost', 50, '2026-02-07', 1],
            [$dealer, 'Retail Work', null, $reconditioning->id, 'cost', 500, '2026-01-20', 1],
            [$otherDealer, 'Retail Work', null, null, 'cost', 999, '2026-02-08', 1],
        ] as [$owner, $name, $billing, $item, $type, $net, $date, $contact]) {
            $category = DB::table('job_card_work_categories')->insertGetId(['dealer_id' => $owner->id, 'name' => $name, 'billing_category' => $billing]);
            $job = DB::table('job_cards')->insertGetId(['dealer_id' => $owner->id, 'contact_id' => $contact, 'total' => $net, 'date' => $date.' 12:00:00', 'status' => 'closed', 'job_card_work_category_id' => $category, 'closed_work_category_id' => $category, 'closure_document_date' => $date]);
            $lines[] = ['job' => $job, 'line' => DB::table('job_cards_lines')->insertGetId(['job_card_id' => $job, 'item_id' => $item, 'item_type' => $type, 'qty' => 1, 'total' => $net, 'net_amount_snapshot' => $net, 'unit_cost_net_snapshot' => 20, 'description' => 'Deleted or unnamed service'])];
        }
        foreach ([[0, 25], [1, 10], [2, 20], [3, 40], [5, 5], [6, 15], [7, 100]] as [$index, $net]) {
            $credit = DB::table('job_card_credit_notes')->insertGetId([
                'dealer_id' => $index === 7 ? $otherDealer->id : $dealer->id, 'job_card_id' => $lines[$index]['job'],
                'number' => $index, 'document_date' => '2026-02-20', 'reason' => 'Correction',
                'net_total' => $net, 'vat_total' => 0, 'gross_total' => $net, 'posted_at' => '2026-02-20 12:00:00', 'posted_by_user_id' => $user->id,
            ]);
            DB::table('job_card_credit_note_lines')->insert(['job_card_credit_note_id' => $credit, 'job_card_line_id' => $lines[$index]['line'], 'quantity' => 0.25, 'net_amount' => $net, 'vat_amount' => 0, 'gross_amount' => $net, 'return_to_stock' => true]);
        }
        DB::table('job_cards')->where('id', $lines[3]['job'])->update(['closed_work_category_id' => DB::table('job_cards')->where('id', $lines[0]['job'])->value('job_card_work_category_id')]);
        $statement = app(ProfitLossStatement::class)->build($dealer->id, DateRange::make('2026-02-01', '2026-02-28'));
        $income = collect($statement['sections'])->firstWhere('key', 'income');
        $workshop = collect($income['rows'])->firstWhere('label', 'Workshop labour');
        self::assertSame(325.0, $workshop['total']);
        $groups = collect($workshop['children'])->keyBy('label');
        self::assertSame(280.0, $groups['Labour sales']['total']);
        self::assertSame('Mechanical labour', $groups['Labour sales']['children'][0]['label']);
        self::assertSame(45.0, $groups['Reconditioning sales']['total']);
        self::assertSame('Valeting', $groups['Reconditioning sales']['children'][0]['label']);
        $parts = collect($income['rows'])->firstWhere('label', 'Workshop parts');
        self::assertSame(150.0, $parts['total']);
        self::assertSame(60.0, collect($parts['children'])->firstWhere('label', 'Job card part sales retail')['total']);
        self::assertSame(90.0, collect($parts['children'])->firstWhere('label', 'Job card part sales internal')['total']);
        self::assertSame(475.0, $income['totals']['total']);
        $costs = collect($statement['sections'])->firstWhere('key', 'cost_of_sales');
        self::assertSame(0.0, $costs['totals']['total']);
        self::assertSame(475.0, collect($statement['sections'])->firstWhere('key', 'net_profit')['totals']['total']);
        $csv = $this->actingAs($user)->get(route('app.profit-loss.export', ['from' => '2026-02-01', 'to' => '2026-02-28']))->streamedContent();
        self::assertStringContainsString('Workshop labour > Labour sales > Mechanical labour', $csv);
        self::assertStringContainsString('Workshop labour > Reconditioning sales > Valeting', $csv);
        self::assertStringContainsString('Job card part sales internal', $csv);
        self::assertStringContainsString('Reference', $csv);
    }

    public function test_profit_loss_uses_period_purchases_stock_movement_and_internal_transfers_in_profit(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'accounts');
        $vehicles = [];
        foreach ([[$dealer, '2026-01-10', 600], [$dealer, '2026-02-10', 400], [$otherDealer, '2026-01-10', 999]] as [$owner, $date, $net]) {
            $type = DB::table('vehicle_types')->insertGetId(['dealer_id' => $owner->id, 'type' => 'used vehicle', 'name' => 'Retail']);
            $vehicles[] = Vehicle::query()->create(['dealer_id' => $owner->id, 'type_id' => $type, 'registration' => 'STOCK-'.$net, 'make_name' => 'Toyota', 'model_name' => 'Corolla', 'date_bought' => $date.' 12:00:00', 'purchase_price' => $net, 'status' => 'stock']);
        }
        $vehicles[0]->update(['status' => 'sold']);
        DB::table('sales')->insert(['dealer_id' => $dealer->id, 'vehicle_id' => $vehicles[0]->id, 'date' => '2026-02-15 12:00:00', 'status' => 'sold', 'retail_price' => 1230, 'net_invoice' => 1000]);
        foreach ([['invoice', $dealer, '2026-02-10', 200], ['credit_note', $dealer, '2026-02-11', 50], ['invoice', $dealer, '2026-03-01', 900], ['invoice', $otherDealer, '2026-02-10', 999]] as [$type, $owner, $date, $net]) {
            $purchase = DB::table('parts_purchases')->insertGetId(['dealer_id' => $owner->id, 'document_date' => $date, 'added_by' => 'Accounts', 'supplier_id' => 1, 'supplier_name_snapshot' => 'Supplier', 'type' => $type, 'net_total' => $net]);
            DB::table('parts_purchases_lines')->insert(['purchase_id' => $purchase, 'part_id' => 1, 'part_code_snapshot' => 'PART', 'description_snapshot' => 'Part', 'qty' => 1, 'unit_cost_net' => $net, 'vat_rate' => 0, 'net_amount' => $net, 'vat_amount' => 0, 'gross_amount' => $net]);
        }
        $cost = Cost::query()->create(['dealer_id' => $dealer->id, 'category' => 'Reconditioning', 'category_key' => 'reconditioning', 'name' => 'Preparation', 'description' => '', 'default_amount' => 0, 'vat_rate' => 0]);
        DB::table('applied_costs')->insert(['dealer_id' => $dealer->id, 'vehicle_id' => $vehicles[1]->id, 'cost_id' => $cost->id, 'amount' => 40, 'cost_category_key_snapshot' => 'reconditioning', 'date_applied' => '2026-02-10 12:00:00']);
        $category = DB::table('job_card_work_categories')->insertGetId(['dealer_id' => $dealer->id, 'name' => 'Internal Work']);
        foreach ([[null, 30, 1], [25, 100, 2]] as [$snapshot, $retail, $count]) {
            $job = DB::table('job_cards')->insertGetId(['dealer_id' => $dealer->id, 'vehicle_id' => $vehicles[1]->id, 'contact_id' => 0, 'status' => 'closed', 'date' => '2026-02-12 12:00:00', 'job_card_work_category_id' => $category, 'closure_parts_cost_net' => $snapshot]);
            for ($i = 0; $i < $count; $i++) {
                DB::table('job_cards_lines')->insert(['job_card_id' => $job, 'item_type' => 'part', 'qty' => 1, 'total' => $retail]);
            }
        }
        $statement = app(ProfitLossStatement::class)->build($dealer->id, DateRange::make('2026-02-01', '2026-02-28'));
        $rows = collect(collect($statement['sections'])->firstWhere('key', 'cost_of_sales')['rows'])->keyBy('label');
        $stock = collect($statement['activity'][0]['rows'])->keyBy('label');
        self::assertSame(400.0, $rows['Vehicle purchases']['total']);
        self::assertSame(150.0, $rows['Parts purchased']['total']);
        self::assertSame(600.0, $stock['Opening stock']['total']);
        self::assertSame(400.0, $stock['Closing stock']['total']);
        self::assertSame(200.0, $rows['Vehicle stock movement']['total']);
        self::assertSame(270.0, $rows['Vehicle preparation costs']['total']);
        self::assertSame(230.0, collect($rows['Vehicle preparation costs']['children'])->firstWhere('label', 'Parts (Internal)')['total']);
        self::assertSame(210.0, collect($statement['sections'])->firstWhere('key', 'net_profit')['totals']['total']);
        $csv = $this->actingAs($user)->get(route('app.profit-loss.export', ['from' => '2026-02-01', 'to' => '2026-02-28']))->streamedContent();
        self::assertStringContainsString('Opening stock', $csv);
        self::assertStringContainsString('Closing stock', $csv);
        self::assertStringContainsString('Parts purchased', $csv);
    }

    public function test_profit_loss_preparation_uses_dublin_period_boundaries_for_utc_costs(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'accounts');
        $vehicle = Vehicle::query()->create(['dealer_id' => $dealer->id, 'registration' => 'UTC-COSTS', 'make_name' => 'Toyota', 'model_name' => 'Corolla', 'status' => 'stock', 'date_bought' => '2025-01-01', 'purchase_price' => 0]);
        $cost = Cost::query()->create(['dealer_id' => $dealer->id, 'category' => 'Reconditioning', 'category_key' => 'reconditioning', 'name' => 'Preparation', 'description' => '', 'default_amount' => 0, 'vat_rate' => 0]);
        foreach ([
            ['2026-06-30 22:59:59', 900],
            ['2026-06-30 23:00:00', 10],
            ['2026-08-31 22:59:59', 213893.02],
            ['2026-08-31 23:00:00', 2552],
            ['2026-01-31 23:30:00', 20],
        ] as [$timestamp, $amount]) {
            DB::table('applied_costs')->insert(['dealer_id' => $dealer->id, 'vehicle_id' => $vehicle->id, 'cost_id' => $cost->id, 'amount' => $amount, 'date_applied' => $timestamp]);
        }

        foreach ([['2026-07-01', '2026-08-31', 213903.02], ['2026-09-01', '2026-09-30', 2552.0], ['2026-01-01', '2026-01-31', 20.0]] as [$from, $to, $expected]) {
            $statement = app(ProfitLossStatement::class)->build($dealer->id, DateRange::make($from, $to, 'Europe/Dublin'));
            $preparation = collect($statement['sections'][1]['rows'])->firstWhere('label', 'Vehicle preparation costs');
            self::assertSame($expected, collect($preparation['children'])->firstWhere('label', 'Reconditioning (Internal)')['total']);
        }
        $csv = $this->actingAs($user)->get(route('app.profit-loss.export', ['from' => '2026-07-01', 'to' => '2026-08-31']))->streamedContent();
        self::assertContains(['Cost of Sales', 'Vehicle preparation costs > Reconditioning (Internal)', '213903.02', '213903.02', '0', 'Detail'], array_map('str_getcsv', explode("\n", trim($csv))));
        $this->assertDatabaseHas('applied_costs', ['vehicle_id' => $vehicle->id, 'date_applied' => '2026-08-31 23:00:00', 'amount' => 2552]);
    }

    public function test_profit_loss_stock_dates_include_supplier_returns_but_do_not_treat_invoice_credits_as_stock_returns(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'accounts');
        $type = DB::table('vehicle_types')->insertGetId(['dealer_id' => $dealer->id, 'name' => 'New Vehicle', 'type' => 'new vehicle']);
        $returned = Vehicle::query()->create(['dealer_id' => $dealer->id, 'type_id' => $type, 'registration' => 'RETURN', 'make_name' => 'Toyota', 'model_name' => 'Corolla', 'status' => 'archived', 'date_bought' => '2026-01-10 12:00:00', 'purchase_price' => 500]);
        DB::table('vehicle_supplier_credit_notes')->insert([
            'dealer_id' => $dealer->id, 'vehicle_id' => $returned->id, 'supplier_id' => 1, 'vat_type_id' => 1,
            'number' => 1, 'document_date' => '2026-02-28', 'reason' => 'Returned to supplier',
            'vat_rate' => 0, 'net_total' => 500, 'vat_total' => 0, 'gross_total' => 500,
            'posted_at' => '2026-02-28 10:00:00', 'posted_by_user_id' => $user->id,
        ]);
        $sold = Vehicle::query()->create(['dealer_id' => $dealer->id, 'registration' => 'CREDIT', 'make_name' => 'Toyota', 'model_name' => 'Corolla', 'status' => 'sold', 'date_bought' => '2026-01-10 12:00:00', 'purchase_price' => 600]);
        $sale = DB::table('sales')->insertGetId(['dealer_id' => $dealer->id, 'vehicle_id' => $sold->id, 'date' => '2026-02-01 00:00:00', 'status' => 'sold', 'net_invoice' => 1000]);
        DB::table('vehicle_sale_credit_notes')->insert([
            'dealer_id' => $dealer->id, 'sale_id' => $sale, 'number' => 1, 'document_date' => '2026-02-28',
            'reason' => 'Invoice corrected', 'net_total' => 1000, 'vat_total' => 0, 'gross_total' => 1000,
            'is_full_credit' => true, 'posted_at' => '2026-02-28 12:00:00', 'posted_by_user_id' => $user->id,
        ]);
        Vehicle::query()->create(['dealer_id' => $dealer->id, 'type_id' => $type, 'registration' => 'PENDING', 'make_name' => 'Toyota', 'model_name' => 'Corolla', 'status' => 'awaiting invoice', 'date_bought' => '2026-02-28 23:59:59', 'purchase_price' => 400]);
        Vehicle::query()->create(['dealer_id' => $dealer->id, 'registration' => 'FUTURE', 'make_name' => 'Toyota', 'model_name' => 'Corolla', 'status' => 'stock', 'date_bought' => '2026-03-01 00:00:00', 'purchase_price' => 900]);
        $statement = app(ProfitLossStatement::class)->build($dealer->id, DateRange::make('2026-02-01', '2026-02-28'));
        $rows = collect(collect($statement['sections'])->firstWhere('key', 'cost_of_sales')['rows'])->keyBy('label');
        $stock = collect($statement['activity'][0]['rows'])->keyBy('label');
        self::assertSame(1100.0, $stock['Opening stock']['total']);
        self::assertSame(400.0, $stock['Closing stock']['total']);
        self::assertSame(700.0, $rows['Vehicle stock movement']['total']);
        self::assertSame(-100.0, $rows['Vehicle purchases']['total']);
        self::assertSame(-100.0, collect($rows['Vehicle purchases']['children'])->firstWhere('label', 'New Vehicle')['total']);
    }

    public function test_profit_loss_matches_legacy_margin_qualifying_loss_and_end_of_day_formulas(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $vat = [];
        foreach (['margin', 'qualifying'] as $scheme) {
            $vat[$scheme] = DB::table('vat_types')->insertGetId(['dealer_id' => $dealer->id, 'name' => $scheme, 'scheme' => $scheme]);
        }
        $tax = Cost::query()->create(['dealer_id' => $dealer->id, 'category' => 'Taxes & Charges', 'category_key' => 'taxes_and_charges', 'name' => 'VRT', 'description' => '', 'default_amount' => 0, 'vat_rate' => 23]);
        $warranty = Cost::query()->create(['dealer_id' => $dealer->id, 'category' => 'Warranty', 'category_key' => 'warranty', 'name' => 'Warranty', 'description' => '', 'default_amount' => 0, 'vat_rate' => 0]);
        foreach ([['Margin', 'margin', 10000], ['Qualifying', 'qualifying', 10000], ['Loss', 'margin', 30000], ['Inactive', 'margin', 10000]] as [$name, $scheme, $purchase]) {
            $type = DB::table('vehicle_types')->insertGetId(['dealer_id' => $dealer->id, 'name' => $name, 'type' => 'used vehicle', 'status' => $name === 'Inactive' ? 'inactive' : 'active']);
            $vehicle = Vehicle::query()->create(['dealer_id' => $dealer->id, 'type_id' => $type, 'vat_type_id' => $vat[$scheme], 'registration' => $name, 'make_name' => 'Toyota', 'model_name' => 'Corolla', 'status' => 'sold', 'purchase_price' => $purchase]);
            DB::table('sales')->insert(['dealer_id' => $dealer->id, 'vehicle_id' => $vehicle->id, 'date' => '2026-08-31 23:30:00', 'status' => 'sold', 'retail_price' => 20000, 'net_invoice' => 999]);
            foreach ([[$dealer->id, $tax->id, 1000, 230, 'active'], [$dealer->id, $warranty->id, 100, 0, 'active'], [$dealer->id, $tax->id, 5000, 0, 'deleted'], [$otherDealer->id, $tax->id, 9000, 0, 'active']] as [$owner, $cost, $net, $vatAmount, $status]) {
                DB::table('applied_costs')->insert(['dealer_id' => $owner, 'vehicle_id' => $vehicle->id, 'cost_id' => $cost, 'amount' => $net, 'vat' => $vatAmount, 'status' => $status, 'cost_category_key_snapshot' => 'other']);
            }
        }
        $statement = app(ProfitLossStatement::class)->build($dealer->id, DateRange::make('2026-08-01', '2026-08-31'));
        $sales = collect($statement['sections'][0]['rows'])->firstWhere('label', 'Vehicle sales');
        self::assertSame(['Loss' => 18770.0, 'Margin' => 17105.77, 'Qualifying' => 15178.86], array_column($sales['children'], 'total', 'label'));
        self::assertSame(51054.63, $sales['total']);
        self::assertSame(3, $statement['source_counts']['vehicle_sales']);
        self::assertSame(4, DB::table('sales')->where('net_invoice', 999)->count());
    }

    public function test_profit_loss_keeps_original_counter_credit_amounts_and_legacy_department_overheads(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        foreach ([[$dealer, 'invoice', 100, 100, '2026-08-01'], [$dealer, 'credit_note', 54, 67.50, '2026-08-02'], [$dealer, 'invoice', 900, 900, '2026-09-01'], [$otherDealer, 'invoice', 1000, 1000, '2026-08-01']] as [$owner, $type, $original, $normalized, $date]) {
            $sale = DB::table('parts_sales')->insertGetId(['dealer_id' => $owner->id, 'document_type' => $type, 'document_date' => $date, 'added_by' => 'Accounts', 'customer_name_snapshot' => 'Customer']);
            DB::table('parts_sales_lines')->insert(['part_sale_id' => $sale, 'part_id' => 1, 'quantity' => 1, 'unit_price_net' => $normalized, 'unit_price_after_discount_net' => $normalized, 'description_snapshot' => 'Part', 'part_code_snapshot' => 'PART', 'legacy_net_amount' => $original, 'net_amount' => $normalized]);
        }
        $cost = Cost::query()->create(['dealer_id' => $dealer->id, 'category' => 'Overheads', 'category_key' => 'overhead', 'name' => 'Rent', 'description' => '', 'default_amount' => 0, 'vat_rate' => 0]);
        $transaction = DB::table('overheads_transactions')->insertGetId(['dealer_id' => $dealer->id, 'date' => '2026-08-31 23:30:00', 'status' => 'posted', 'document_type' => 'invoice', 'added_by' => 'Accounts', 'contact_id' => 1, 'contact_name' => 'Supplier']);
        DB::table('overheads_transactions_lines')->insert(['transaction_id' => $transaction, 'overhead_id' => $cost->id, 'overhead_name' => 'Rent', 'qty' => 1, 'amount' => 10, 'vat_rate' => 0, 'total' => 10, 'net_amount' => 10, 'vat_amount' => 0, 'gross_amount' => 10]);
        $statement = app(ProfitLossStatement::class)->build($dealer->id, DateRange::make('2026-08-01', '2026-08-31'));
        $income = collect($statement['sections'][0]['rows'])->firstWhere('label', 'Counter parts');
        self::assertSame(46.0, $income['total']);
        $net = collect($statement['sections'])->firstWhere('key', 'net_profit')['totals'];
        self::assertSame(['total' => 36.0, 'sales' => -10.0, 'service' => 36.0], $net);
        $cost->update(['category' => 'Transactions', 'category_key' => 'transactions']);
        self::assertSame($statement, app(ProfitLossStatement::class)->build($dealer->id, DateRange::make('2026-08-01', '2026-08-31')));
        $this->assertDatabaseHas('parts_sales_lines', ['legacy_net_amount' => 54, 'net_amount' => 67.50]);
    }

    public function test_large_parts_report_pages_keep_memory_bounded_and_totals_complete(): void
    {
        $dealer = Dealer::factory()->create(['parts_depreciation' => ['Days Period 1' => 365, 'Percentage Period 1' => 25]]);
        $payload = json_encode(['large import field' => str_repeat('x', 65536)]);
        for ($batch = 0; $batch < 10; $batch++) {
            $parts = $extras = [];
            for ($index = 1; $index <= 100; $index++) {
                $id = 10000 + $batch * 100 + $index;
                $parts[] = ['id' => $id, 'dealer_id' => $dealer->id, 'code' => sprintf('P%05d', $id), 'name' => 'Large part', 'stock' => 2, 'last_bought' => '2026-07-01'];
                $extras[] = ['id' => $id, 'cost_price' => 10, 'custom' => $payload];
            }
            DB::table('parts')->insert($parts);
            DB::table('parts_extras')->insert($extras);
        }
        unset($parts, $extras);
        Carbon::setTestNow('2026-08-15 12:00:00');
        $report = new Report(['dealer_id' => $dealer->id, 'section' => 'parts', 'fields' => ['code'], 'rules' => []]);
        gc_collect_cycles();
        memory_reset_peak_usage();
        $baseline = memory_get_usage(true);
        $runner = app(ReportRunner::class);
        $result = $runner->run($report, page: 2, perPage: 25, from: '2026-07-01', to: '2026-07-31');
        self::assertLessThan(16 * 1024 * 1024, memory_get_peak_usage(true) - $baseline, 'A page must not load all large part payloads for its summary.');
        self::assertSame(1000, $result['rows']->total());
        self::assertCount(25, $result['rows']->items());
        self::assertSame('P10026', $result['rows']->items()[0]['code']);
        self::assertSame(0.0, collect($result['summary'])->firstWhere('key', 'total_part_sales')['value']);
        $report->rules = [['title' => 'Status parts', 'value' => ['Current Stock']]];
        $current = $runner->run($report, perPage: 25);
        $cards = collect($current['summary'])->keyBy('key');
        self::assertSame(20000.0, $cards['stock_value']['value']);
        self::assertSame(1000.0, $cards['parts_in_stock']['value']);
        self::assertSame(7500.0, $cards['depreciated_value']['value']);
        self::assertSame(12500.0, $cards['accumulated_depreciation']['value']);
        Carbon::setTestNow();
    }

    public function test_stock_summary_batches_preserve_historical_costs_and_workshop_rounding(): void
    {
        $dealer = Dealer::factory()->create();
        $type = DB::table('vehicle_types')->insertGetId(['dealer_id' => $dealer->id, 'type' => 'used vehicle', 'name' => 'Retail']);
        $cost = DB::table('costs')->insertGetId(['dealer_id' => $dealer->id, 'name' => 'Admin', 'category' => 'Administration', 'category_key' => 'administration', 'description' => '', 'default_amount' => 0, 'vat_rate' => 23]);
        $vehicles = [];
        for ($id = 1000; $id <= 1300; $id++) {
            $vehicles[] = ['id' => $id, 'dealer_id' => $dealer->id, 'type_id' => $type, 'registration' => 'BATCH-'.$id, 'make_name' => 'Toyota', 'model_name' => 'Corolla', 'stock_number' => $id, 'status' => 'stock', 'purchase_price' => 1000, 'vat' => 100, 'date_bought' => '2026-08-01'];
        }
        DB::table('vehicles')->insert($vehicles);
        foreach ([[1000, 5, '2026-08-05'], [1300, 10, '2026-08-20']] as [$id, $amount, $date]) {
            DB::table('applied_costs')->insert(['dealer_id' => $dealer->id, 'vehicle_id' => $id, 'cost_id' => $cost, 'cost_category_key_snapshot' => 'administration', 'amount' => $amount, 'vat' => 0, 'date_applied' => $date, 'status' => 'active']);
        }
        $job = DB::table('job_cards')->insertGetId(['dealer_id' => $dealer->id, 'vehicle_id' => 1000, 'status' => 'closed', 'date' => '2026-08-05']);
        DB::table('job_cards_lines')->insert(['job_card_id' => $job, 'item_type' => 'part', 'item_id' => 1, 'qty' => 1, 'total' => 3.33, 'vat' => 13.5]);
        $report = new Report(['dealer_id' => $dealer->id, 'section' => 'stock', 'fields' => ['registration'], 'rules' => []]);
        $runner = app(ReportRunner::class);
        $first = $runner->run($report, perPage: 25);
        self::assertSame(301, $first['rows']->total());
        self::assertSame(270918.33, collect($first['summary'])->firstWhere('key', 'stock_value')['value']);
        self::assertSame($first['summary'], $runner->run($report, page: 12, perPage: 25)['summary']);
        $report->rules = [['title' => 'Current Stock Date', 'option' => '<=', 'value' => '2026-08-10']];
        $historical = $runner->run($report, perPage: 25);
        self::assertSame(270908.33, collect($historical['summary'])->firstWhere('key', 'stock_value')['value']);
    }

    public function test_sales_database_paginates_unique_contacts_after_filtering_matching_sales(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $a = Contact::query()->create(['dealer_id' => $dealer->id, 'first_name' => 'Ava', 'last_name' => 'One', 'email' => 'ava@example.test', 'phone_number' => '', 'mobile' => '', 'status' => 'active']);
        $b = Contact::query()->create(['dealer_id' => $dealer->id, 'first_name' => 'Ben', 'last_name' => 'Two', 'email' => 'ben@example.test', 'phone_number' => '', 'mobile' => '', 'status' => 'active']);
        foreach ([[$a, 'MATCH-OLD', '2026-07-05', $dealer], [$a, 'MATCH-NEW', '2026-07-15', $dealer], [$a, 'EXCLUDED', '2026-07-25', $dealer], [$b, 'MATCH-B', '2026-07-10', $dealer], [$b, 'MATCH-FOREIGN', '2026-07-30', $otherDealer]] as [$contact, $registration, $date, $owner]) {
            $vehicle = Vehicle::query()->create(['dealer_id' => $owner->id, 'registration' => $registration, 'make_name' => 'Toyota', 'model_name' => 'Corolla']);
            DB::table('sales')->insert(['dealer_id' => $owner->id, 'vehicle_id' => $vehicle->id, 'customer_id' => $contact->id, 'status' => 'sold', 'date' => $date]);
        }
        $report = new Report(['dealer_id' => $dealer->id, 'section' => 'sales database', 'fields' => ['first_name', 'registration'], 'rules' => [['field' => 'registration', 'operator' => 'contains', 'value' => 'MATCH-']]]);
        $runner = app(ReportRunner::class);
        $first = $runner->run($report, perPage: 1, from: '2026-07-01', to: '2026-07-31');
        $second = $runner->run($report, page: 2, perPage: 1, from: '2026-07-01', to: '2026-07-31');
        self::assertSame(2, $first['rows']->total());
        self::assertSame(['first_name' => 'Ava', 'registration' => 'MATCH-NEW'], $first['rows']->items()[0]);
        self::assertSame('MATCH-B', $second['rows']->items()[0]['registration']);
        self::assertSame(2.0, $first['summary'][0]['value']);
        self::assertSame($first['summary'], $second['summary']);
        self::assertSame(['MATCH-NEW', 'MATCH-B'], $runner->export($report, '2026-07-01', '2026-07-31')['rows']->pluck('registration')->all());
    }

    public function test_attendance_paginates_technicians_and_aggregates_overlapping_logs_without_double_counting_lines(): void
    {
        $dealer = Dealer::factory()->create(['lifts' => 2]);
        $a = $this->dealerUser($dealer, 'technician');
        $a->update(['name' => 'Alice']);
        $b = $this->dealerUser($dealer, 'technician');
        $b->update(['name' => 'Bob']);
        $other = $this->dealerUser(Dealer::factory()->create(), 'technician');
        $cost = DB::table('costs')->insertGetId(['dealer_id' => $dealer->id, 'name' => 'Labour', 'category' => 'Service Aftersales', 'category_key' => 'service_aftersales', 'description' => '', 'default_amount' => 100, 'vat_rate' => 0]);
        foreach ([$a, $b, $other] as $tech) {
            DB::table('target_hours')->insert(['dealer_id' => $tech->dealer_id, 'user_id' => $tech->id, 'type' => 'Available', 'start' => '2026-07-01 08:00:00', 'end' => '2026-07-01 16:00:00']);
            $job = DB::table('job_cards')->insertGetId(['dealer_id' => $tech->dealer_id, 'status' => 'closed', 'date' => '2026-07-01 10:00:00']);
            DB::table('job_cards_extras')->insert(['id' => $job, 'technician_id' => $tech->id]);
            foreach ([[1.5, 150], [0.5, 50]] as [$hours, $amount]) {
                DB::table('job_cards_lines')->insert(['job_card_id' => $job, 'item_type' => 'cost', 'item_id' => $cost, 'qty' => $hours, 'total' => $amount]);
            }
            DB::table('job_cards_lines')->insert(['job_card_id' => $job, 'item_type' => 'part', 'item_id' => 1, 'qty' => 1, 'total' => 90]);
            DB::table('schedule_time_logs')->insert(['job_card_id' => $job, 'user_id' => $tech->id, 'start' => '2026-07-01 09:00:00', 'end' => '2026-07-01 12:00:00']);
        }
        DB::table('target_hours')->insert(['dealer_id' => $dealer->id, 'user_id' => $a->id, 'type' => 'Available', 'start' => '2026-06-30 22:00:00', 'end' => '2026-07-01 00:00:00']);
        $report = new Report(['dealer_id' => $dealer->id, 'section' => 'attendance', 'fields' => ['technician', 'hours_attended', 'hours_clocked', 'hours_sold', 'productivity'], 'rules' => []]);
        $runner = app(ReportRunner::class);
        $result = $runner->run($report, perPage: 1, from: '2026-07-01', to: '2026-07-31');
        self::assertSame(2, $result['rows']->total());
        self::assertSame(['technician' => 'Alice', 'hours_attended' => 9.0, 'hours_clocked' => 3.0, 'hours_sold' => 2.0, 'productivity' => 66.67], $result['rows']->items()[0]);
        $cards = collect($result['summary'])->keyBy('key');
        self::assertSame(17.0, $cards['hours_attended']['value']);
        self::assertSame(6.0, $cards['hours_clocked']['value']);
        self::assertSame(4.0, $cards['hours_sold']['value']);
        self::assertSame(100.0, $cards['recovery_rate']['value']);
        self::assertSame($result['summary'], $runner->run($report, page: 2, perPage: 1, from: '2026-07-01', to: '2026-07-31')['summary']);
        $report->rules = [['title' => 'Technician', 'value' => [(string) $b->id]]];
        $filtered = $runner->run($report, from: '2026-07-01', to: '2026-07-31');
        self::assertSame(1, $filtered['rows']->total());
        self::assertSame('Bob', $filtered['rows']->items()[0]['technician']);
        self::assertSame(8.0, collect($filtered['summary'])->firstWhere('key', 'hours_attended')['value']);
    }

    public function test_tax_pagination_and_summary_preserve_signed_lines_excluded_vat_and_department_filters(): void
    {
        Schema::table('job_cards_lines', fn (Blueprint $table) => $table->decimal('gross_amount_snapshot', 14, 2)->nullable());
        $dealer = Dealer::factory()->create();
        $other = Dealer::factory()->create();
        $vat = DB::table('vat_types')->insertGetId(['dealer_id' => $dealer->id, 'name' => '23% VAT', 'rate' => 23]);
        $excluded = DB::table('vat_types')->insertGetId(['dealer_id' => $dealer->id, 'name' => 'Excluded', 'rate' => 23, 'include_in_tax_report' => false]);
        foreach ([[$dealer, 'invoice', $vat, 100, 23], [$dealer, 'credit_note', $vat, 20, 4.6], [$dealer, 'invoice', $excluded, 1000, 230], [$other, 'invoice', $vat, 9000, 2070]] as $index => [$owner, $kind, $vatId, $net, $tax]) {
            $sale = DB::table('parts_sales')->insertGetId(['dealer_id' => $owner->id, 'document_type' => $kind, 'number' => $index + 1, 'document_date' => '2026-07-01', 'added_by' => 'Test', 'customer_name_snapshot' => 'Customer']);
            DB::table('parts_sales_lines')->insert(['part_sale_id' => $sale, 'part_id' => 1, 'quantity' => 1, 'unit_price_net' => $net, 'unit_price_after_discount_net' => $net, 'net_amount' => $net, 'vat_amount' => $tax, 'gross_amount' => $net + $tax, 'vat_type_id' => $vatId, 'vat_rate' => 23, 'description_snapshot' => '<b>Part</b>', 'part_code_snapshot' => 'P']);
        }
        Vehicle::query()->create(['dealer_id' => $dealer->id, 'registration' => 'PURCHASE', 'make_name' => 'Toyota', 'model_name' => 'Corolla', 'date_bought' => '2026-07-02', 'purchase_price' => 123, 'vat' => 23, 'vat_type_id' => $vat]);
        $report = new Report(['dealer_id' => $dealer->id, 'section' => 'tax', 'fields' => ['reference', 'net_amount', 'vat_amount', 'description', 'operation'], 'rules' => []]);
        $runner = app(ReportRunner::class);
        $result = $runner->run($report, perPage: 1, from: '2026-07-01', to: '2026-07-31');
        self::assertSame(4, $result['rows']->total());
        self::assertSame('Part', $result['rows']->items()[0]['description']);
        $cards = collect($result['summary'])->keyBy('key');
        self::assertSame(23.0, $cards['vat_to_pay']['value']);
        self::assertSame(-27.6, $cards['vat_credits']['value']);
        self::assertSame(-4.6, $cards['vat_due']['value']);
        self::assertSame($result['summary'], $runner->run($report, page: 4, perPage: 1, from: '2026-07-01', to: '2026-07-31')['summary']);
        $report->rules = [['title' => 'Department', 'value' => ['Service Department']]];
        $service = $runner->run($report, from: '2026-07-01', to: '2026-07-31');
        self::assertSame(3, $service['rows']->total());
        self::assertSame(18.4, collect($service['summary'])->firstWhere('key', 'vat_due')['value']);
        $report->rules = [['title' => 'Department', 'value' => ['Sales Department']]];
        $sales = $runner->run($report, from: '2026-07-01', to: '2026-07-31');
        self::assertSame(1, $sales['rows']->total());
        self::assertSame('Vehicle Purchases', $sales['rows']->items()[0]['operation']);
        self::assertSame(-23.0, collect($sales['summary'])->firstWhere('key', 'vat_due')['value']);
    }

    public function test_after_sales_database_pages_keep_one_contact_and_the_latest_job_details(): void
    {
        Schema::table('job_cards_extras', function (Blueprint $table): void {
            $table->dateTime('next_service')->nullable();
            $table->integer('next_service_odometer')->nullable();
        });
        $dealer = Dealer::factory()->create();
        $other = Dealer::factory()->create();
        foreach ([[$dealer, 'Ava'], [$dealer, 'Ben'], [$other, 'Foreign']] as [$owner, $name]) {
            $contact = Contact::query()->create(['dealer_id' => $owner->id, 'first_name' => $name, 'last_name' => 'Customer', 'email' => '', 'phone_number' => '', 'xero_id' => 'CONTACT-'.$name]);
            foreach ([1, 2] as $number) {
                $job = DB::table('job_cards')->insertGetId(['dealer_id' => $owner->id, 'contact_id' => $contact->id, 'status' => 'closed', 'date' => '2026-07-0'.$number, 'number' => $number, 'xero_id' => 'JOB-'.$name.'-'.$number]);
                DB::table('job_cards_extras')->insert(['id' => $job]);
            }
        }
        $report = new Report(['dealer_id' => $dealer->id, 'section' => 'after sales database', 'fields' => ['first_name', 'job_number', 'xero_id'], 'rules' => []]);
        $runner = app(ReportRunner::class);
        $first = $runner->run($report, perPage: 1, from: '2026-07-01', to: '2026-07-31');
        $second = $runner->run($report, page: 2, perPage: 1, from: '2026-07-01', to: '2026-07-31');
        self::assertSame(2, $first['rows']->total());
        self::assertSame(['first_name' => 'Ben', 'job_number' => 2.0, 'xero_id' => 'JOB-Ben-2'], $first['rows']->items()[0]);
        self::assertSame('Ava', $second['rows']->items()[0]['first_name']);
        self::assertSame(2.0, $first['summary'][0]['value']);
        self::assertSame($first['summary'], $second['summary']);
    }

    public function test_booking_email_waits_for_confirmation_and_repeated_requests_do_not_duplicate_it(): void
    {
        $dealer = Dealer::factory()->create();
        $actor = User::factory()->forDealer($dealer)->create(['permissions' => 'administrator']);
        $technician = User::factory()->forDealer($dealer)->create(['permissions' => 'technician', 'type' => 'technician']);
        $job = JobCard::query()->create(['dealer_id' => $dealer->id, 'status' => 'active', 'number' => 90, 'registration' => 'BOOK', 'date' => now(), 'contact_name' => 'Customer', 'contact_email' => 'customer@example.test']);
        $template = EmailTemplate::query()->create(['dealer_id' => $dealer->id, 'name' => 'Workshop Booking', 'subject' => 'Booking', 'content' => 'Confirmed', 'status' => 'active']);
        Automation::query()->create(['dealer_id' => $dealer->id, 'title' => 'Confirm booking', 'section' => 'workshop scheduler', 'status' => 'active', 'rules' => [], 'actions' => [['title' => 'Send Email', 'value' => (string) $template->id, 'timing' => 'immediately']]]);
        $this->actingAs($actor)->post(route('app.scheduler.store'), ['job_card_id' => $job->id, 'technician_id' => $technician->id, 'start' => now()->addDay()->format('Y-m-d\TH:i'), 'length' => 60, 'details' => '', 'status' => 'active'])->assertSessionHasNoErrors()->assertSessionHas('booking_email_schedule_id');
        $entry = ScheduleEntry::query()->sole();
        $this->assertDatabaseCount('automation_scheduled_actions', 0);
        $this->post(route('app.scheduler.booking-email', $entry))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('automation_scheduled_actions', 1);
        $this->post(route('app.scheduler.booking-email', $entry))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('automation_scheduled_actions', 1);
        self::assertSame('pending', AutomationScheduledAction::query()->sole()->status);
        $other = User::factory()->forDealer(Dealer::factory()->create())->create(['permissions' => 'administrator']);
        $this->actingAs($other)->post(route('app.scheduler.booking-email', $entry))->assertNotFound();
    }

    public function test_performance_technician_hours_use_only_the_filtered_closed_job_cards(): void
    {
        $dealer = Dealer::factory()->create();
        $technician = User::factory()->forDealer($dealer)->create(['permissions' => 'technician', 'type' => 'technician']);
        $selected = JobCard::query()->create(['dealer_id' => $dealer->id, 'status' => 'closed', 'registration' => 'SELECTED', 'date' => '2026-08-20']);
        $excluded = JobCard::query()->create(['dealer_id' => $dealer->id, 'status' => 'closed', 'registration' => 'EXCLUDED', 'date' => '2026-08-20']);
        DB::table('schedule_time_logs')->insert([
            ['user_id' => $technician->id, 'job_card_id' => $selected->id, 'start' => '2026-07-31 10:00:00', 'end' => '2026-07-31 11:00:00'],
            ['user_id' => $technician->id, 'job_card_id' => $excluded->id, 'start' => '2026-08-01 10:00:00', 'end' => '2026-08-01 18:00:00'],
        ]);
        $rows = collect([(object) ['id' => $selected->id, 'technician_id' => $technician->id, 'hours_sold' => 2, 'parts_net' => 20, 'labour_net' => 80]]);
        $method = new \ReflectionMethod(DealerPerformanceMetrics::class, 'attendance');
        $result = $method->invoke(app(DealerPerformanceMetrics::class), $dealer->id, DateRange::make('2026-08-01', '2026-08-31'), $rows, $technician->id)->sole();
        self::assertEquals(1, $result['hours_clocked']);
        self::assertEquals(200, $result['productivity']);
    }

    private function queuedReportCsv(Report $report, User $user, array $filters = []): string
    {
        Queue::fake();
        Storage::fake('local');
        $response = $this->actingAs($user)->postJson(route('app.reports.exports.store', ['report' => $report->id] + $filters))->assertAccepted();
        $this->app->call([new GenerateReportExport($response->json('id')), 'handle']);

        return $this->get(route('app.report-exports.download', $response->json('id')))->assertOk()->streamedContent();
    }

    public function test_new_dealer_standard_reports_run_with_valid_fields_rules_and_stock_summary(): void
    {
        $this->travelTo(Carbon::parse('2026-10-20 12:00:00'));
        $admin = User::factory()->create([
            'admin_name' => 'Backoffice Admin', 'admin_status' => 'active',
            'can_access_admin' => true, 'admin_permissions' => ['*'],
        ]);
        $this->actingAs($admin, 'admin')->post(route('admin.dealers.store'), [
            'name' => 'New H2O Motors', 'first_name' => 'Ava', 'last_name' => 'Murphy',
            'email' => 'hello@newh2o.ie', 'contact_number' => '01 555 0100', 'status' => 'active', 'currency' => 'EUR',
        ])->assertSessionHasNoErrors();
        $dealer = Dealer::query()->where('email', 'hello@newh2o.ie')->firstOrFail();
        app(DealerContext::class)->set($dealer);
        $runner = app(ReportRunner::class);
        foreach (Report::query()->where('dealer_id', $dealer->id)->get() as $report) {
            $result = $runner->run($report);
            $this->assertSame([], $result['unmapped_fields'], $report->title);
            $this->assertSame([], $result['unmapped_rules'], $report->title);
            if ($report->title === 'Contact Report') {
                $this->assertSame(3, $result['rows']->total());
            }
            if ($report->title === 'Current Stock Parts Report') {
                $this->assertSame(0, $result['rows']->total());
                $this->assertContains('stock_value', array_column($result['summary'], 'key'));
            }
            if ($report->title === 'Parts Sold Report') {
                $this->assertSame('2026-12-01', $result['range']['from']);
                $this->assertSame('2026-12-31', $result['range']['to']);
            }
        }
        DB::table('parts')->where('dealer_id', $dealer->id)->update(['stock' => 1]);
        $stockReport = Report::query()->where('dealer_id', $dealer->id)->where('title', 'Current Stock Parts Report')->firstOrFail();
        $result = $runner->run($stockReport);
        $this->assertSame(1, $result['rows']->total());
        $this->assertSame(1.0, collect($result['summary'])->firstWhere('key', 'parts_in_stock')['value']);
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
            $table->string('contact_phone')->nullable();
            $table->string('xero_id')->nullable();
            $table->date('date_first_reg')->nullable();
        });
        Schema::table('job_cards_lines', function (Blueprint $table): void {
            $table->string('description')->nullable();
            $table->string('legacy_item_type', 20)->nullable();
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
            $table->string('technician_name')->nullable();
            $table->foreignId('approved_by_id')->nullable();
            $table->foreignId('send_to_approval_by_id')->nullable();
            $table->string('reference')->nullable();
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
