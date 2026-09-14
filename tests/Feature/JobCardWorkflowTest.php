<?php

namespace Tests\Feature;

use App\Http\Requests\JobCards\SaveJobCardRequest;
use App\JobCards\JobCardActivityData;
use App\JobCards\JobCardData;
use App\JobCards\SaveJobCard;
use App\Models\Contact;
use App\Models\Cost;
use App\Models\Dealer;
use App\Models\JobCard;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class JobCardWorkflowTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
        $this->createWorkflowSchema();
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

    /** @param array<string, mixed> $overrides */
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

    private function createWorkflowSchema(): void
    {
        Schema::table('job_cards', function (Blueprint $table): void {
            $table->foreignId('job_card_work_category_id')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('contact_phone')->nullable();
            $table->string('vehicle_make')->default('');
            $table->string('vehicle_model')->nullable();
            $table->string('vehicle_trim')->default('');
            $table->string('vehicle_vin')->nullable();
            $table->string('vehicle_engine', 10)->nullable();
            $table->string('vehicle_fuel', 50)->nullable();
            $table->date('date_first_reg')->nullable();
            $table->string('previous_registration')->nullable();
            $table->text('address')->nullable();
            $table->boolean('archived')->default(false);
            $table->string('xero_id')->nullable();
            $table->integer('legacy_type_id')->nullable();
        });
        Schema::table('job_cards_lines', function (Blueprint $table): void {
            $table->string('description')->default('');
            $table->decimal('price', 10, 2)->default(0);
            $table->decimal('vat', 5, 2)->default(0);
            $table->decimal('discount', 5, 2)->default(0);
            $table->decimal('total', 10, 2)->default(0);
            $table->string('code')->default('');
            $table->boolean('processed')->default(false);
            $table->integer('order')->default(0);
            $table->text('additional_description')->nullable();
        });
        Schema::create('job_cards_extras', function (Blueprint $table): void {
            $table->foreignId('id')->primary();
            $table->foreignId('technician_id')->default(0);
            $table->string('technician_name')->nullable();
            $table->integer('odometer')->nullable();
            $table->string('odometer_type')->nullable();
            $table->text('instructions')->nullable();
            $table->timestamp('next_service')->nullable();
            $table->integer('next_service_odometer')->nullable();
            $table->string('next_service_odometer_type')->nullable();
            $table->string('claim_number')->nullable();
            $table->string('reference')->nullable();
            $table->text('job_description')->nullable();
            $table->text('advisor_notes')->nullable();
            $table->text('files')->default('[]');
            $table->boolean('sent_to_technician')->default(false);
            $table->timestamp('send_to_technician_date')->nullable();
        });
        Schema::create('job_cards_faults', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_card_id');
            $table->text('description');
        });
        Schema::create('job_cards_notes_carried_out', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_id');
            $table->string('description', 1000);
        });
        Schema::create('job_cards_notes_outstanding', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_id');
            $table->string('description', 2000)->nullable();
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
            $table->timestamp('created_date');
            $table->timestamp('start');
            $table->integer('length');
            $table->string('status')->default('active');
            $table->string('details')->nullable();
            $table->foreignId('completed_by_id')->nullable();
        });
        Schema::create('schedule_time_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_card_id');
            $table->foreignId('user_id');
            $table->timestamp('start');
            $table->timestamp('end')->nullable();
            $table->foreignId('updated_by_id');
            $table->string('status')->default('pending');
        });
        Schema::create('job_cards_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_card_id');
            $table->string('name');
            $table->string('file');
            $table->string('mime')->nullable();
            $table->integer('size')->nullable();
            $table->timestamp('created')->nullable();
            $table->foreignId('created_by_id')->nullable();
            $table->foreignId('dealer_id');
        });
    }
}
