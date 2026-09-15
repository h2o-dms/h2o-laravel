<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Dealer;
use App\Models\JobCard;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

final class GlobalSearchTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTenantTestSchema();
    }

    public function test_results_are_grouped_and_limited_to_the_current_dealer(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = User::factory()->forDealer($dealer)->create([
            'permissions' => 'sales manager',
            'type' => 'sales manager',
        ]);
        $vehicle = $this->vehicle($dealer, ['registration' => '261 D TARGET']);
        $contact = Contact::factory()->forDealer($dealer)->create([
            'first_name' => 'Target',
            'last_name' => 'Customer',
        ]);
        $foreignContact = Contact::factory()->forDealer($otherDealer)->create(['first_name' => 'Target']);
        $deletedVehicle = $this->vehicle($dealer, [
            'registration' => 'TARGET DELETED',
            'status' => 'deleted',
        ]);

        $response = $this->actingAs($user)->getJson(route('app.global-search', ['q' => 'Target']));

        $response
            ->assertOk()
            ->assertJsonPath('query', 'Target')
            ->assertJsonPath('total', 2)
            ->assertJsonFragment([
                'id' => "vehicle-{$vehicle->id}",
                'url' => "/app/vehicles/{$vehicle->id}",
            ])
            ->assertJsonFragment([
                'id' => "contact-{$contact->id}",
                'url' => "/app/contacts/{$contact->id}",
            ])
            ->assertJsonMissing(['id' => "contact-{$foreignContact->id}"])
            ->assertJsonMissing(['id' => "vehicle-{$deletedVehicle->id}"]);

        $this->actingAs($user)
            ->getJson(route('app.global-search', ['q' => 'Target Customer']))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonFragment(['id' => "contact-{$contact->id}"]);
    }

    public function test_search_only_queries_modules_the_user_can_access(): void
    {
        $dealer = Dealer::factory()->create();
        $user = User::factory()->forDealer($dealer)->create([
            'permissions' => 'sales executive',
            'type' => 'sales executive',
        ]);
        User::factory()->forDealer($dealer)->create(['name' => 'Visible Only To Admin']);

        $this->actingAs($user)
            ->getJson(route('app.global-search', ['q' => 'Visible']))
            ->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonMissing(['type' => 'users']);
    }

    public function test_administrator_can_find_users_only_in_their_dealer(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $administrator = User::factory()->forDealer($dealer)->create([
            'permissions' => 'administrator',
            'type' => 'administrator',
        ]);
        $managedUser = User::factory()->forDealer($dealer)->create(['name' => 'Aoife Searchable']);
        $foreignUser = User::factory()->forDealer($otherDealer)->create(['name' => 'Aoife Foreign']);

        $this->actingAs($administrator)
            ->getJson(route('app.global-search', ['q' => 'Aoife']))
            ->assertOk()
            ->assertJsonFragment([
                'id' => "user-{$managedUser->id}",
                'url' => "/app/manage/users/{$managedUser->id}/edit",
            ])
            ->assertJsonMissing(['id' => "user-{$foreignUser->id}"]);
    }

    public function test_technician_search_only_returns_assigned_job_cards(): void
    {
        $this->createTechnicianSearchTables();

        $dealer = Dealer::factory()->create();
        $technician = User::factory()->forDealer($dealer)->create([
            'permissions' => 'administrator',
            'type' => 'technician',
        ]);
        $assigned = JobCard::query()->create([
            'dealer_id' => $dealer->id,
            'registration' => 'TECH 101',
            'contact_name' => 'Assigned Customer',
            'number' => 101,
            'status' => 'active',
        ]);
        $unassigned = JobCard::query()->create([
            'dealer_id' => $dealer->id,
            'registration' => 'TECH 202',
            'contact_name' => 'Other Customer',
            'number' => 202,
            'status' => 'active',
        ]);
        Schema::getConnection()->table('job_cards_extras')->insert([
            ['id' => $assigned->id, 'technician_id' => $technician->id, 'sent_to_technician' => true],
            ['id' => $unassigned->id, 'technician_id' => null, 'sent_to_technician' => true],
        ]);

        $this->actingAs($technician)
            ->getJson(route('app.global-search', ['q' => 'TECH']))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonFragment([
                'id' => "job_card-{$assigned->id}",
                'url' => "/app/technician/job-cards/{$assigned->id}",
            ])
            ->assertJsonMissing(['id' => "job_card-{$unassigned->id}"]);
    }

    public function test_short_queries_return_no_results(): void
    {
        $dealer = Dealer::factory()->create();
        $user = User::factory()->forDealer($dealer)->create([
            'permissions' => 'sales manager',
            'type' => 'sales manager',
        ]);

        $this->actingAs($user)
            ->getJson(route('app.global-search', ['q' => 'A']))
            ->assertOk()
            ->assertExactJson(['query' => 'A', 'groups' => [], 'total' => 0]);
    }

    /** @param array<string, mixed> $overrides */
    private function vehicle(Dealer $dealer, array $overrides = []): Vehicle
    {
        return Vehicle::query()->create(array_merge([
            'dealer_id' => $dealer->id,
            'registration' => '261 D 100',
            'chassis' => '',
            'make_name' => 'Ford',
            'model_name' => 'Focus',
            'trim' => '',
            'status' => 'stock',
        ], $overrides));
    }

    private function createTechnicianSearchTables(): void
    {
        Schema::create('job_cards_extras', function (Blueprint $table): void {
            $table->foreignId('id')->primary();
            $table->foreignId('technician_id')->nullable();
            $table->boolean('sent_to_technician')->default(false);
        });
        Schema::create('schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->foreignId('job_id');
            $table->foreignId('user_id')->nullable();
            $table->string('status')->default('active');
        });
        Schema::create('schedule_time_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_card_id');
            $table->foreignId('user_id');
            $table->string('status')->default('pending');
        });
    }
}
