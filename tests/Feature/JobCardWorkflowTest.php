<?php

namespace Tests\Feature;

use App\Http\Requests\JobCards\SaveJobCardRequest;
use App\JobCards\JobCardActivityData;
use App\JobCards\JobCardData;
use App\JobCards\SaveJobCard;
use App\Models\Contact;
use App\Models\Cost;
use App\Models\Dealer;
use App\Models\Integration;
use App\Models\JobCard;
use App\Models\JobCardWorkCategory;
use App\Models\Link;
use App\Models\Sale;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleExtra;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesJobCardWorkflowSchema;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class JobCardWorkflowTest extends TestCase
{
    use CreatesJobCardWorkflowSchema;
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
        $this->createWorkflowSchema();
    }

    public function test_closed_pipeline_options_match_legacy_globals_and_are_optional_while_open_saved_and_restored_on_edit(): void
    {
        $this->createWorkCategoriesForForm();
        $dealer = Dealer::factory()->create(['closed_pipeline_enabled' => true]);
        $actor = User::factory()->forDealer($dealer)->create(['type' => 'service manager', 'permissions' => 'service manager']);
        foreach ([11 => 'Internal Work', 12 => 'Manufacturer Warranty', 13 => '3rd Party Warranty', 14 => 'Internal Warranty', 15 => 'Retail Work', 16 => 'Other'] as $id => $name) {
            JobCardWorkCategory::query()->create(['id' => $id, 'dealer_id' => 0, 'name' => $name, 'status' => 'active', 'job_status' => $id === 14 ? 'closed' : 'active']);
        }
        $foreign = JobCardWorkCategory::query()->create(['dealer_id' => Dealer::factory()->create()->id, 'name' => 'Foreign option', 'status' => 'active']);
        $local = JobCardWorkCategory::query()->create(['dealer_id' => $dealer->id, 'name' => 'Dealer workflow category', 'status' => 'active']);
        $inactive = JobCardWorkCategory::query()->create(['dealer_id' => 0, 'name' => 'Inactive option', 'status' => 'inactive']);

        $this->actingAs($actor)->get(route('app.job-cards.create'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('App/JobCards/Form')
                ->where('closed_pipeline_enabled', true)
                ->where('work_categories', [
                    ['id' => 13, 'name' => '3rd Party Warranty', 'mandatory' => 0],
                    ['id' => 14, 'name' => 'Internal Warranty', 'mandatory' => 0],
                    ['id' => 11, 'name' => 'Internal Work', 'mandatory' => 0],
                    ['id' => 12, 'name' => 'Manufacturer Warranty', 'mandatory' => 0],
                    ['id' => 16, 'name' => 'Other', 'mandatory' => 0],
                    ['id' => 15, 'name' => 'Retail Work', 'mandatory' => 0],
                ]));

        foreach ([$foreign->id, $local->id, $inactive->id] as $invalidId) {
            $this->post(route('app.job-cards.store'), $this->payload(['job_card_work_category_id' => $invalidId]))
                ->assertSessionHasErrors('job_card_work_category_id');
        }
        $this->assertDatabaseCount('job_cards', 0);
        $this->post(route('app.job-cards.store'), $this->payload())->assertSessionHasNoErrors();
        $job = JobCard::query()->sole();
        $this->assertNull($job->job_card_work_category_id);
        $this->put(route('app.job-cards.update', $job), $this->payload())->assertSessionHasNoErrors();
        $this->assertNull($job->refresh()->job_card_work_category_id);
        $this->put(route('app.job-cards.update', $job), $this->payload(['job_card_work_category_id' => 15]))->assertSessionHasNoErrors();
        $this->get(route('app.job-cards.edit', $job))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('job_card.job_card_work_category_id', 15)->has('work_categories', 6));
        $this->put(route('app.job-cards.update', $job), $this->payload(['job_card_work_category_id' => 14]))->assertSessionHasNoErrors();
        $this->assertSame(14, (int) $job->refresh()->job_card_work_category_id);
        $this->get(route('app.job-cards.show', $job))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('job_card.work_category', 'Internal Warranty')->has('closing_work_categories', 6));
    }

    public function test_first_visit_customer_and_motorcheck_vehicle_can_be_saved_and_linked_without_stock(): void
    {
        $this->createWorkCategoriesForForm();
        $dealer = Dealer::factory()->create();
        $actor = User::factory()->forDealer($dealer)->create(['type' => 'service advisor', 'permissions' => 'service advisor']);
        foreach (['intMCStatus' => 'active', 'intMCUsername' => 'test-user', 'intMCPassword' => 'test-password'] as $name => $value) {
            Integration::query()->create(['dealer_id' => $dealer->id, 'name' => $name, 'value' => $value]);
        }
        Http::preventStrayRequests();
        Http::fake(['*motorcheck*' => Http::response(['vehicle' => [
            'make' => 'Toyota', 'model' => 'Corolla', 'version' => 'Luna', 'chassis_no' => 'VINFIRSTVISIT',
            'engine_cc' => '1798', 'fuel' => 'Petrol', 'reg_date' => '2020-01-20', 'reg_date_ie' => '2020-01-20',
        ]])]);
        $this->actingAs($actor)->get(route('app.job-cards.create'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('motorcheck.enabled', true)->where('contact_store_url', route('app.contacts.store')));
        $customer = $this->postJson(route('app.contacts.store'), [
            'kind' => 'person', 'type' => 'customer', 'first_name' => 'New', 'last_name' => 'Customer',
            'email' => 'firstvisit@example.ie', 'alt_email' => '', 'mobile' => '0871234567',
            'address' => ['country' => 'Ireland'], 'gdpr' => ['post' => false, 'sms' => false, 'email' => false, 'phone' => false],
        ])->assertCreated()->json('contact');
        $lookup = $this->getJson(route('app.vehicles.motorcheck-lookup', ['registration' => '201-D-999']))
            ->assertOk()->assertJsonPath('existing_vehicle', null)->json();
        $vehicle = $lookup['vehicle'];
        $payload = $this->payload([
            'contact_id' => $customer['id'], 'vehicle_id' => null, 'registration' => $lookup['registration'],
            'vehicle_make' => $vehicle['make_name'], 'vehicle_model' => $vehicle['model_name'],
            'vehicle_trim' => $vehicle['trim'], 'vehicle_vin' => $vehicle['chassis'],
            'vehicle_engine' => $vehicle['engine'], 'vehicle_fuel' => $vehicle['fuel'], 'date_first_reg' => $vehicle['first_reg'],
            'link_vehicle_to_contact' => true, 'reassign_vehicle_contact' => false,
        ]);
        $this->post(route('app.job-cards.store'), $payload)->assertSessionHasNoErrors();
        $job = JobCard::query()->sole();
        $this->assertDatabaseHas('job_cards', ['id' => $job->id, 'contact_id' => $customer['id'], 'vehicle_id' => null,
            'vehicle_engine' => '1798', 'vehicle_fuel' => 'Petrol']);
        $this->assertSame('2020-01-20', $job->date_first_reg->toDateString());
        $this->assertDatabaseHas('links', ['contact_id' => $customer['id'], 'registration' => '201D999', 'vehicle_id' => null, 'vin' => 'VINFIRSTVISIT', 'status' => 'active']);
        $this->assertDatabaseCount('vehicles', 0);
        $this->getJson(route('app.contacts.vehicles', $customer['id']))->assertOk()->assertJsonPath('0.registration', '201D999');
        $this->put(route('app.job-cards.update', $job), $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('links', 1);
    }

    public function test_vehicle_association_reassignment_is_explicit_and_invalid_saves_are_rolled_back(): void
    {
        $dealer = Dealer::factory()->create();
        $actor = User::factory()->forDealer($dealer)->create(['type' => 'service manager', 'permissions' => 'service manager']);
        $previous = Contact::factory()->forDealer($dealer)->create(['status' => 'active']);
        $customer = Contact::factory()->forDealer($dealer)->create(['status' => 'active']);
        $otherDealer = Dealer::factory()->create();
        $foreign = Contact::factory()->forDealer($otherDealer)->create(['status' => 'active']);
        $stock = Vehicle::query()->create(['dealer_id' => $dealer->id, 'registration' => '26-D-100', 'make_name' => 'Ford', 'model_name' => 'Focus', 'status' => 'stock']);
        Vehicle::query()->create(['dealer_id' => $otherDealer->id, 'registration' => '26D100', 'make_name' => 'Foreign', 'model_name' => 'Vehicle', 'status' => 'stock']);
        $oldLink = Link::query()->create(['dealer_id' => $dealer->id, 'contact_id' => $previous->id, 'registration' => '26-D-100', 'status' => 'active']);
        $foreignLink = Link::query()->create(['dealer_id' => $otherDealer->id, 'contact_id' => $foreign->id, 'registration' => '26D100', 'status' => 'active']);
        $payload = $this->payload(['contact_id' => $customer->id, 'link_vehicle_to_contact' => true]);
        $this->actingAs($actor)->post(route('app.job-cards.store'), $payload)->assertSessionHasErrors('reassign_vehicle_contact');
        $this->assertDatabaseCount('job_cards', 0);
        $this->assertSame('active', $oldLink->refresh()->status);
        $this->post(route('app.job-cards.store'), array_replace($payload, ['reassign_vehicle_contact' => true]))->assertSessionHasNoErrors();
        $this->assertSame('archived', $oldLink->refresh()->status);
        $this->assertSame('active', $foreignLink->refresh()->status);
        $this->assertDatabaseHas('links', ['dealer_id' => $dealer->id, 'contact_id' => $customer->id, 'vehicle_id' => $stock->id, 'status' => 'active']);
        $job = JobCard::query()->sole();
        $this->put(route('app.job-cards.update', $job), array_replace($payload, ['lines' => [['item_type' => 'part', 'item_id' => 999999, 'quantity' => 1,
            'description' => 'Invalid part', 'unit_price_net' => 1, 'discount_rate' => 0, 'vat_rate' => 23]]]))->assertSessionHasErrors('lines.0.item_id');
        $this->assertDatabaseCount('links', 3);
        $this->put(route('app.job-cards.update', $job), array_replace($payload, ['contact_id' => $foreign->id]))->assertNotFound();
        $this->assertSame($customer->id, $job->refresh()->contact_id);
    }

    public function test_stock_vehicle_opens_a_prefilled_job_card_and_saves_the_vehicle_link(): void
    {
        $this->createWorkCategoriesForForm();
        $dealer = Dealer::factory()->create();
        $actor = User::factory()->forDealer($dealer)->create(['type' => 'service manager', 'permissions' => 'service manager']);
        $vehicle = Vehicle::query()->create([
            'dealer_id' => $dealer->id, 'registration' => '26-D-321', 'make_name' => 'Toyota',
            'model_name' => 'Corolla', 'trim' => 'Hybrid', 'chassis' => 'VIN321', 'status' => 'stock',
        ]);
        VehicleExtra::query()->create([
            'id' => $vehicle->id, 'engine' => '1800', 'fuel' => 'Hybrid', 'first_reg' => '2026-01-15',
            'odometer' => 12345, 'odometer_type' => 'm', 'import_data' => ['original registration' => 'AB12CDE'],
        ]);
        $createUrl = route('app.job-cards.create', ['vehicle_id' => $vehicle->id]);
        $this->actingAs($actor)->get(route('app.vehicles.show', $vehicle))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('actions.job_card_create_url', $createUrl));
        $response = $this->actingAs($actor)->get($createUrl)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('App/JobCards/Form')
                ->where('mode', 'create')->where('job_card', null)
                ->where('vehicle_defaults.vehicle_id', $vehicle->id)
                ->where('vehicle_defaults.is_stock_vehicle', true)
                ->where('vehicle_defaults.registration', '26-D-321')
                ->where('vehicle_defaults.vehicle_make', 'Toyota')->where('vehicle_defaults.vehicle_model', 'Corolla')
                ->where('vehicle_defaults.vehicle_trim', 'Hybrid')->where('vehicle_defaults.vehicle_vin', 'VIN321')
                ->where('vehicle_defaults.vehicle_engine', '1800')->where('vehicle_defaults.vehicle_fuel', 'Hybrid')
                ->where('vehicle_defaults.date_first_reg', '2026-01-15')->where('vehicle_defaults.previous_registration', 'AB12CDE')
                ->where('vehicle_defaults.odometer', 12345)->where('vehicle_defaults.odometer_type', 'miles'));
        $this->assertDatabaseCount('job_cards', 0);
        $defaults = $response->inertiaProps('vehicle_defaults');
        $this->actingAs($actor)->post(route('app.job-cards.store'), $this->payload($defaults))
            ->assertRedirectToRoute('app.job-cards.show', JobCard::query()->sole());
        $job = JobCard::query()->sole();
        $this->assertSame($vehicle->id, $job->vehicle_id);
        $this->assertSame('26-D-321', $job->registration);
        $this->assertNull($job->contact_id);
        $this->assertNull($job->contact_name);
        $this->assertDatabaseHas('job_cards_extras', ['id' => $job->id, 'odometer' => 12345, 'odometer_type' => 'miles']);
    }

    public function test_vehicle_job_card_action_respects_stock_states_and_permissions(): void
    {
        $dealer = Dealer::factory()->create();
        $actor = User::factory()->forDealer($dealer)->create(['type' => 'service manager', 'permissions' => 'service manager']);
        $vehicle = Vehicle::query()->create(['dealer_id' => $dealer->id, 'registration' => 'STOCK1', 'make_name' => 'Ford', 'model_name' => 'Focus']);
        $url = route('app.job-cards.create', ['vehicle_id' => $vehicle->id]);
        foreach (['stock', 'awaiting invoice', 'awaiting approval', 'sold', 'archived', 'tradein'] as $status) {
            $vehicle->update(['status' => $status]);
            $expected = in_array($status, ['stock', 'awaiting invoice', 'awaiting approval'], true) ? $url : null;
            $this->actingAs($actor)->get(route('app.vehicles.show', $vehicle))->assertOk()
                ->assertInertia(fn (Assert $page) => $page->where('actions.job_card_create_url', $expected));
            $this->getJson(route('app.job-cards.vehicle-matches', ['search' => 'STOCK1']))->assertOk()
                ->assertJsonPath('vehicles.0.id', $vehicle->id)
                ->assertJsonPath('vehicles.0.is_stock_vehicle', $expected !== null);
        }
        $vehicle->update(['status' => 'stock', 'archive' => true]);
        $this->actingAs($actor)->get(route('app.vehicles.show', $vehicle))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('actions.job_card_create_url', null));
        $this->getJson(route('app.job-cards.vehicle-matches', ['search' => 'STOCK1']))->assertOk()
            ->assertJsonPath('vehicles.0.is_stock_vehicle', false);
        $vehicle->update(['archive' => false]);
        $salesperson = User::factory()->forDealer($dealer)->create(['type' => 'sales executive', 'permissions' => 'sales executive']);
        $this->actingAs($salesperson)->get(route('app.vehicles.show', $vehicle))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('actions.job_card_create_url', null));
        $this->actingAs($salesperson)->get($url)->assertForbidden();
    }

    public function test_sold_vehicle_lookup_returns_the_completed_sale_customer_and_prioritizes_current_stock(): void
    {
        $dealer = Dealer::factory()->create();
        $actor = User::factory()->forDealer($dealer)->create(['type' => 'service manager', 'permissions' => 'service manager']);
        $buyer = Contact::factory()->forDealer($dealer)->create(['name' => 'Sale Customer', 'status' => 'active']);
        $otherDealer = Dealer::factory()->create();
        $foreign = Contact::factory()->forDealer($otherDealer)->create(['status' => 'active']);
        $stock = Vehicle::query()->create([
            'dealer_id' => $dealer->id, 'registration' => '231SO56', 'make_name' => 'Ford',
            'model_name' => 'Focus', 'status' => 'stock', 'archive' => true,
        ]);
        $vehicle = Vehicle::query()->create([
            'dealer_id' => $dealer->id, 'registration' => '231 SO 56', 'make_name' => 'Ford', 'model_name' => 'Focus', 'status' => 'sold',
        ]);
        $sale = Sale::query()->create([
            'dealer_id' => $dealer->id, 'vehicle_id' => $vehicle->id, 'customer_id' => $buyer->id, 'status' => 'sold',
        ]);
        Sale::query()->create([
            'dealer_id' => $dealer->id, 'vehicle_id' => $vehicle->id, 'customer_id' => $foreign->id, 'status' => 'awaiting invoice',
        ]);

        $this->actingAs($actor)->getJson(route('app.job-cards.vehicle-matches', ['search' => '231so56']))
            ->assertOk()->assertJsonPath('vehicles.0.customer.id', $buyer->id);
        $exactUrl = route('app.job-cards.vehicle-matches', ['search' => '231-SO-56', 'exact' => 1]);
        $this->getJson($exactUrl)->assertOk()
            ->assertJsonPath('vehicles.0.id', $vehicle->id)
            ->assertJsonPath('vehicles.0.customer.name', 'Sale Customer');

        $previous = Contact::factory()->forDealer($dealer)->create(['status' => 'active']);
        $link = Link::query()->create([
            'dealer_id' => $dealer->id, 'contact_id' => $previous->id, 'registration' => '231SO56', 'status' => 'active',
        ]);
        $this->post(route('app.job-cards.store'), $this->payload([
            'vehicle_id' => $vehicle->id, 'contact_id' => $buyer->id, 'registration' => $vehicle->registration, 'link_vehicle_to_contact' => false,
        ]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('job_cards', ['vehicle_id' => $vehicle->id, 'contact_id' => $buyer->id]);
        $this->assertDatabaseHas('links', ['id' => $link->id, 'contact_id' => $previous->id, 'status' => 'active']);

        $sale->update(['customer_id' => $foreign->id]);
        $this->getJson($exactUrl)->assertOk()->assertJsonPath('vehicles.0.customer', null);
        $sale->update(['customer_id' => $buyer->id]);

        $stock->update(['archive' => false]);
        $this->getJson($exactUrl)->assertOk()->assertJsonCount(1, 'vehicles')
            ->assertJsonPath('vehicles.0.id', $stock->id)
            ->assertJsonPath('vehicles.0.is_stock_vehicle', true)
            ->assertJsonPath('vehicles.0.customer', null);

        $link->update(['registration' => '221-D-500']);
        $this->getJson(route('app.job-cards.vehicle-matches', ['search' => '221 D 500', 'exact' => 1]))
            ->assertOk()->assertJsonPath('vehicles.0.link_id', $link->id)
            ->assertJsonPath('vehicles.0.customer.id', $previous->id);
    }

    public function test_vehicle_prefill_is_dealer_scoped_and_generic_creation_remains_blank(): void
    {
        $this->createWorkCategoriesForForm();
        $dealer = Dealer::factory()->create();
        $actor = User::factory()->forDealer($dealer)->create(['type' => 'service manager', 'permissions' => 'service manager']);
        $foreign = Vehicle::query()->create(['dealer_id' => Dealer::factory()->create()->id, 'registration' => 'OTHER', 'make_name' => 'Ford', 'model_name' => 'Focus']);
        $this->actingAs($actor)->get(route('app.job-cards.create', ['vehicle_id' => $foreign->id]))->assertNotFound();
        $this->actingAs($actor)->get(route('app.job-cards.create', ['vehicle_id' => 999999]))->assertNotFound();
        $deleted = Vehicle::query()->create(['dealer_id' => $dealer->id, 'registration' => 'DELETED', 'make_name' => 'Ford', 'model_name' => 'Focus', 'status' => 'deleted']);
        $this->actingAs($actor)->get(route('app.job-cards.create', ['vehicle_id' => $deleted->id]))->assertNotFound();
        $this->actingAs($actor)->get(route('app.job-cards.create'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('mode', 'create')->where('job_card', null)->where('vehicle_defaults', null));
        $vehicle = Vehicle::query()->create(['dealer_id' => $dealer->id, 'registration' => 'NOEXTRA', 'make_name' => 'Ford', 'model_name' => 'Focus']);
        $this->actingAs($actor)->get(route('app.job-cards.create', ['vehicle_id' => $vehicle->id]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('vehicle_defaults.registration', 'NOEXTRA')
                ->where('vehicle_defaults.odometer', null)->where('vehicle_defaults.odometer_type', 'km'));
    }

    public function test_job_card_is_saved_transactionally_with_server_totals_and_snapshots(): void
    {
        $dealer = Dealer::factory()->create();
        $actor = User::factory()->forDealer($dealer)->create([
            'name' => 'Service Advisor',
            'permissions' => 'service advisor',
            'type' => 'service advisor',
        ]);
        $technician = User::factory()->forDealer($dealer)->create([
            'name' => 'Workshop Tech',
            'permissions' => 'technician',
            'type' => 'technician',
        ]);
        $contact = Contact::query()->create([
            'dealer_id' => $dealer->id,
            'kind' => 'person',
            'first_name' => 'Alex',
            'last_name' => 'Murphy',
            'name' => 'Alex Murphy',
            'email' => 'alex@example.test',
            'phone_number' => '0100000000',
            'mobile' => '0870000000',
            'status' => 'active',
        ]);
        $cost = Cost::query()->create([
            'dealer_id' => $dealer->id,
            'category' => 'Labour',
            'category_key' => 'service_aftersales',
            'status' => 'active',
            'name' => 'Workshop Labour',
            'description' => 'Labour hour',
            'default_amount' => 50,
            'vat_rate' => 23,
        ]);

        $jobCard = app(SaveJobCard::class)->handle($this->payload([
            'contact_id' => $contact->id,
            'technician_id' => $technician->id,
            'lines' => [[
                'item_type' => 'cost',
                'item_id' => $cost->id,
                'description' => 'Workshop Labour',
                'additional_description' => 'Diagnostic work',
                'quantity' => '2.00',
                'unit_price_net' => '50.00',
                'discount_rate' => '10.00',
                'vat_rate' => '23.00',
            ]],
            'schedules' => [[
                'id' => null,
                'user_id' => $technician->id,
                'start' => '2026-08-25T10:00',
                'length' => 90,
                'details' => 'Bay 1',
            ]],
        ]), $actor);

        $this->assertSame(1, $jobCard->number);
        $this->assertSame('90.00', $jobCard->total);
        $this->assertDatabaseHas('job_cards', [
            'id' => $jobCard->id,
            'dealer_id' => $dealer->id,
            'contact_name' => 'Alex Murphy',
            'contact_email' => 'alex@example.test',
            'contact_phone' => '0870000000',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('job_cards_lines', [
            'job_card_id' => $jobCard->id,
            'item_type' => 'cost',
            'item_id' => $cost->id,
            'total' => 90,
            'processed' => 0,
        ]);
        $this->assertDatabaseHas('schedules', [
            'job_id' => $jobCard->id,
            'user_id' => $technician->id,
            'length' => 90,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('job_cards_extras', [
            'id' => $jobCard->id,
            'technician_id' => $technician->id,
            'technician_name' => 'Workshop Tech',
        ]);
        $this->assertDatabaseHas('job_card_activities', [
            'job_card_id' => $jobCard->id,
            'actor_user_id' => $actor->id,
            'action' => 'created',
            'summary' => 'Job card created',
            'dealer_id' => $dealer->id,
        ]);
    }

    public function test_activity_history_identifies_the_actor_and_presents_structured_and_legacy_changes(): void
    {
        $dealer = Dealer::factory()->create();
        $actor = User::factory()->forDealer($dealer)->create([
            'name' => 'Morgan Advisor',
            'permissions' => 'service advisor',
            'type' => 'service advisor',
        ]);
        $jobCard = app(SaveJobCard::class)->handle($this->payload(), $actor);

        app(SaveJobCard::class)->handle($this->payload([
            'reference' => 'BOOK-200',
            'instructions' => 'Inspect vehicle and call the customer',
        ]), $actor, $jobCard);

        $updated = $jobCard->activities()->where('action', 'updated')->firstOrFail();
        self::assertSame($actor->id, $updated->actor_user_id);
        self::assertSame('Morgan Advisor', $updated->actor_name_snapshot);
        self::assertSame('BOOK-100', collect($updated->changes)->firstWhere('field', 'Reference')['before']);
        self::assertSame('BOOK-200', collect($updated->changes)->firstWhere('field', 'Reference')['after']);

        $jobCard->jobCardLogs()->create([
            'dealer_id' => $dealer->id,
            'user' => 'Legacy Advisor',
            'event' => 'Edit',
            'date' => '2026-08-24 12:00:00',
            'new_data' => '{}',
            'updated_data' => json_encode([
                'reference' => ['original' => 'OLD-REF', 'updated' => 'BOOK-100'],
            ], JSON_THROW_ON_ERROR),
        ]);

        $legacy = collect(JobCardActivityData::forShow($jobCard)['items'])->firstWhere('action', 'edit');
        self::assertSame('Job card details updated in the legacy system', $legacy['summary']);
        self::assertSame('Legacy Advisor', $legacy['actor']);
        self::assertSame([
            'field' => 'Reference',
            'before' => 'OLD-REF',
            'after' => 'BOOK-100',
        ], $legacy['changes'][0]);
    }

    public function test_closed_and_other_dealer_job_cards_cannot_be_changed(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $actor = User::factory()->forDealer($dealer)->create([
            'permissions' => 'service manager',
            'type' => 'service manager',
        ]);
        $closed = JobCard::query()->create([
            'dealer_id' => $dealer->id,
            'number' => 20,
            'status' => 'closed',
            'date' => now(),
            'created_date' => now(),
            'created_by' => 'Legacy',
            'registration' => '26-D-20',
            'total' => 0,
            'priority' => 0,
            'vehicle_make' => '',
            'vehicle_trim' => '',
        ]);
        $foreign = JobCard::query()->create([
            'dealer_id' => $otherDealer->id,
            'number' => 21,
            'status' => 'active',
            'date' => now(),
            'created_date' => now(),
            'created_by' => 'Legacy',
            'registration' => '26-D-21',
            'total' => 0,
            'priority' => 0,
            'vehicle_make' => '',
            'vehicle_trim' => '',
        ]);

        $this->assertFalse($actor->can('update', $closed));
        $this->assertFalse($actor->can('update', $foreign));

        $this->expectException(ValidationException::class);
        app(SaveJobCard::class)->handle($this->payload(), $actor, $closed);
    }

    public function test_empty_job_cards_are_allowed_and_existing_files_are_preserved(): void
    {
        $dealer = Dealer::factory()->create();
        $actor = User::factory()->forDealer($dealer)->create([
            'permissions' => 'service advisor',
            'type' => 'service advisor',
        ]);

        $jobCard = app(SaveJobCard::class)->handle($this->payload(), $actor);
        $jobCard->extra()->update(['files' => '[{"name":"inspection.pdf"}]']);

        app(SaveJobCard::class)->handle($this->payload([
            'reference' => 'UPDATED',
        ]), $actor, $jobCard);

        $this->assertSame('0.00', $jobCard->fresh()->total);
        $this->assertDatabaseCount('job_cards_lines', 0);
        $this->assertDatabaseHas('job_cards_extras', [
            'id' => $jobCard->id,
            'files' => '[{"name":"inspection.pdf"}]',
            'reference' => 'UPDATED',
        ]);
    }

    public function test_iso_first_registration_is_normalized_before_validation(): void
    {
        $request = SaveJobCardRequest::create('/', 'POST', $this->payload([
            'date_first_reg' => '2026-01-01T00:00:00.000000Z',
        ]));
        $request->setContainer($this->app)->setRedirector($this->app['redirect']);

        $request->validateResolved();

        self::assertSame('2026-01-01', $request->validated('date_first_reg'));
    }

    public function test_an_existing_line_can_be_preserved_after_its_catalogue_item_is_archived(): void
    {
        $dealer = Dealer::factory()->create();
        $actor = User::factory()->forDealer($dealer)->create([
            'permissions' => 'service advisor',
            'type' => 'service advisor',
        ]);
        $cost = Cost::query()->create([
            'dealer_id' => $dealer->id,
            'category' => 'Labour',
            'category_key' => 'service_aftersales',
            'status' => 'active',
            'name' => 'Legacy Labour',
            'description' => 'Legacy Labour',
            'default_amount' => 75,
            'vat_rate' => 23,
        ]);
        $lines = [[
            'item_type' => 'cost',
            'item_id' => $cost->id,
            'description' => 'Tampered description',
            'additional_description' => null,
            'quantity' => '1.00',
            'unit_price_net' => '75.00',
            'discount_rate' => '0.00',
            'vat_rate' => '23.00',
        ]];

        $jobCard = app(SaveJobCard::class)->handle($this->payload(['lines' => $lines]), $actor);
        $cost->update(['status' => 'archived']);

        app(SaveJobCard::class)->handle($this->payload(['lines' => $lines]), $actor, $jobCard);

        $this->assertDatabaseHas('job_cards_lines', [
            'job_card_id' => $jobCard->id,
            'item_type' => 'cost',
            'item_id' => $cost->id,
            'description' => 'Legacy Labour',
            'additional_description' => 'Legacy Labour',
            'total' => 75,
        ]);
    }

    public function test_sent_job_card_is_available_in_the_assigned_technician_workspace(): void
    {
        $dealer = Dealer::factory()->create();
        $advisor = User::factory()->forDealer($dealer)->create([
            'name' => 'Service Advisor',
            'permissions' => 'service advisor',
            'type' => 'service advisor',
        ]);
        $technician = User::factory()->forDealer($dealer)->create([
            'name' => 'Workshop Technician',
            'permissions' => 'administrator',
            'type' => 'technician',
        ]);
        $jobCard = app(SaveJobCard::class)->handle($this->payload([
            'technician_id' => $technician->id,
        ]), $advisor);
        $this->actingAs($advisor)
            ->patch(route('app.job-cards.send-to-technician', $jobCard))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('job_cards_extras', [
            'id' => $jobCard->id,
            'sent_to_technician' => true,
        ]);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $technician->id,
            'type' => 'job_card_assigned',
        ]);

        $this->actingAs($technician)
            ->get(route('app.technician.job-cards.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/Technician/JobCards/Index')
                ->has('job_cards', 1)
                ->where('job_cards.0.id', $jobCard->id));

        $this->actingAs($technician)
            ->get(route('app.vehicles.index'))
            ->assertForbidden();

        $this->actingAs($technician)
            ->put(route('app.technician.job-cards.update', $jobCard), [
                'vehicle_detail' => ['mileage' => '12345', 'odometer_type' => 'km'],
                'work_carried_out' => ['Oil and filter changed'],
                'work_outstanding' => ['Front tyres recommended'],
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('job_cards_vehicle_details', ['job_card_id' => $jobCard->id, 'mileage' => '12345']);
        $this->assertDatabaseHas('job_cards_notes_carried_out', ['job_id' => $jobCard->id, 'description' => 'Oil and filter changed']);
        $this->assertDatabaseHas('job_cards_notes_outstanding', ['job_id' => $jobCard->id, 'description' => 'Front tyres recommended']);
    }

    public function test_customer_instruction_html_is_normalized_to_safe_plain_text(): void
    {
        self::assertSame(
            "Call customer\nVehicle ready & washed",
            JobCardData::plainText('Call customer<br><script>alert(1)</script><div>Vehicle ready &amp; washed</div>'),
        );
    }

    public function test_a_technician_can_switch_pause_and_complete_job_card_timers(): void
    {
        Carbon::setTestNow('2026-08-25 09:00:00 UTC');
        $dealer = Dealer::factory()->create();
        $advisor = User::factory()->forDealer($dealer)->create([
            'permissions' => 'service advisor',
            'type' => 'service advisor',
        ]);
        $technician = User::factory()->forDealer($dealer)->create([
            'permissions' => 'technician',
            'type' => 'technician',
        ]);
        $first = app(SaveJobCard::class)->handle($this->payload([
            'registration' => '26-D-201',
            'technician_id' => $technician->id,
        ]), $advisor);
        $second = app(SaveJobCard::class)->handle($this->payload([
            'registration' => '26-D-202',
            'technician_id' => $technician->id,
            'schedules' => [[
                'id' => null,
                'user_id' => $technician->id,
                'start' => '2026-08-25T10:00',
                'length' => 60,
                'details' => 'Bay 2',
            ]],
        ]), $advisor);

        $this->actingAs($advisor)->patch(route('app.job-cards.send-to-technician', $first));
        $this->actingAs($advisor)->patch(route('app.job-cards.send-to-technician', $second));
        $this->actingAs($technician)->patch(route('app.technician.job-cards.timer', $first), [
            'action' => 'start',
        ])->assertSessionHasNoErrors();

        Carbon::setTestNow('2026-08-25 09:12:00 UTC');
        $this->actingAs($technician)->patch(route('app.technician.job-cards.timer', $second), [
            'action' => 'start',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('schedule_time_logs', [
            'job_card_id' => $first->id,
            'user_id' => $technician->id,
            'status' => 'paused',
            'end' => '2026-08-25 09:12:00',
        ]);
        $this->assertDatabaseHas('schedule_time_logs', [
            'job_card_id' => $second->id,
            'user_id' => $technician->id,
            'status' => 'in_progress',
            'end' => null,
        ]);
        self::assertSame(1, Schema::getConnection()->table('schedule_time_logs')->whereNull('end')->count());

        Carbon::setTestNow('2026-08-25 09:27:00 UTC');
        $this->actingAs($technician)->patch(route('app.technician.job-cards.timer', $second), [
            'action' => 'complete',
        ])->assertRedirect(route('app.technician.job-cards.index'));

        $this->assertDatabaseHas('schedule_time_logs', [
            'job_card_id' => $second->id,
            'status' => 'completed',
            'end' => '2026-08-25 09:27:00',
        ]);
        $this->assertDatabaseHas('schedules', [
            'job_id' => $second->id,
            'user_id' => $technician->id,
            'status' => 'completed',
            'completed_by_id' => $technician->id,
        ]);
        $this->assertDatabaseHas('job_card_activities', [
            'job_card_id' => $second->id,
            'actor_user_id' => $technician->id,
            'action' => 'technician_timer_complete',
            'summary' => 'Technician completed their work',
        ]);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $advisor->id,
            'type' => 'job_card_technician_completed',
        ]);
        $this->actingAs($technician)
            ->get(route('app.technician.job-cards.show', $second))
            ->assertNotFound();
    }

    public function test_assigned_technicians_can_manage_private_job_card_documents(): void
    {
        Storage::fake('local');
        $dealer = Dealer::factory()->create();
        $advisor = User::factory()->forDealer($dealer)->create([
            'permissions' => 'service advisor',
            'type' => 'service advisor',
        ]);
        $technician = User::factory()->forDealer($dealer)->create([
            'permissions' => 'technician',
            'type' => 'technician',
        ]);
        $unassigned = User::factory()->forDealer($dealer)->create([
            'permissions' => 'technician',
            'type' => 'technician',
        ]);
        $jobCard = app(SaveJobCard::class)->handle($this->payload([
            'technician_id' => $technician->id,
        ]), $advisor);
        $this->actingAs($advisor)->patch(route('app.job-cards.send-to-technician', $jobCard));

        $this->actingAs($technician)->post(route('app.job-cards.documents.store', $jobCard), [
            'name' => 'Too large', 'file' => UploadedFile::fake()->create('large.pdf', 40961, 'application/pdf'),
        ])->assertSessionHasErrors(['file' => 'The document is too large. Choose a file up to 40 MB.']);
        $this->assertDatabaseCount('job_cards_documents', 0);
        $this->actingAs($technician)->post(route('app.job-cards.documents.store', $jobCard), [
            'name' => 'Workshop inspection',
            'file' => UploadedFile::fake()->create('inspection.pdf', 100, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $document = $jobCard->jobCardDocuments()->firstOrFail();
        Storage::disk('local')->assertExists($document->file);
        $this->actingAs($technician)
            ->get(route('app.job-cards.documents.download', [$jobCard, $document]))
            ->assertOk();
        $this->actingAs($unassigned)
            ->get(route('app.job-cards.documents.download', [$jobCard, $document]))
            ->assertNotFound();
        $this->actingAs($technician)
            ->delete(route('app.job-cards.documents.destroy', [$jobCard, $document]))
            ->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($document->file);
        $this->assertDatabaseMissing('job_cards_documents', ['id' => $document->id]);
    }

    private function createWorkCategoriesForForm(): void
    {
        Schema::create('job_card_work_categories', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('dealer_id')->nullable();
            $table->string('name');
            $table->string('status')->default('active');
            $table->string('job_status')->nullable();
            $table->boolean('mandatory')->default(false);
        });
    }

    private function payload(array $overrides = []): array
    {
        return array_replace([
            'contact_id' => null,
            'vehicle_id' => null,
            'registration' => '26-D-100',
            'vehicle_make' => 'Ford',
            'vehicle_model' => 'Focus',
            'vehicle_trim' => '',
            'vehicle_vin' => 'VIN100',
            'vehicle_engine' => '1600',
            'vehicle_fuel' => 'Petrol',
            'date_first_reg' => '2026-01-01',
            'previous_registration' => null,
            'date' => '2026-08-25T09:00',
            'status' => 'active',
            'priority' => 0,
            'job_card_pipeline_id' => null,
            'job_card_work_category_id' => null,
            'warranty_partner_id' => null,
            'reference' => 'BOOK-100',
            'claim_number' => null,
            'instructions' => 'Inspect vehicle',
            'job_description' => 'Routine service',
            'advisor_notes' => null,
            'technician_id' => null,
            'odometer' => 10000,
            'odometer_type' => 'km',
            'next_service' => null,
            'next_service_odometer' => null,
            'next_service_odometer_type' => 'km',
            'faults' => ['Warning light'],
            'lines' => [],
            'schedules' => [],
            'vehicle_detail' => ['mileage' => '10000', 'odometer_type' => 'km'],
        ], $overrides);
    }
}
