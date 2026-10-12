<?php

namespace Tests\Feature;

use App\Analytics\DateRange;
use App\Analytics\DealerPerformanceMetrics;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Cost;
use App\Models\Dealer;
use App\Models\JobCard;
use App\Models\JobCardTemplate;
use App\Models\JobCardWorkCategory;
use App\Models\Part;
use App\Models\Sale;
use App\Models\ScheduleEntry;
use App\Models\ScheduleTimeLog;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesJobCardWorkflowSchema;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class WorkshopAdministrationTest extends TestCase
{
    use CreatesJobCardWorkflowSchema;
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
        $this->createWorkflowSchema();
        Schema::create('job_card_work_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('legacy_dealer_id')->nullable();
            $table->string('status')->default('active');
        });
        (require database_path('migrations/2026_10_06_100000_add_client_workshop_features.php'))->up();
        (require database_path('migrations/2026_10_06_110000_add_workshop_categories.php'))->up();
        Schema::table('job_cards', function (Blueprint $table): void {
            foreach (['closure_net_total', 'closure_vat_total', 'closure_gross_total', 'closure_parts_cost_net'] as $column) {
                $table->decimal($column, 14, 2)->nullable();
            }
            $table->date('closure_document_date')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->unsignedBigInteger('closed_by_user_id')->nullable();
            $table->timestamp('submitted_for_approval_at')->nullable();
        });
        Schema::table('job_cards_extras', function (Blueprint $table): void {
            $table->unsignedBigInteger('approved_by_id')->nullable();
            $table->unsignedBigInteger('send_to_approval_by_id')->nullable();
        });
        Schema::table('job_cards_lines', function (Blueprint $table): void {
            foreach (['net_amount_snapshot', 'vat_amount_snapshot', 'gross_amount_snapshot'] as $column) {
                $table->decimal($column, 14, 2)->nullable();
            }
        });
        Schema::create('target_hours', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('dealer_id');
            $table->unsignedBigInteger('user_id');
            $table->dateTime('start');
            $table->dateTime('end');
            $table->string('type');
        });
    }

    private function user(Dealer $dealer, string $role = 'service manager'): User
    {
        return User::factory()->forDealer($dealer)->create(['type' => $role, 'permissions' => $role]);
    }

    private function job(Dealer $dealer): JobCard
    {
        return JobCard::query()->create(['dealer_id' => $dealer->id, 'status' => 'active', 'number' => 123, 'registration' => '162D1234', 'date' => '2026-10-01 09:00:00', 'contact_name' => 'Customer', 'total' => '100.00']);
    }

    public function test_manager_can_add_correct_remove_time_with_audit_and_overlap_protection(): void
    {
        $dealer = Dealer::factory()->create();
        $manager = $this->user($dealer);
        $tech = $this->user($dealer, 'technician');
        $job = $this->job($dealer);
        $this->actingAs($manager);
        $payload = ['user_id' => $tech->id, 'start' => '2026-10-01T09:00', 'end' => '2026-10-01T10:00', 'reason' => 'Forgot to start timer'];
        $this->post(route('app.job-cards.time.store', $job), $payload)->assertSessionHasNoErrors();
        $log = ScheduleTimeLog::query()->sole();
        $this->post(route('app.job-cards.time.store', $job), [...$payload, 'start' => '2026-10-01T09:30'])->assertSessionHasErrors('start');
        $this->put(route('app.job-cards.time.update', [$job, $log]), [...$payload, 'end' => '2026-10-01T10:30', 'reason' => 'Corrected finish'])->assertSessionHasNoErrors();
        self::assertEquals(90, $log->refresh()->start->diffInMinutes($log->end));
        $this->delete(route('app.job-cards.time.destroy', [$job, $log]), ['reason' => 'Duplicate interval'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('schedule_time_logs', 0);
        self::assertEquals(['time_added', 'time_corrected', 'time_removed'], $job->activities()->orderBy('id')->pluck('action')->all());
        $this->actingAs($this->user($dealer, 'service advisor'))->post(route('app.job-cards.time.store', $job), $payload)->assertForbidden();
    }

    public function test_time_rejects_foreign_technicians_future_intervals_and_running_timer_edits(): void
    {
        $dealer = Dealer::factory()->create();
        $job = $this->job($dealer);
        $tech = $this->user($dealer, 'technician');
        $other = $this->user(Dealer::factory()->create(), 'technician');
        $this->actingAs($this->user($dealer));
        $payload = ['user_id' => $other->id, 'start' => '2026-10-01T09:00', 'end' => '2026-10-01T10:00', 'reason' => 'Correction'];
        $this->post(route('app.job-cards.time.store', $job), $payload)->assertNotFound();
        $payload['user_id'] = $tech->id;
        $this->post(route('app.job-cards.time.store', $job), [...$payload, 'end' => '2099-01-01T10:00'])->assertSessionHasErrors('end');
        $log = ScheduleTimeLog::query()->create(['job_card_id' => $job->id, 'user_id' => $tech->id, 'start' => '2026-10-01 09:00:00', 'end' => null, 'updated_by_id' => $tech->id, 'status' => 'in_progress']);
        $this->put(route('app.job-cards.time.update', [$job, $log]), $payload)->assertSessionHasErrors('user_id');
        $this->delete(route('app.job-cards.time.destroy', [$job, $log]), ['reason' => 'Remove'])->assertSessionHasErrors('reason');
        $this->assertDatabaseCount('schedule_time_logs', 1);
    }

    public function test_archive_retains_financials_blocks_edits_and_requires_stopped_timers(): void
    {
        $dealer = Dealer::factory()->create();
        $job = $this->job($dealer);
        $tech = $this->user($dealer, 'technician');
        $this->actingAs($this->user($dealer));
        $log = ScheduleTimeLog::query()->create(['job_card_id' => $job->id, 'user_id' => $tech->id, 'start' => now(), 'updated_by_id' => $tech->id, 'status' => 'in_progress']);
        $this->patch(route('app.job-cards.archive', $job), ['archived' => true])->assertSessionHasErrors('archived');
        $log->update(['end' => now(), 'status' => 'paused']);
        $this->patch(route('app.job-cards.archive', $job), ['archived' => true])->assertSessionHasNoErrors();
        self::assertSame('100.00', $job->refresh()->total);
        self::assertTrue($job->archived);
        $this->get(route('app.job-cards.edit', $job))->assertForbidden();
        $this->get(route('app.job-cards.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('job_cards.data', 0));
        $this->get(route('app.job-cards.index', ['archived' => 1]))->assertOk()->assertInertia(fn (Assert $page) => $page->has('job_cards.data', 1));
        $this->patch(route('app.job-cards.archive', $job), ['archived' => false])->assertSessionHasNoErrors();
        self::assertFalse($job->refresh()->archived);
        $this->assertDatabaseCount('schedule_time_logs', 1);
    }

    public function test_template_editor_loads_only_exact_items_in_batches_and_searches_the_catalogue(): void
    {
        $dealer = Dealer::factory()->create();
        $this->actingAs($this->user($dealer));
        $cost = Cost::query()->create(['id' => 4001, 'dealer_id' => $dealer->id, 'name' => 'Exact labour', 'description' => 'Labour', 'category' => 'Service & Aftersales', 'default_amount' => 50, 'vat_rate' => 23]);
        $part = Part::query()->create(['id' => 9001, 'dealer_id' => $dealer->id, 'code' => 'RARE-9001', 'name' => 'Exact part']);
        $foreign = Part::query()->create(['dealer_id' => Dealer::factory()->create()->id, 'code' => 'RARE-FOREIGN', 'name' => 'Foreign part']);
        foreach (range(1, 8) as $index) {
            JobCardTemplate::query()->create(['dealer_id' => $dealer->id, 'title' => 'Template '.$index, 'status' => 'active', 'faults' => '[]', 'lines' => json_encode([
                ['item_type' => 'cost', 'item_id' => $cost->id, 'quantity' => 2, 'unit_price_net' => 87],
                ['item_type' => 'part', 'item_id' => $part->id, 'quantity' => 1, 'unit_price_net' => 42],
                ['item_type' => 'part', 'item_id' => $foreign->id],
            ])]);
        }
        DB::enableQueryLog();
        $this->get(route('app.job-card-templates.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->missing('items')->has('templates', 8)->has('templates.0.lines', 2)
            ->where('templates.0.lines.0.item_id', $cost->id)->where('templates.0.lines.0.unit_price_net', '87')
            ->where('templates.0.lines.1.item_id', $part->id)->where('templates.0.lines.1.item_code', 'RARE-9001')
            ->where('templates.0.missing_items', 1)->where('item_matches_url', route('app.job-cards.item-matches')));
        $costQueries = collect(DB::getQueryLog())->filter(fn ($query) => str_contains($query['query'], 'from "costs"'));
        self::assertCount(1, $costQueries);
        DB::disableQueryLog();
        $this->getJson(route('app.job-cards.item-matches', ['type' => 'part', 'search' => 'RARE-']))->assertOk()
            ->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $part->id);
        $this->getJson(route('app.job-cards.item-matches', ['type' => 'cost', 'search' => 'Exact labour']))->assertOk()
            ->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $cost->id);
    }

    public function test_templates_normalise_legacy_lines_and_can_be_created_edited_and_applied_without_stock_movements(): void
    {
        $dealer = Dealer::factory()->create();
        $this->actingAs($this->user($dealer));
        $cost = Cost::query()->create(['dealer_id' => $dealer->id, 'category' => 'Service & Aftersales', 'category_key' => 'service_aftersales', 'name' => 'Labour', 'description' => 'Labour', 'default_amount' => '50.00', 'vat_rate' => '13.50']);
        $line = ['item_type' => 'cost', 'item_id' => $cost->id, 'description' => 'Labour', 'quantity' => '2', 'unit_price_net' => '50', 'discount_rate' => '0', 'vat_rate' => '13.5', 'vat_type_id' => null];
        $this->post(route('app.job-card-templates.store'), ['title' => 'Annual service', 'status' => 'active', 'lines' => [$line], 'faults' => ['Annual inspection']])->assertSessionHasNoErrors();
        $template = JobCardTemplate::query()->sole();
        $this->getJson(route('app.job-card-templates.show', $template))->assertOk()->assertJsonPath('lines.0.quantity', '2')->assertJsonPath('faults.0', 'Annual inspection');
        $this->put(route('app.job-card-templates.update', $template), ['title' => 'Updated service', 'status' => 'inactive', 'lines' => [$line], 'faults' => []])->assertSessionHasNoErrors();
        $this->getJson(route('app.job-card-templates.show', $template))->assertNotFound();
        $template->refresh()->update(['status' => 'active', 'lines' => json_encode([['lineType' => 'cost', 'lineLink' => $cost->id, 'lineQTY' => '3', 'linePrice' => '65', 'lineVAT' => '13.5']])]);
        $this->getJson(route('app.job-card-templates.show', $template))->assertOk()->assertJsonPath('lines.0.quantity', '3')->assertJsonPath('lines.0.unit_price_net', '65');
        $this->actingAs($this->user(Dealer::factory()->create()))->getJson(route('app.job-card-templates.show', $template))->assertNotFound();
        $this->assertDatabaseCount('part_inventory_movements', 0);
        $this->assertDatabaseCount('job_cards', 0);
    }

    public function test_new_job_card_can_save_current_lines_and_faults_as_template_without_creating_job(): void
    {
        $dealer = Dealer::factory()->create();
        $this->actingAs($this->user($dealer));
        $this->get(route('app.job-cards.create'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('App/JobCards/Form')->where('mode', 'create')->where('job_card', null)
            ->where('template_store_url', route('app.job-card-templates.store'))->has('templates', 0));
        $cost = Cost::query()->create(['dealer_id' => $dealer->id, 'category' => 'Service & Aftersales', 'category_key' => 'service_aftersales', 'name' => 'Labour', 'description' => 'Labour', 'default_amount' => '50.00', 'vat_rate' => '13.50']);
        $line = ['item_type' => 'cost', 'item_id' => $cost->id, 'description' => 'Labour', 'additional_description' => 'Inspect brakes', 'quantity' => '2.50', 'unit_price_net' => '60.00', 'discount_rate' => '10.00', 'vat_rate' => '13.50', 'vat_type_id' => null];
        $this->from(route('app.job-cards.create'))->post(route('app.job-card-templates.store'), [
            'title' => 'Brake inspection', 'status' => 'active', 'lines' => [$line], 'faults' => ['Brake noise'],
        ])->assertSessionHasNoErrors()->assertRedirectToRoute('app.job-cards.create');
        $template = JobCardTemplate::query()->sole();
        self::assertEquals($dealer->id, $template->dealer_id);
        self::assertEquals([$line], json_decode($template->lines, true));
        self::assertSame(['Brake noise'], json_decode($template->faults, true));
        $this->assertDatabaseCount('job_cards', 0);
        $this->assertDatabaseCount((new ScheduleEntry)->getTable(), 0);
        $this->assertDatabaseCount('part_inventory_movements', 0);
        $this->get(route('app.job-cards.create'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('job_card', null)->has('templates', 1)->where('templates.0.id', $template->id)->where('templates.0.title', 'Brake inspection'));
        $this->getJson(route('app.job-card-templates.show', $template))->assertOk()
            ->assertJsonPath('lines.0.additional_description', 'Inspect brakes')->assertJsonPath('lines.0.quantity', '2.50');
    }

    public function test_draft_template_permissions_and_validation_are_separate_from_job_card_creation(): void
    {
        $dealer = Dealer::factory()->create();
        $payload = ['title' => '', 'status' => 'active', 'lines' => [], 'faults' => []];
        $this->actingAs($this->user($dealer, 'service advisor'));
        $this->get(route('app.job-cards.create'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('template_store_url', null));
        $this->post(route('app.job-card-templates.store'), $payload)->assertForbidden();

        $this->actingAs($this->user($dealer))->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
            'X-Inertia-Error-Bag' => 'jobCardTemplate',
        ])->from(route('app.job-cards.create'))->post(route('app.job-card-templates.store'), $payload)
            ->assertRedirectToRoute('app.job-cards.create')->assertSessionHasErrors('title')->assertSessionDoesntHaveErrors(['registration', 'date', 'contact_id']);
        $this->withCookie(config('session.cookie'), session()->getId())->get(route('app.job-cards.create'))->assertOk()
            ->assertJsonStructure(['props' => ['errors' => ['jobCardTemplate' => ['title']]]]);
        $this->assertDatabaseCount('job_cards_templates', 0);
        $this->assertDatabaseCount('job_cards', 0);
    }

    public function test_scheduler_move_keeps_duration_and_details_and_rejects_stale_state(): void
    {
        $dealer = Dealer::factory()->create();
        $job = $this->job($dealer);
        $first = $this->user($dealer, 'technician');
        $second = $this->user($dealer, 'technician');
        $entry = ScheduleEntry::query()->create(['dealer_id' => $dealer->id, 'job_id' => $job->id, 'user_id' => $first->id, 'start' => '2026-10-01 08:00:00', 'created_date' => now(), 'length' => 90, 'status' => 'active', 'details' => 'Annual service']);
        $this->actingAs($this->user($dealer));
        $payload = ['job_card_id' => $job->id, 'technician_id' => $second->id, 'start' => '2026-10-02T14:00', 'expected_start' => '2026-10-01T09:00', 'length' => 90, 'status' => 'active', 'details' => 'Annual service'];
        $this->put(route('app.scheduler.update', $entry), $payload)->assertSessionHasNoErrors();
        self::assertEquals($second->id, $entry->refresh()->user_id);
        self::assertEquals(90, $entry->length);
        self::assertSame('Annual service', $entry->details);
        $this->put(route('app.scheduler.update', $entry), [...$payload, 'start' => '2026-10-03T15:00'])->assertSessionHasErrors('start');
        self::assertSame('2026-10-02', $entry->refresh()->start->toDateString());
    }

    public function test_closed_categories_are_dealer_scoped_and_required_at_closure_when_enabled(): void
    {
        $dealer = Dealer::factory()->create(['closed_pipeline_enabled' => true]);
        $this->actingAs($this->user($dealer, 'accounts'));
        $this->post(route('app.work-categories.store'), ['name' => 'Customer collected', 'status' => 'active', 'job_status' => 'closed', 'mandatory' => true, 'billing_category' => 'Other'])->assertSessionHasNoErrors();
        $closed = JobCardWorkCategory::query()->sole();
        $job = $this->job($dealer);
        $billing = JobCardWorkCategory::query()->create(['name' => 'Retail Work', 'status' => 'active']);
        $job->update(['status' => 'awaiting approval', 'job_card_work_category_id' => $billing->id]);
        $this->actingAs($this->user($dealer))->post(route('app.job-cards.close', $job), ['document_date' => '2026-10-01'])->assertSessionHasErrors('closed_work_category_id');
        self::assertSame('awaiting approval', $job->refresh()->status);
        $this->assertDatabaseCount('financial_documents', 0);
        $other = JobCardWorkCategory::query()->create(['dealer_id' => Dealer::factory()->create()->id, 'name' => 'Other dealer', 'status' => 'active', 'job_status' => 'closed']);
        $this->post(route('app.job-cards.close', $job), ['document_date' => '2026-10-01', 'closed_work_category_id' => $other->id])->assertSessionHasErrors('closed_work_category_id');
        $job->update(['job_card_work_category_id' => JobCardWorkCategory::query()->create(['name' => 'Internal Work', 'status' => 'active'])->id]);
        $this->post(route('app.job-cards.close', $job), ['document_date' => '2026-10-01', 'closed_work_category_id' => $closed->id])->assertSessionHasNoErrors();
        self::assertSame('closed', $job->refresh()->status);
        self::assertEquals($closed->id, $job->closed_work_category_id);
    }

    public function test_personal_technician_statistics_respect_the_dealer_flag_and_include_only_the_users_hours(): void
    {
        $dealer = Dealer::factory()->create(['tech_profile_data' => 'off']);
        $tech = $this->user($dealer, 'technician');
        $other = $this->user($dealer, 'technician');
        $job = $this->job($dealer);
        foreach ([$tech, $other] as $user) {
            ScheduleTimeLog::query()->create(['job_card_id' => $job->id, 'user_id' => $user->id, 'start' => '2026-10-01 09:00:00', 'end' => '2026-10-01 10:00:00', 'status' => 'paused', 'updated_by_id' => $user->id]);
        }
        $range = DateRange::make('2026-10-01', '2026-10-02');
        self::assertNull(app(DealerPerformanceMetrics::class)->personal($tech, $range));
        $dealer->update(['tech_profile_data' => 'on']);
        $data = app(DealerPerformanceMetrics::class)->personal($tech, $range);
        self::assertEquals(1, $data['metrics']['hours_clocked']);
        self::assertArrayNotHasKey('technicians', $data['metrics']);
        $this->actingAs($tech)->get(route('app.profile.edit', ['date_from' => '2026-10-01', 'date_to' => '2026-10-02']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('statistics.role', 'technician')->where('statistics.metrics.hours_clocked', 1));
    }

    public function test_personal_sales_statistics_exclude_other_salespeople_and_dealers(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->user($dealer, 'sales executive');
        foreach ([[$dealer, $user], [$dealer, $this->user($dealer, 'sales executive')], [Dealer::factory()->create(), $user]] as [$owner, $salesperson]) {
            $vehicle = Vehicle::query()->create(['dealer_id' => $owner->id, 'make_name' => 'Ford', 'model_name' => 'Focus', 'registration' => '162D1234']);
            Sale::query()->create(['dealer_id' => $owner->id, 'vehicle_id' => $vehicle->id, 'salesperson_id' => $salesperson->id, 'status' => 'sold', 'date' => '2026-10-01 12:00:00', 'retail_price' => '1000.00', 'net_profit' => '100.00']);
        }
        $this->actingAs($user)->get(route('app.profile.edit', ['date_from' => '2026-10-01', 'date_to' => '2026-10-02']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('statistics.metrics.total_units', 1)->where('statistics.metrics.total_profit', 100));
    }

    public function test_time_correction_can_change_technician_and_preserves_completed_state_when_unchanged(): void
    {
        $dealer = Dealer::factory()->create();
        $job = $this->job($dealer);
        $tech = $this->user($dealer, 'technician');
        $second = $this->user($dealer, 'technician');
        $log = ScheduleTimeLog::query()->create(['job_card_id' => $job->id, 'user_id' => $tech->id, 'start' => '2026-10-01 08:00:00', 'end' => '2026-10-01 09:00:00', 'status' => 'completed', 'updated_by_id' => $tech->id]);
        $this->actingAs($this->user($dealer));
        $payload = ['user_id' => $tech->id, 'start' => '2026-10-01T09:00', 'end' => '2026-10-01T10:30', 'reason' => 'Corrected hours'];
        $this->put(route('app.job-cards.time.update', [$job, $log]), $payload)->assertSessionHasNoErrors();
        self::assertSame('completed', $log->refresh()->status);
        $this->put(route('app.job-cards.time.update', [$job, $log]), [...$payload, 'user_id' => $second->id])->assertSessionHasNoErrors();
        self::assertEquals($second->id, $log->refresh()->user_id);
        self::assertEquals(2, $job->activities()->count());
    }
}
