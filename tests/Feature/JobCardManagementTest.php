<?php

namespace Tests\Feature;

use App\Models\Dealer;
use App\Models\JobCard;
use App\Models\JobCardPipeline;
use App\Models\JobCardWorkCategory;
use App\Models\SavedView;
use App\Models\ScheduleEntry;
use App\Models\ScheduleTimeLog;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class JobCardManagementTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTenantTestSchema();
        $this->createJobCardListingTestSchema();
    }

    public function test_access_matches_operational_service_accounts_and_administrator_roles(): void
    {
        $dealer = Dealer::factory()->create();

        foreach (['accounts', 'parts advisor', 'service advisor', 'service manager', 'administrator', 'super admin'] as $accessLevel) {
            $this->actingAs($this->dealerUser($dealer, $accessLevel))
                ->get(route('app.job-cards.index'))
                ->assertOk();
        }

        foreach (['sales executive', 'sales manager', 'technician'] as $accessLevel) {
            $this->actingAs($this->dealerUser($dealer, $accessLevel))
                ->get(route('app.job-cards.index'))
                ->assertForbidden();
        }
    }

    public function test_index_excludes_other_dealers_and_deleted_job_cards(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $visible = $this->jobCard($dealer, ['number' => 1001]);
        $this->jobCard($dealer, ['number' => 1002, 'status' => 'deleted']);
        $this->jobCard($otherDealer, ['number' => 1003]);

        $this->actingAs($this->dealerUser($dealer, 'service advisor'))
            ->get(route('app.job-cards.index'))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/JobCards/Index')
                ->has('job_cards.data', 1)
                ->where('job_cards.data.0.id', $visible->id)
                ->where('job_cards.total', 1));
    }

    public function test_job_card_headings_sort_numbers_and_pipeline_names_and_keep_filters(): void
    {
        $dealer = Dealer::factory()->create();
        $z = $this->pipeline($dealer, ['name' => 'Zulu']);
        $a = $this->pipeline($dealer, ['name' => 'Alpha']);
        $first = $this->jobCard($dealer, ['number' => 2, 'job_card_pipeline_id' => $z->id]);
        $last = $this->jobCard($dealer, ['number' => 10, 'job_card_pipeline_id' => $a->id]);
        $this->jobCard(Dealer::factory()->create(), ['number' => 1]);
        $this->actingAs($this->dealerUser($dealer, 'service advisor'))
            ->get(route('app.job-cards.index', ['sort' => 'number:asc', 'job_status' => 'active']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('job_cards.total', 2)->where('job_cards.data.0.id', $first->id)
                ->where('filters.sort', 'number:asc')->where('filters.job_status', 'active'));
        $this->get(route('app.job-cards.index', ['sort' => 'number:desc']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('job_cards.data.0.id', $last->id));
        $this->get(route('app.job-cards.index', ['sort' => 'pipeline:asc']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('job_cards.data.0.id', $last->id));
        $this->get(route('app.job-cards.index', ['sort' => 'pipeline:desc']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('job_cards.data.0.id', $first->id));
        $this->get(route('app.job-cards.index', ['sort' => 'unknown:asc']))->assertSessionHasErrors('sort');
    }

    public function test_index_returns_only_operational_statuses(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'service manager');
        $active = $this->jobCard($dealer, ['number' => 1101, 'status' => 'active', 'date' => '2026-05-04 09:00:00']);
        $this->jobCard($dealer, ['number' => 1102, 'status' => 'archived', 'date' => '2026-05-03 09:00:00']);
        $awaitingApproval = $this->jobCard($dealer, ['number' => 1103, 'status' => 'awaiting approval', 'date' => '2026-05-02 09:00:00']);
        $closed = $this->jobCard($dealer, ['number' => 1104, 'status' => 'closed', 'date' => '2026-05-01 09:00:00']);

        $this->actingAs($user)
            ->get(route('app.job-cards.index'))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->has('job_cards.data', 3)
                ->where('job_cards.data.0.id', $active->id)
                ->where('job_cards.data.0.status', 'Active')
                ->where('job_cards.data.1.id', $awaitingApproval->id)
                ->where('job_cards.data.1.status', 'Awaiting approval')
                ->where('job_cards.data.2.id', $closed->id)
                ->where('job_cards.data.2.status', 'Closed'));

        $this->actingAs($user)
            ->get(route('app.job-cards.index', ['job_status' => 'active']))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('filters.job_status', 'active')
                ->has('job_cards.data', 1)
                ->where('job_cards.data.0.id', $active->id));

        $this->actingAs($user)
            ->get(route('app.job-cards.index', ['job_status' => 'awaiting_approval']))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->has('job_cards.data', 1)
                ->where('job_cards.data.0.id', $awaitingApproval->id));

        $this->actingAs($user)
            ->get(route('app.job-cards.index', ['job_status' => 'closed']))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->has('job_cards.data', 1)
                ->where('job_cards.data.0.id', $closed->id));
    }

    public function test_each_listing_filter_operates_independently(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'service advisor');
        $pipeline = $this->pipeline($dealer, ['name' => 'In workshop']);
        $otherPipeline = $this->pipeline($dealer, ['name' => 'Booked']);
        $category = $this->workCategory(['name' => 'Retail Work']);
        $otherCategory = $this->workCategory(['name' => 'Manufacturer Warranty']);
        $technician = $this->dealerUser($dealer, 'technician', ['name' => 'Alex Technician']);
        $otherTechnician = $this->dealerUser($dealer, 'technician', ['name' => 'Morgan Technician']);
        $matching = $this->jobCard($dealer, [
            'number' => 4242,
            'contact_name' => 'Distinctive Customer',
            'registration' => '26-D-4242',
            'vehicle_make' => 'Falcon',
            'vehicle_model' => 'Tourer',
            'vehicle_trim' => 'Sport',
            'vehicle_vin' => 'VIN-MATCH-4242',
            'status' => 'active',
            'job_card_pipeline_id' => $pipeline->id,
            'job_card_work_category_id' => $category->id,
            'date' => '2026-05-15 14:00:00',
        ]);
        $older = $this->jobCard($dealer, [
            'number' => 9001,
            'contact_name' => 'Other Customer',
            'registration' => '26-D-9001',
            'vehicle_make' => 'Other',
            'status' => 'closed',
            'job_card_pipeline_id' => $otherPipeline->id,
            'job_card_work_category_id' => $otherCategory->id,
            'date' => '2026-05-14 14:00:00',
        ]);
        $newer = $this->jobCard($dealer, [
            'number' => 9002,
            'contact_name' => 'Future Customer',
            'registration' => '26-D-9002',
            'vehicle_make' => 'Future',
            'status' => 'closed',
            'job_card_pipeline_id' => $otherPipeline->id,
            'job_card_work_category_id' => $otherCategory->id,
            'date' => '2026-05-16 14:00:00',
        ]);
        $this->assign($matching, $technician);
        $this->assign($older, $otherTechnician);
        $this->assign($newer, $otherTechnician);

        foreach (['4242', 'Distinctive Customer', '26-D-4242', 'Falcon', 'VIN-MATCH-4242'] as $search) {
            $this->actingAs($user)
                ->get(route('app.job-cards.index', ['search' => $search]))
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('filters.search', $search)
                    ->has('job_cards.data', 1)
                    ->where('job_cards.data.0.id', $matching->id));
        }

        $this->assertSingleFilteredJob($user, ['pipeline_id' => $pipeline->id], 'pipeline_id', $pipeline->id, $matching);
        $this->assertSingleFilteredJob($user, ['work_category_id' => $category->id], 'work_category_id', $category->id, $matching);
        $this->assertSingleFilteredJob($user, ['technician_id' => $technician->id], 'technician_id', $technician->id, $matching);

        $this->actingAs($user)
            ->get(route('app.job-cards.index', ['date_from' => '2026-05-15']))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('filters.date_from', '2026-05-15')
                ->has('job_cards.data', 2)
                ->where('job_cards.data.0.id', $newer->id)
                ->where('job_cards.data.1.id', $matching->id));

        $this->actingAs($user)
            ->get(route('app.job-cards.index', ['date_to' => '2026-05-15']))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('filters.date_to', '2026-05-15')
                ->has('job_cards.data', 2)
                ->where('job_cards.data.0.id', $matching->id)
                ->where('job_cards.data.1.id', $older->id));
    }

    public function test_all_filters_can_be_combined(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'accounts');
        $pipeline = $this->pipeline($dealer, ['name' => 'Combined pipeline']);
        $otherPipeline = $this->pipeline($dealer, ['name' => 'Other pipeline']);
        $category = $this->workCategory(['name' => 'Internal Work']);
        $technician = $this->dealerUser($dealer, 'technician', ['name' => 'Combined Technician']);
        $matching = $this->jobCard($dealer, [
            'number' => 5151,
            'contact_name' => 'Combined Match',
            'status' => 'active',
            'job_card_pipeline_id' => $pipeline->id,
            'job_card_work_category_id' => $category->id,
            'date' => '2026-06-15 08:00:00',
        ]);
        $this->assign($matching, $technician);
        $this->jobCard($dealer, [
            'number' => 5152,
            'contact_name' => 'Combined Match',
            'status' => 'active',
            'job_card_pipeline_id' => $otherPipeline->id,
            'job_card_work_category_id' => $category->id,
            'date' => '2026-06-15 08:00:00',
        ]);

        $filters = [
            'search' => 'Combined Match',
            'job_status' => 'active',
            'pipeline_id' => $pipeline->id,
            'work_category_id' => $category->id,
            'technician_id' => $technician->id,
            'date_from' => '2026-06-15',
            'date_to' => '2026-06-15',
            'per_page' => 50,
        ];

        $this->actingAs($user)
            ->get(route('app.job-cards.index', $filters))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('filters', [...$filters, 'sort' => null])
                ->where('job_cards.per_page', 50)
                ->has('job_cards.data', 1)
                ->where('job_cards.data.0.id', $matching->id));
    }

    public function test_filter_references_are_scoped_and_inaccessible_ids_are_cleared(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'parts advisor');
        $pipeline = $this->pipeline($dealer, ['name' => 'A Current pipeline']);
        $inactivePipeline = $this->pipeline($dealer, ['name' => 'B Inactive pipeline', 'status' => 'inactive']);
        $this->pipeline($dealer, ['name' => 'C Deleted pipeline', 'status' => 'deleted']);
        $foreignPipeline = $this->pipeline($otherDealer, ['name' => 'D Foreign pipeline']);
        $category = $this->workCategory(['name' => 'Internal Work']);
        $this->workCategory(['name' => 'Manufacturer Warranty', 'status' => 'inactive', 'legacy_dealer_id' => $otherDealer->id]);
        $deletedCategory = $this->workCategory(['name' => 'C Deleted global category', 'status' => 'deleted']);
        $technician = $this->dealerUser($dealer, 'technician', ['name' => 'A Current Technician']);
        $this->dealerUser($dealer, 'technician', ['name' => 'B Inactive Technician', 'status' => 'inactive']);
        $this->dealerUser($dealer, 'service advisor', ['name' => 'C Not A Technician']);
        $foreignTechnician = $this->dealerUser($otherDealer, 'technician', ['name' => 'D Foreign Technician']);

        $this->actingAs($user)
            ->get(route('app.job-cards.index'))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->has('filter_options.job_statuses', 3)
                ->where('filter_options.job_statuses.0.value', 'active')
                ->where('filter_options.job_statuses.1.value', 'awaiting_approval')
                ->where('filter_options.job_statuses.2.value', 'closed')
                ->has('filter_options.pipelines', 2)
                ->where('filter_options.pipelines.0.id', $pipeline->id)
                ->where('filter_options.pipelines.1.id', $inactivePipeline->id)
                ->has('filter_options.work_categories', 1)
                ->where('filter_options.work_categories.0.id', $category->id)
                ->has('filter_options.technicians', 1)
                ->where('filter_options.technicians.0.id', $technician->id));

        $this->actingAs($user)
            ->get(route('app.job-cards.index', [
                'pipeline_id' => $foreignPipeline->id,
                'work_category_id' => $deletedCategory->id,
                'technician_id' => $foreignTechnician->id,
            ]))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('filters.pipeline_id', null)
                ->where('filters.work_category_id', null)
                ->where('filters.technician_id', null));

    }

    public function test_pagination_uses_job_date_then_id_descending_and_preserves_per_page(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'service advisor');
        $sameDate = [];

        foreach (range(1, 26) as $number) {
            $sameDate[] = $this->jobCard($dealer, [
                'number' => 6000 + $number,
                'date' => '2026-07-20 09:00:00',
            ]);
        }

        $olderButHigherId = $this->jobCard($dealer, [
            'number' => 7000,
            'date' => '2026-07-19 09:00:00',
        ]);

        $this->actingAs($user)
            ->get(route('app.job-cards.index', ['per_page' => 25]))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('filters.per_page', 25)
                ->where('job_cards.per_page', 25)
                ->where('job_cards.total', 27)
                ->where('job_cards.last_page', 2)
                ->has('job_cards.data', 25)
                ->where('job_cards.data.0.id', $sameDate[25]->id)
                ->where('job_cards.data.24.id', $sameDate[1]->id));

        $this->actingAs($user)
            ->get(route('app.job-cards.index', ['per_page' => 25, 'page' => 2]))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('job_cards.current_page', 2)
                ->has('job_cards.data', 2)
                ->where('job_cards.data.0.id', $sameDate[0]->id)
                ->where('job_cards.data.1.id', $olderButHigherId->id));
    }

    public function test_returned_rows_have_the_read_only_payload_and_distinct_dealer_technicians(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $pipeline = $this->pipeline($dealer, ['name' => 'Workshop']);
        $category = $this->workCategory(['name' => 'Retail Work']);
        $alpha = $this->dealerUser($dealer, 'technician', ['name' => 'Alpha Technician']);
        $beta = $this->dealerUser($dealer, 'technician', ['name' => 'Beta Technician']);
        $foreign = $this->dealerUser($otherDealer, 'technician', ['name' => 'Foreign Technician']);
        $inactive = $this->dealerUser($dealer, 'technician', ['name' => 'Inactive Technician', 'status' => 'inactive']);
        $jobCard = $this->jobCard($dealer, [
            'number' => 8080,
            'status' => 'awaiting approval',
            'date' => '2026-08-04 16:45:00',
            'contact_name' => 'Payload Customer',
            'registration' => '26-D-8080',
            'vehicle_make' => 'Ford',
            'vehicle_model' => 'Focus',
            'vehicle_trim' => 'Zetec',
            'job_card_pipeline_id' => $pipeline->id,
            'job_card_work_category_id' => $category->id,
        ]);
        $this->assign($jobCard, $alpha);
        $this->assign($jobCard, $alpha);
        $this->assign($jobCard, $beta);
        $this->assign($jobCard, $foreign, ['dealer_id' => $otherDealer->id]);
        $this->assign($jobCard, $inactive);
        $this->assign($jobCard, $beta, ['status' => 'deleted']);

        $this->actingAs($this->dealerUser($dealer, 'accounts'))
            ->get(route('app.job-cards.index'))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->has('filters')
                ->has('filter_options')
                ->has('job_cards.data', 1)
                ->has('job_cards.data.0', fn (Assert $row): Assert => $row
                    ->where('id', $jobCard->id)
                    ->where('number', 8080)
                    ->where('status', 'Awaiting approval')
                    ->where('date', '2026-08-04')
                    ->where('pipeline', 'Workshop')
                    ->where('work_category', 'Retail Work')
                    ->where('contact', 'Payload Customer')
                    ->where('registration', '26-D-8080')
                    ->where('vehicle', 'Ford Focus Zetec')
                    ->has('technicians', 2)
                    ->where('technicians.0', 'Alpha Technician')
                    ->where('technicians.1', 'Beta Technician')
                    ->missing('url')
                    ->where('detail_url', route('app.job-cards.show', $jobCard))
                    ->where('edit_url', null)
                    ->where('wip.state', 'none')
                    ->where('has_alert', false)
                    ->where('make', 'Ford')->where('model', 'Focus')
                    ->where('chassis', 'VIN-1000')->where('derivative', 'Zetec')
                    ->where('engine_cc', null)->where('customer_phone', '0100000000')
                    ->where('priority', 'Standard')->where('reference', null)->where('odometer', null)
                    ->where('cost', '0.00')->where('type', 'Stock')
                    ->where('reg_name', '26-D-8080/Payload Customer')->where('technician', null)));
    }

    public function test_wip_matches_legacy_priority_and_schedule_alert_rules(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'service manager');
        $tech = $this->dealerUser($dealer, 'technician');
        $jobs = [];
        foreach (['closed', 'running', 'completed', 'sent', 'alert', 'none'] as $state) {
            $jobs[$state] = $this->jobCard($dealer, ['registration' => $state, 'status' => $state === 'closed' ? 'closed' : 'active', 'created_by' => $state === 'alert' ? 'Automations' : 'Importer']);
            DB::table('job_cards_extras')->insert(['id' => $jobs[$state]->id, 'technician_id' => $tech->id, 'sent_to_technician' => $state !== 'none']);
            if (in_array($state, ['closed', 'running', 'completed'], true)) {
                ScheduleTimeLog::query()->create(['job_card_id' => $jobs[$state]->id, 'user_id' => $tech->id, 'start' => '2026-05-01 09:00:00', 'end' => $state === 'completed' ? '2026-05-01 10:00:00' : null, 'status' => 'completed']);
            }
        }
        $this->assign($jobs['running'], $tech);
        $this->actingAs($user)->get(route('app.job-cards.index'))->assertOk()->assertInertia(function (Assert $page) use ($jobs): void {
            $page->has('job_cards.data', 6)->where('job_cards.data', function ($rows) use ($jobs): bool {
                $rows = collect($rows)->keyBy('id');
                foreach ($jobs as $state => $job) {
                    self::assertSame($state, $rows[$job->id]['wip']['state']);
                }

                return true;
            });
        });
        $ascending = ['alert', 'closed', 'completed', 'none', 'running', 'sent'];
        foreach (['asc' => $ascending, 'desc' => array_reverse($ascending)] as $direction => $states) {
            $this->get(route('app.job-cards.index', ['sort' => 'wip:'.$direction]))->assertOk()
                ->assertInertia(fn (Assert $page) => $page->where('job_cards.data', fn ($rows) => collect($rows)->pluck('wip.state')->all() === $states));
        }
        // No scheduled work in the filtered result: the legacy leaves automated jobs without a red alert.
        $this->get(route('app.job-cards.index', ['search' => 'alert', 'sort' => 'wip:asc']))->assertInertia(fn (Assert $page) => $page
            ->where('job_cards.data.0.has_alert', false)->where('job_cards.data.0.wip.state', 'sent'));
        $this->assign($jobs['alert'], $tech, ['start' => '2026-04-01 09:00:00']);
        $this->get(route('app.job-cards.index', ['date_from' => '2026-05-01', 'date_to' => '2026-05-01']))->assertInertia(fn (Assert $page) => $page
            ->where('job_cards.data', fn ($rows) => collect($rows)->firstWhere('id', $jobs['alert']->id)['wip']['state'] === 'alert'));
    }

    public function test_job_card_views_remember_selection_and_supply_legacy_columns(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'service manager');
        $job = $this->jobCard($dealer, ['priority' => 2, 'total' => 75.50]);
        DB::table('job_cards_extras')->insert(['id' => $job->id, 'reference' => 'Customer request', 'odometer' => 18000, 'odometer_type' => 'km']);
        $view = SavedView::query()->create(['dealer_id' => $dealer->id, 'owner_id' => $user->id, 'title' => 'Workshop view', 'listing_key' => 'job_cards', 'columns' => ['priority', 'reference', 'odometer', 'cost'], 'visibility' => 'private', 'status' => 'active']);
        $this->actingAs($user)->from(route('app.job-cards.index'))->put(route('app.views.preference'), ['listing_key' => 'job_cards', 'view_id' => $view->id])->assertSessionHasNoErrors();
        $this->get(route('app.job-cards.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('list_view.selected_view_id', $view->id)
            ->where('list_view.selected_columns.0.key', 'priority')
            ->has('list_view.selected_columns', 4)
            ->where('job_cards.data.0.priority', 'High')->where('job_cards.data.0.reference', 'Customer request')
            ->where('job_cards.data.0.odometer', '18000km')->where('job_cards.data.0.cost', '75.50'));
        $otherUser = $this->dealerUser($dealer, 'service advisor');
        $this->actingAs($otherUser)->get(route('app.job-cards.index'))->assertInertia(fn (Assert $page) => $page
            ->where('list_view.views', fn ($views) => ! collect($views)->contains('id', $view->id)));
        $this->put(route('app.views.preference'), ['listing_key' => 'job_cards', 'view_id' => $view->id])->assertNotFound();
    }

    /** @param array<string, mixed> $query */
    private function assertSingleFilteredJob(User $user, array $query, string $filter, mixed $value, JobCard $jobCard): void
    {
        $this->actingAs($user)
            ->get(route('app.job-cards.index', $query))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where("filters.{$filter}", $value)
                ->has('job_cards.data', 1)
                ->where('job_cards.data.0.id', $jobCard->id));
    }

    private function createJobCardListingTestSchema(): void
    {
        Schema::table('job_cards', function (Blueprint $table): void {
            $table->foreignId('job_card_work_category_id')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('contact_phone')->nullable();
            $table->string('vehicle_make')->nullable();
            $table->string('vehicle_model')->nullable();
            $table->string('vehicle_trim')->nullable();
            $table->string('vehicle_vin')->nullable();
            $table->string('vehicle_engine')->nullable();
        });

        Schema::create('job_card_work_categories', function (Blueprint $table): void {
            $table->unsignedBigInteger('dealer_id')->nullable();
            $table->string('billing_category', 50)->nullable();
            $table->id();
            $table->string('name', 100);
            $table->foreignId('legacy_dealer_id')->nullable();
            $table->string('status', 100)->default('active');
            $table->string('job_status', 20)->default('active');
            $table->boolean('mandatory')->default(false);
        });

        Schema::create('job_cards_extras', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('technician_id')->nullable();
            $table->string('technician_name')->nullable();
            $table->boolean('sent_to_technician')->default(false);
            $table->string('reference')->nullable();
            $table->integer('odometer')->nullable();
            $table->string('odometer_type')->nullable();
        });
        Schema::create('schedule_time_logs', function (Blueprint $table): void {
            $table->id();
            $table->integer('job_card_id');
            $table->integer('user_id');
            $table->dateTime('start');
            $table->dateTime('end')->nullable();
            $table->string('status')->default('pending');
        });
        Schema::create('schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->foreignId('job_id');
            $table->foreignId('user_id');
            $table->timestamp('created_date')->nullable();
            $table->dateTime('start');
            $table->integer('length')->default(60);
            $table->string('status', 35)->default('active');
            $table->string('details')->nullable();
            $table->foreignId('completed_by_id')->nullable();
        });
    }

    /** @param array<string, mixed> $overrides */
    private function dealerUser(Dealer $dealer, string $accessLevel, array $overrides = []): User
    {
        return User::factory()->forDealer($dealer)->create(array_replace([
            'permissions' => $accessLevel,
            'type' => $accessLevel,
            'status' => 'active',
        ], $overrides));
    }

    /** @param array<string, mixed> $overrides */
    private function pipeline(Dealer $dealer, array $overrides = []): JobCardPipeline
    {
        return JobCardPipeline::query()->create(array_replace([
            'dealer_id' => $dealer->id,
            'name' => 'Pipeline',
            'status' => 'active',
            'is_default' => false,
            'job_status' => 'active',
        ], $overrides));
    }

    /** @param array<string, mixed> $overrides */
    private function workCategory(array $overrides = []): JobCardWorkCategory
    {
        return JobCardWorkCategory::query()->create(array_replace([
            'name' => 'Work category',
            'status' => 'active',
            'job_status' => 'active',
            'mandatory' => false,
        ], $overrides));
    }

    /** @param array<string, mixed> $overrides */
    private function jobCard(Dealer $dealer, array $overrides = []): JobCard
    {
        return JobCard::query()->create(array_replace([
            'dealer_id' => $dealer->id,
            'date' => '2026-05-01 09:00:00',
            'created_date' => '2026-04-01 09:00:00',
            'created_by' => 'Importer',
            'registration' => '26-D-1000',
            'contact_name' => 'Imported Customer',
            'contact_email' => 'customer@example.test',
            'contact_phone' => '0100000000',
            'number' => 1000,
            'total' => '0.00',
            'priority' => 'normal',
            'status' => 'active',
            'vehicle_make' => 'Ford',
            'vehicle_model' => 'Focus',
            'vehicle_trim' => '',
            'vehicle_vin' => 'VIN-1000',
        ], $overrides));
    }

    /** @param array<string, mixed> $overrides */
    private function assign(JobCard $jobCard, User $technician, array $overrides = []): ScheduleEntry
    {
        return ScheduleEntry::query()->create(array_replace([
            'dealer_id' => $jobCard->dealer_id,
            'job_id' => $jobCard->id,
            'user_id' => $technician->id,
            'created_date' => '2026-05-01 08:00:00',
            'start' => '2026-05-01 09:00:00',
            'length' => 60,
            'status' => 'active',
        ], $overrides));
    }
}
