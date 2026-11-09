<?php

namespace Tests\Feature;

use App\Console\Commands\ImportLegacyDatabase;
use App\Models\Dealer;
use App\Models\JobCard;
use App\Models\User;
use App\Models\VehicleType;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use ReflectionMethod;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class LegacyNovemberSyncTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
        $this->travelTo(now()->setDate(2026, 11, 2)->setTime(12, 0));
    }

    public function test_dashboard_tracks_real_logins_income_and_latest_subscription_expiry_by_dealer(): void
    {
        $dealer = Dealer::factory()->create(['monthly_value' => '123.45']);
        $other = Dealer::factory()->create(['monthly_value' => '200.00']);
        Dealer::factory()->create(['monthly_value' => '900.00', 'status' => 'inactive']);
        $admin = User::factory()->create(['can_access_admin' => true, 'admin_status' => 'active', 'admin_permissions' => ['*']]);
        User::factory()->forDealer($dealer)->create(['date' => now()]);
        User::factory()->forDealer($dealer)->create(['date' => now()->subDay()]);
        User::factory()->forDealer($other)->create(['date' => now()->subMonth()]);
        $plan = DB::table('plans')->insertGetId(['product' => 'Trial', 'nickname' => 'Drip - Trial']);
        DB::table('subscriptions')->insert(['dealer_id' => $dealer->id, 'plan_id' => $plan, 'period_end' => now()->addDays(5), 'status' => 'active']);
        $latest = DB::table('subscriptions')->insertGetId(['dealer_id' => $dealer->id, 'plan_id' => $plan, 'trial_end' => now()->addDays(20), 'status' => 'trialing']);
        $dealer->update(['subscription_id' => $latest]);
        $this->actingAs($admin, 'admin')->get(route('admin.dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('metrics.weekly_users', 1)->where('metrics.monthly_users', 2)->where('metrics.demo_dealers', 1)
            ->where('metrics.monthly_income', 323.45)->has('expiring_subscriptions', 1)->where('expiring_subscriptions.0.days', 20));
        $this->get(route('admin.dashboard', ['dealer_id' => $other->id]))->assertInertia(fn (Assert $page) => $page
            ->where('metrics.weekly_users', 0)->where('metrics.monthly_users', 0)->where('metrics.monthly_income', 200)->has('expiring_subscriptions', 0));
        $this->get(route('admin.users.index', ['dealer_id' => $dealer->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('users.data', 2)->where('users.data.0.dealer_id', $dealer->id));
    }

    public function test_admin_activity_and_demo_list_exclude_inactive_dealers(): void
    {
        $dealer = Dealer::factory()->create();
        $inactive = Dealer::factory()->create(['status' => 'inactive']);
        $admin = User::factory()->create(['can_access_admin' => true, 'admin_status' => 'active', 'admin_permissions' => ['*']]);
        $user = User::factory()->forDealer($dealer)->create(['name' => 'Creator', 'date' => now()]);
        User::factory()->forDealer($inactive)->create(['date' => now()]);
        DB::table('vehicles')->insert(['dealer_id' => $dealer->id, 'registration' => 'TEST', 'make_name' => 'Kia', 'model_name' => 'Rio', 'added_by' => 'Creator', 'created_date' => '2026-11-01 10:00:00']);
        DB::table('vehicles')->insert(['dealer_id' => $inactive->id, 'registration' => 'TEST', 'make_name' => 'Kia', 'model_name' => 'Rio', 'added_by' => 'Creator', 'created_date' => '2026-11-02 10:00:00']);
        DB::table('job_cards')->insert(['dealer_id' => $dealer->id, 'created_by' => 'Creator', 'created_date' => '2026-11-01 11:00:00', 'registration' => 'TEST']);
        $plan = DB::table('plans')->insertGetId(['product' => 'Trial', 'nickname' => 'Drip - Trial']);
        DB::table('subscriptions')->insert(['dealer_id' => $dealer->id, 'plan_id' => $plan, 'period_start' => now(), 'period_end' => now()->addDays(90), 'status' => 'active']);
        $this->actingAs($admin, 'admin')->get(route('admin.dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('metrics.weekly_users', 1)->has('dealers', 1)->has('demo_dealers', 1));
        $this->get(route('admin.users.index', ['dealer_id' => $dealer->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('users.data.0.id', $user->id)->where('users.data.0.last_vehicle_created', '2026-11-01 10:00:00')->where('users.data.0.last_job_card_created', '2026-11-01 11:00:00'));
    }

    public function test_vehicle_account_codes_choose_the_scheme_then_legacy_then_dealer_default(): void
    {
        $type = new VehicleType(['xero_p_code' => ' 300 ', 'xero_s_code' => '200', 'xero_purchase_margin_code' => '310',
            'xero_sales_qualifying_code' => '220']);
        self::assertSame('310', $type->xeroCode('purchase', 'margin', '999'));
        self::assertSame('300', $type->xeroCode('purchase', 'qualifying', '999'));
        self::assertSame('220', $type->xeroCode('sales', 'qualifying', '999'));
        self::assertSame('200', $type->xeroCode('sales', 'margin', '999'));
        self::assertSame('999', (new VehicleType)->xeroCode('sales', 'margin', '999'));
    }

    public function test_import_aliases_and_archived_job_status_preserve_legacy_data(): void
    {
        Schema::create('job_cards_logs', function (Blueprint $table): void {
            $table->id();
            $table->integer('job_card_id');
            $table->integer('dealer_id');
            $table->string('event');
            $table->dateTime('date');
            $table->text('new_data')->nullable();
        });
        (require database_path('migrations/2026_11_02_130000_prepare_legacy_xero_code_aliases.php'))->up();
        $dealer = Dealer::factory()->create();
        $type = VehicleType::query()->create(['dealer_id' => $dealer->id, 'name' => 'Retail', 'type' => 'used vehicle',
            'xero_purchase_margin_code' => 'old', 'legacy_xero_purchase_margin_code' => 'new']);
        $job = JobCard::query()->create(['dealer_id' => $dealer->id, 'status' => 'archived', 'registration' => 'ARCHIVED', 'date' => now()]);
        DB::table('job_cards_logs')->insert(['job_card_id' => $job->id, 'dealer_id' => $dealer->id, 'event' => 'archived', 'date' => now(), 'new_data' => '{"jobStatus":"awaiting approval"}']);
        (require database_path('migrations/2026_11_02_131000_normalize_latest_legacy_fields.php'))->up();
        self::assertSame('new', $type->fresh()->xero_purchase_margin_code);
        self::assertSame('awaiting approval', $job->fresh()->status);
        self::assertTrue($job->fresh()->archived);
        $method = new ReflectionMethod(ImportLegacyDatabase::class, 'columnName');
        self::assertSame('legacy_xero_purchase_margin_code', $method->invoke(new ImportLegacyDatabase, 'sys_dealer_vehicle_type', 'typeXeroPCodeMargin', ['data_type' => 'varchar'], null, null));
    }
}
