<?php

namespace Tests\Feature;

use App\Analytics\DateRange;
use App\Analytics\DealerDashboardMetrics;
use App\Models\Dealer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class DealerDashboardTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
        $this->travelTo(CarbonImmutable::parse('2026-10-07 12:00:00', 'Europe/Dublin'));
        Schema::create('job_card_work_categories', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('dealer_id')->nullable();
            $table->string('name');
            $table->string('status')->default('active');
        });
        Schema::table('job_cards', function (Blueprint $table): void {
            $table->unsignedBigInteger('job_card_work_category_id')->nullable();
            $table->date('closure_document_date')->nullable();
        });
        Schema::table('job_cards_lines', function (Blueprint $table): void {
            $table->decimal('total', 14, 2)->default(0);
            $table->decimal('net_amount_snapshot', 14, 2)->nullable();
            $table->string('code')->default('');
        });
        Schema::create('job_cards_extras', function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->primary();
            $table->unsignedBigInteger('technician_id')->default(0);
        });
        Schema::create('target_hours', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('dealer_id');
            $table->unsignedBigInteger('user_id');
            $table->dateTime('start');
            $table->dateTime('end');
            $table->string('type');
            $table->string('description')->nullable();
        });
        Schema::create('schedule_time_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('job_card_id');
            $table->dateTime('start');
            $table->dateTime('end')->nullable();
        });
        Schema::create('schedules', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('dealer_id');
            $table->unsignedBigInteger('job_id');
            $table->unsignedBigInteger('user_id');
            $table->dateTime('start');
            $table->string('status');
        });
    }

    public function test_dashboard_defaults_to_this_month_and_returns_every_legacy_section_without_nan(): void
    {
        $dealer = Dealer::factory()->create();
        $user = User::factory()->forDealer($dealer)->create(['type' => 'administrator', 'permissions' => 'administrator']);
        $this->actingAs($user)->get('/app')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('App/Dashboard')->where('range.from', '2026-10-01')->where('range.to', '2026-10-31')
            ->has('date_presets', 6)->has('dashboard.current_stock')->has('dashboard.sold_stock')
            ->has('dashboard.job_cards')->has('dashboard.parts')->has('dashboard.closed_pipeline')
            ->has('dashboard.technicians.rows', 1)->where('dashboard.technicians.rows.0.name', 'Parts Only')
            ->has('dashboard.salespeople.rows', 0)->where('dashboard.job_cards.productivity', 0)
            ->where('dashboard.parts.job_card_margin', 0));
        $this->actingAs($user)->get('/app?from=2026-09-01&to=2026-09-30')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('range.from', '2026-09-01')->where('range.to', '2026-09-30'));
        $this->actingAs($user)->get('/app?from=2026-10-31&to=2026-10-01')->assertSessionHasErrors('to');
    }

    public function test_stock_flags_sold_categories_and_financial_snapshots_are_respected(): void
    {
        $dealer = Dealer::factory()->create();
        $other = Dealer::factory()->create();
        $used = $this->category($dealer, 'Used');
        $excluded = $this->category($dealer, 'Excluded', [
            'include_current_stock_calc' => false, 'include_days_in_stock_calc' => false,
            'include_vehicle_stock_calc' => false, 'include_retail_average_calc' => false, 'include_sold_days_in_stock_calc' => false,
        ]);
        $this->category($dealer, 'Empty');
        $stock = $this->vehicle($dealer, ['type_id' => $used, 'date_bought' => '2026-10-02 11:00:00', 'purchase_price' => 1200, 'vat' => 200]);
        $this->vehicle($dealer, ['type_id' => $used, 'status' => 'awaiting invoice']);
        $this->vehicle($dealer, ['type_id' => $excluded, 'status' => 'awaiting approval', 'purchase_price' => 9000]);
        $this->vehicle($other, ['purchase_price' => 99999]);
        DB::table('vehicle_extras')->insert(['id' => $stock, 'advertise' => 'yes']);
        $recon = $this->cost($dealer, 'reconditioning');
        $tax = $this->cost($dealer, 'taxes_and_charges');
        foreach ([[$recon, 100, 'active'], [$tax, 500, 'active'], [$recon, 300, 'deleted']] as [$cost, $amount, $status]) {
            DB::table('applied_costs')->insert(['dealer_id' => $dealer->id, 'vehicle_id' => $stock, 'cost_id' => $cost, 'amount' => $amount, 'status' => $status, 'date_applied' => '2026-10-02 12:00:00']);
        }
        $job = $this->job($dealer, ['vehicle_id' => $stock, 'date' => '2026-09-01 12:00:00']);
        $this->line($job, 1, 'part', 2, 40);
        $warranty = $this->job($dealer, ['vehicle_id' => $stock, 'warranty_partner_id' => 99]);
        $this->line($warranty, 1, 'part', 1, 500);
        $vehicle = $this->vehicle($dealer, ['status' => 'sold', 'type_id' => $used]);
        $sale = $this->sale($dealer, $vehicle, ['net_profit' => 999, 'days' => 20, 'finance_subsidy' => 150]);
        DB::table('sale_financials')->insert(['sale_id' => $sale, 'dealer_id' => $dealer->id, 'actual_net_profit' => 200, 'invoice_net' => 1000]);
        $this->sale($dealer, $this->vehicle($dealer, ['status' => 'sold', 'type_id' => $excluded]), ['net_profit' => 50, 'days' => 200]);
        $this->sale($dealer, $vehicle, ['date' => '2026-09-30 22:59:59', 'net_profit' => 10000]);
        $this->sale($other, $this->vehicle($other, ['status' => 'sold']), ['net_profit' => 10000]);
        $data = $this->metrics($dealer);
        $this->assertSame(3, $data['current_stock']['units']);
        $this->assertSame(1, $data['current_stock']['awaiting_invoice']);
        $this->assertSame(5, $data['current_stock']['average_days']);
        $this->assertEquals(1140, $data['current_stock']['value_net']);
        $this->assertSame(1, $data['current_stock']['advertised']);
        $categories = collect($data['current_stock']['categories'])->keyBy('name');
        $this->assertSame(2, $categories['Used']['units']);
        $this->assertSame(0, $categories['Empty']['units']);
        $this->assertSame(0, $categories['Excluded']['units']);
        $this->assertSame(1, $data['sold_stock']['units']);
        $this->assertEquals(250, $data['sold_stock']['actual_net_profit']);
        $this->assertEquals(350, $data['sold_stock']['retail_average_profit']);
        $this->assertEquals(20, $data['sold_stock']['average_days']);
        $this->assertEquals(100, $data['sold_stock']['finance_penetration']);
        $this->assertEquals(150, $data['sold_stock']['finance_subsidy']);
        $this->assertDatabaseHas('sales', ['id' => $sale, 'net_profit' => 999]);
        $this->assertDatabaseHas('sale_financials', ['sale_id' => $sale, 'actual_net_profit' => 200]);
    }

    public function test_closing_stock_keeps_vehicles_sold_in_a_later_period(): void
    {
        $dealer = Dealer::factory()->create();
        $type = $this->category($dealer, 'Used');
        $laterSale = $this->vehicle($dealer, [
            'type_id' => $type, 'status' => 'sold', 'date_bought' => '2026-09-20 11:00:00',
            'purchase_price' => 1200, 'vat' => 200,
        ]);
        $this->sale($dealer, $laterSale);
        $alreadySold = $this->vehicle($dealer, ['type_id' => $type, 'status' => 'sold', 'date_bought' => '2026-09-01 11:00:00']);
        $this->sale($dealer, $alreadySold, ['date' => '2026-09-30 12:00:00']);
        $this->vehicle($dealer, ['type_id' => $type, 'status' => 'stock']);

        $data = app(DealerDashboardMetrics::class)->build($dealer->id, DateRange::make('2026-09-01', '2026-09-30'));
        $this->assertSame(1, $data['current_stock']['units']);
        $this->assertSame(10, $data['current_stock']['average_days']);
        $this->assertEquals(1000, $data['current_stock']['value_net']);
    }

    public function test_workshop_parts_pipeline_and_technician_totals_match_the_legacy_scope(): void
    {
        $dealer = Dealer::factory()->create(['parts_depreciation' => ['Days Period 1' => 30, 'Percentage Period 1' => 10, 'Days Period 2' => 90, 'Percentage Period 2' => 50]]);
        $other = Dealer::factory()->create();
        $tech = User::factory()->forDealer($dealer)->create(['name' => 'Past technician', 'type' => 'technician', 'permissions' => 'technician', 'status' => 'inactive']);
        $labour = $this->cost($dealer, 'service_aftersales');
        $recon = $this->cost($dealer, 'reconditioning');
        $part = DB::table('parts')->insertGetId(['dealer_id' => $dealer->id, 'code' => 'P1', 'name' => 'Part', 'stock' => 10, 'last_bought' => '2026-10-01 12:00:00']);
        DB::table('parts_extras')->insert(['id' => $part, 'cost_price' => 60, 'price' => 100]);
        $pipeline = DB::table('job_card_work_categories')->insertGetId(['dealer_id' => $dealer->id, 'name' => 'Retail closed']);
        $internal = $this->job($dealer);
        $retail = $this->job($dealer, ['contact_id' => 77, 'closed_work_category_id' => $pipeline]);
        $zero = $this->job($dealer, ['total' => 0]);
        foreach ([$internal, $retail, $zero] as $job) {
            DB::table('job_cards_extras')->insert(['id' => $job, 'technician_id' => $tech->id]);
        }
        $this->line($internal, $labour, 'cost', 2, 200);
        $this->line($retail, $labour, 'cost', 3, 300);
        $this->line($internal, $recon, 'cost', 1, 50, ['code' => 'Reconditioning']);
        $this->line($retail, $recon, 'cost', 1, 80, ['code' => 'Reconditioning']);
        $this->line($internal, $part, 'part', 2, 200);
        $this->line($retail, $part, 'part', 3, 300);
        $this->line($retail, 0, 'part', 1, 25);
        $this->line($zero, $part, 'part', 1, 100);
        $outside = $this->job($dealer, ['date' => '2026-11-01 00:00:00']);
        $this->line($outside, $labour, 'cost', 99, 9900);
        $foreign = $this->job($other);
        $this->line($foreign, $labour, 'cost', 99, 9900);
        $this->job($dealer, ['status' => 'active']);
        $this->job($dealer, ['status' => 'active', 'total' => 0]);
        $this->job($dealer, ['status' => 'awaiting approval']);
        foreach ([['Available', 'Available', 8], ['Other', 'Holiday', 1], ['Other', 'Unavailable', 1]] as [$type, $description, $hours]) {
            DB::table('target_hours')->insert(['dealer_id' => $dealer->id, 'user_id' => $tech->id, 'type' => $type, 'description' => $description, 'start' => '2026-10-05 08:00:00', 'end' => '2026-10-05 '.sprintf('%02d:00:00', 8 + $hours)]);
        }
        DB::table('schedule_time_logs')->insert([
            ['user_id' => $tech->id, 'job_card_id' => $internal, 'start' => '2026-09-30 08:00:00', 'end' => '2026-09-30 10:00:00'],
            ['user_id' => $tech->id, 'job_card_id' => $retail, 'start' => '2026-10-05 08:00:00', 'end' => '2026-10-05 10:00:00'],
            ['user_id' => $tech->id, 'job_card_id' => $retail, 'start' => '2026-10-05 10:00:00', 'end' => null],
            ['user_id' => $tech->id, 'job_card_id' => $outside, 'start' => '2026-10-05 08:00:00', 'end' => '2026-10-05 18:00:00'],
        ]);
        foreach (['invoice', 'credit_note', 'quote'] as $type) {
            $sale = DB::table('parts_sales')->insertGetId(['dealer_id' => $dealer->id, 'document_type' => $type, 'status' => $type === 'quote' ? 'draft' : 'posted', 'document_date' => '2026-10-05', 'added_by' => 'Test', 'customer_name_snapshot' => 'Test']);
            DB::table('parts_sales_lines')->insert(['part_sale_id' => $sale, 'part_id' => $part, 'quantity' => 2, 'unit_price_net' => 100, 'unit_price_after_discount_net' => 100, 'description_snapshot' => 'Part', 'part_code_snapshot' => 'P1', 'net_amount' => 200]);
        }
        $data = $this->metrics($dealer);
        $this->assertEquals(5, $data['job_cards']['hours_sold']);
        $this->assertEquals(500, $data['job_cards']['labour_sales']);
        $this->assertEquals(100, $data['job_cards']['recovery_rate']);
        $this->assertSame(2, $data['job_cards']['closed_job_cards']);
        $this->assertSame(1, $data['job_cards']['active_job_cards']);
        $this->assertEquals(50, $data['job_cards']['reconditioning_internal']);
        $this->assertEquals(80, $data['job_cards']['reconditioning_retail']);
        $this->assertEquals(62.5, $data['job_cards']['efficiency']);
        $this->assertEquals(125, $data['job_cards']['productivity']);
        $this->assertEquals(50, $data['job_cards']['utilisation']);
        $techRow = $data['technicians']['rows'][0];
        $this->assertSame($tech->id, $techRow['id']);
        $this->assertEquals(6, $techRow['hours_available']);
        $this->assertEquals(4, $techRow['hours_clocked']);
        $this->assertSame(3, $techRow['job_cards']);
        $this->assertEquals(100, $techRow['parts_per_hour']);
        $this->assertEquals(200, $techRow['lost_opportunity']);
        $this->assertEquals(71.43, $techRow['capacity_utilisation']);
        $this->assertEquals(500, $data['closed_pipeline']['totals']['parts']);
        $this->assertEquals(2, $data['closed_pipeline']['totals']['jobs']);
        $this->assertEquals(100, $data['closed_pipeline']['totals']['hours_percent']);
        $retailPipeline = collect($data['closed_pipeline']['rows'])->firstWhere('name', 'Retail closed');
        $this->assertEquals(4.8, $retailPipeline['available']);
        $this->assertEquals(62.5, $retailPipeline['efficiency']);
        $this->assertEquals(41.67, $retailPipeline['utilisation']);
        $this->assertEquals(150, $retailPipeline['productivity']);
        $this->assertEquals(71.43, $retailPipeline['capacity_utilisation']);
        $parts = $data['parts'];
        $this->assertEquals(625, $parts['job_card_sales']);
        $this->assertEquals(325, $parts['retail_job_card_sales']);
        $this->assertEquals(300, $parts['internal_job_card_sales']);
        $this->assertEquals(0, $parts['counter_sales']);
        $this->assertEquals(625, $parts['total_sales']);
        $this->assertEquals(40, $parts['job_card_margin']);
        $this->assertEquals(0, $parts['counter_margin']);
        $this->assertEquals(600, $parts['stock_value']);
        $this->assertEquals(540, $parts['depreciated_value']);
        $this->assertEquals(60, $parts['accumulated_depreciation']);
        $previous = app(DealerDashboardMetrics::class)->build($dealer->id, DateRange::make('2026-09-01', '2026-09-30'));
        $this->assertEquals($parts['depreciated_value'], $previous['parts']['depreciated_value']);
    }

    public function test_staff_tables_include_more_than_ten_people_and_inactive_historical_salespeople(): void
    {
        $dealer = Dealer::factory()->create();
        $category = $this->category($dealer, 'Used');
        for ($index = 0; $index < 12; $index++) {
            $person = User::factory()->forDealer($dealer)->create(['type' => 'sales executive', 'permissions' => 'sales executive', 'status' => $index === 0 ? 'inactive' : 'active']);
            $vehicle = $this->vehicle($dealer, ['status' => 'sold', 'type_id' => $category]);
            $this->sale($dealer, $vehicle, ['salesperson_id' => $person->id, 'net_profit' => 100, 'days' => 10, 'finance_subsidy' => 25]);
            $tech = User::factory()->forDealer($dealer)->create(['type' => 'technician', 'permissions' => 'technician']);
            DB::table('target_hours')->insert(['dealer_id' => $dealer->id, 'user_id' => $tech->id, 'type' => 'Available', 'start' => '2026-10-05 08:00:00', 'end' => '2026-10-05 16:00:00']);
        }
        $data = $this->metrics($dealer);
        $this->assertCount(12, $data['salespeople']['rows']);
        $this->assertCount(13, $data['technicians']['rows']);
        $this->assertEquals(12, $data['salespeople']['totals']['units']);
        $this->assertEquals(1200, $data['salespeople']['totals']['profit']);
        $this->assertEquals(100, $data['salespeople']['totals']['average_profit']);
        $this->assertEquals(100, $data['salespeople']['totals']['finance_penetration']);
        $this->assertEquals(96, $data['technicians']['totals']['workshop_hours']);
    }

    public function test_salesperson_finance_penetration_uses_all_their_units_including_trade_sales(): void
    {
        $dealer = Dealer::factory()->create();
        $person = User::factory()->forDealer($dealer)->create(['type' => 'sales executive', 'permissions' => 'sales executive']);
        foreach (['used vehicle', 'trade vehicle'] as $type) {
            $category = $this->category($dealer, $type, ['include_retail_average_calc' => $type === 'used vehicle']);
            $vehicle = $this->vehicle($dealer, ['status' => 'sold', 'type' => $type, 'type_id' => $category]);
            $this->sale($dealer, $vehicle, ['salesperson_id' => $person->id, 'finance_subsidy' => $type === 'used vehicle' ? 100 : 0]);
        }
        $data = $this->metrics($dealer);
        $this->assertEquals(50, $data['salespeople']['rows'][0]['finance_penetration']);
        $this->assertEquals(100, $data['sold_stock']['finance_penetration']);
    }

    public function test_parts_margins_use_the_actual_line_revenue_and_subtract_credit_note_quantities(): void
    {
        $dealer = Dealer::factory()->create();
        $part = DB::table('parts')->insertGetId(['dealer_id' => $dealer->id, 'code' => 'MARGIN', 'name' => 'Discounted part']);
        DB::table('parts_extras')->insert(['id' => $part, 'price' => 999, 'cost_price' => 30]);
        $job = $this->job($dealer);
        $this->line($job, $part, 'part', 2, 100);
        foreach ([['invoice', 2, 150], ['credit_note', 1, 50], ['quote', 10, 1000]] as [$type, $qty, $net]) {
            $sale = DB::table('parts_sales')->insertGetId(['dealer_id' => $dealer->id, 'document_type' => $type, 'status' => $type === 'quote' ? 'draft' : 'posted', 'document_date' => '2026-10-05', 'added_by' => 'Test', 'customer_name_snapshot' => 'Test']);
            DB::table('parts_sales_lines')->insert(['part_sale_id' => $sale, 'part_id' => $part, 'quantity' => $qty, 'unit_price_net' => 75, 'unit_price_after_discount_net' => 75, 'description_snapshot' => 'Part', 'part_code_snapshot' => 'MARGIN', 'net_amount' => $net]);
        }
        $data = $this->metrics($dealer)['parts'];
        $this->assertEquals(100, $data['counter_sales']);
        $this->assertEquals(70, $data['counter_margin']);
        $this->assertEquals(40, $data['job_card_margin']);
        DB::table('parts_extras')->where('id', $part)->update(['price' => 10000]);
        $this->assertEquals($data['counter_margin'], $this->metrics($dealer)['parts']['counter_margin']);
        $inactive = DB::table('parts')->insertGetId(['dealer_id' => $dealer->id, 'status' => 'inactive', 'code' => 'OLD', 'name' => 'Archived catalogue part']);
        $this->line($job, $inactive, 'part', 1, 500);
        $invoice = DB::table('parts_sales')->where('document_type', 'invoice')->value('id');
        DB::table('parts_sales_lines')->insert(['part_sale_id' => $invoice, 'part_id' => $inactive, 'quantity' => 1, 'unit_price_net' => 200, 'unit_price_after_discount_net' => 200, 'description_snapshot' => 'Old part', 'part_code_snapshot' => 'OLD', 'net_amount' => 200]);
        $updated = $this->metrics($dealer)['parts'];
        $this->assertEquals(300, $updated['counter_sales']);
        $this->assertEquals(70, $updated['counter_margin']);
        $this->assertEquals(40, $updated['job_card_margin']);
    }

    private function metrics(Dealer $dealer): array
    {
        return app(DealerDashboardMetrics::class)->build($dealer->id, DateRange::make('2026-10-01', '2026-10-31'));
    }

    private function category(Dealer $dealer, string $name, array $attributes = []): int
    {
        return DB::table('vehicle_types')->insertGetId(array_merge(['dealer_id' => $dealer->id, 'name' => $name, 'type' => 'used vehicle'], $attributes));
    }

    private function vehicle(Dealer $dealer, array $attributes = []): int
    {
        return DB::table('vehicles')->insertGetId(array_merge(['dealer_id' => $dealer->id, 'registration' => 'TEST', 'make_name' => 'Ford', 'model_name' => 'Focus', 'date_bought' => '2026-10-02 11:00:00'], $attributes));
    }

    private function sale(Dealer $dealer, int $vehicle, array $attributes = []): int
    {
        return DB::table('sales')->insertGetId(array_merge(['dealer_id' => $dealer->id, 'vehicle_id' => $vehicle, 'status' => 'sold', 'date' => '2026-10-05 12:00:00'], $attributes));
    }

    private function job(Dealer $dealer, array $attributes = []): int
    {
        return DB::table('job_cards')->insertGetId(array_merge(['dealer_id' => $dealer->id, 'status' => 'closed', 'total' => 100, 'date' => '2026-10-05 12:00:00'], $attributes));
    }

    private function cost(Dealer $dealer, string $category): int
    {
        return DB::table('costs')->insertGetId(['dealer_id' => $dealer->id, 'category_key' => $category, 'category' => $category, 'name' => $category, 'description' => '', 'default_amount' => 0, 'vat_rate' => 0]);
    }

    private function line(int $job, int $item, string $type, float $quantity, float $net, array $attributes = []): void
    {
        DB::table('job_cards_lines')->insert(array_merge(['job_card_id' => $job, 'item_id' => $item, 'item_type' => $type, 'qty' => $quantity, 'total' => 999, 'net_amount_snapshot' => $net], $attributes));
    }
}
