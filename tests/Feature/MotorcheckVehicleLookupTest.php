<?php

namespace Tests\Feature;

use App\Models\Dealer;
use App\Models\Integration;
use App\Models\Option;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleModel;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class MotorcheckVehicleLookupTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTenantTestSchema();
        config()->set('services.motorcheck.base_url', 'https://api.motorcheck.ie');
    }

    public function test_lookup_uses_encrypted_dealer_credentials_and_maps_motorcheck_data_to_vehicle_fields(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales executive');
        $model = VehicleModel::query()->create(['make' => 'Toyota', 'name' => 'Corolla']);
        $this->enableMotorcheck($dealer, encrypted: true);
        Option::query()->create([
            'title' => 'fuel types',
            'value' => json_encode([
                ['name' => 'Hybrid Petrol', 'motorcheck' => 'petrol/electric, hybrid petrol'],
            ]),
        ]);
        Option::query()->create([
            'title' => 'body types',
            'value' => json_encode([
                ['name' => 'Hatchback', 'motorcheck' => '5 door hatchback, hatchback'],
            ]),
        ]);
        Http::fake([
            'https://api.motorcheck.ie/*' => Http::response([
                'vehicle' => [
                    'reg' => '171D123',
                    'make' => 'toyota',
                    'model' => 'corolla',
                    'version' => '1.8 Luna',
                    'colour' => 'Blue',
                    'engine_cc' => '1798',
                    'co2_emissions' => '108.456',
                    'chassis_no' => 'JTDBR32E123456789',
                    'body' => '5 Door Hatchback',
                    'year_of_manufacture' => '2013',
                    'reg_date' => '10/06/2013',
                    'reg_date_ie' => '13/09/2017',
                    'NCT_expiry_date' => '10/06/2027',
                    'previous_reg' => 'AB13 CDE',
                    'fuel' => 'Petrol/Electric',
                    'no_of_owners' => '2',
                    'doors' => '5',
                    'bhp' => '140',
                    'seats' => '5',
                    'transmission' => 'Automatic',
                ],
            ]),
        ]);

        $this->actingAs($user)
            ->getJson(route('app.vehicles.motorcheck-lookup', ['registration' => '171-D-123']))
            ->assertOk()
            ->assertJsonPath('registration', '171D123')
            ->assertJsonPath('vehicle.model_id', $model->id)
            ->assertJsonPath('vehicle.make_name', 'Toyota')
            ->assertJsonPath('vehicle.model_name', 'Corolla')
            ->assertJsonPath('vehicle.fuel', 'Hybrid Petrol')
            ->assertJsonPath('vehicle.body', 'Hatchback')
            ->assertJsonPath('vehicle.year', 171)
            ->assertJsonPath('vehicle.first_reg', '2013-06-10')
            ->assertJsonPath('vehicle.nct_expiry', '2027-06-10')
            ->assertJsonPath('vehicle.emissions', '108.46')
            ->assertJsonPath('vehicle.imported', true)
            ->assertJsonPath('vehicle.original_registration', 'AB13 CDE')
            ->assertJsonPath('existing_vehicle', null);

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/vehicle/reg/171D123/identity/vin')
            && $request['format'] === 'json'
            && $request['_username'] === 'motor-user'
            && $request['_api_key'] === 'motor-secret'
        );
    }

    public function test_lookup_warns_only_about_current_stock_in_the_same_dealer(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales manager');
        $existing = $this->vehicle($dealer, '261 D 9876');
        $this->vehicle($otherDealer, '261-D-9876');
        $this->enableMotorcheck($dealer);
        Http::fake([
            'https://api.motorcheck.ie/*' => Http::response([
                'vehicle' => [
                    'make' => 'Ford',
                    'model' => 'Focus',
                    'reg_date' => '2026-01-02',
                    'reg_date_ie' => '2026-01-02',
                    'year_of_manufacture' => '2026',
                ],
            ]),
        ]);

        $this->actingAs($user)
            ->getJson(route('app.vehicles.motorcheck-lookup', ['registration' => '261-D-9876']))
            ->assertOk()
            ->assertJsonPath('existing_vehicle.id', $existing->id)
            ->assertJsonPath('existing_vehicle.is_stock_vehicle', true)
            ->assertJsonPath('existing_vehicle.registration', '261 D 9876');

        $this->actingAs($user)
            ->getJson(route('app.vehicles.motorcheck-lookup', [
                'registration' => '261-D-9876',
                'vehicle_id' => $existing->id,
            ]))
            ->assertOk()
            ->assertJsonPath('existing_vehicle', null);
    }

    public function test_disabled_motorcheck_and_unauthorized_users_cannot_run_a_lookup(): void
    {
        $dealer = Dealer::factory()->create();
        Http::fake();

        $this->actingAs($this->dealerUser($dealer, 'sales executive'))
            ->getJson(route('app.vehicles.motorcheck-lookup', ['registration' => '261-D-100']))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Motorcheck is not enabled or its credentials are incomplete.');

        $this->enableMotorcheck($dealer);

        $this->actingAs($this->dealerUser($dealer, 'technician'))
            ->getJson(route('app.vehicles.motorcheck-lookup', ['registration' => '261-D-100']))
            ->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_an_unreadable_encrypted_motorcheck_secret_is_treated_as_incomplete_configuration(): void
    {
        $dealer = Dealer::factory()->create();
        $this->setting($dealer, 'intMCStatus', 'active');
        $this->setting($dealer, 'intMCUsername', 'motor-user');
        $this->setting($dealer, 'intMCPassword', 'encrypted:not-a-valid-payload');
        Http::fake();

        $this->actingAs($this->dealerUser($dealer, 'sales executive'))
            ->getJson(route('app.vehicles.motorcheck-lookup', ['registration' => '261-D-100']))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Motorcheck is not enabled or its credentials are incomplete.');

        Http::assertNothingSent();
    }

    private function enableMotorcheck(Dealer $dealer, bool $encrypted = false): void
    {
        $this->setting($dealer, 'intMCStatus', 'active');
        $this->setting($dealer, 'intMCUsername', 'motor-user');
        $password = $encrypted
            ? 'encrypted:'.Crypt::encryptString('motor-secret')
            : 'motor-secret';
        $this->setting($dealer, 'intMCPassword', $password);
    }

    private function setting(Dealer $dealer, string $name, string $value): Integration
    {
        return Integration::query()->create([
            'dealer_id' => $dealer->id,
            'name' => $name,
            'value' => $value,
        ]);
    }

    private function dealerUser(Dealer $dealer, string $accessLevel): User
    {
        return User::factory()->forDealer($dealer)->create([
            'permissions' => $accessLevel,
            'type' => $accessLevel,
        ]);
    }

    private function vehicle(Dealer $dealer, string $registration): Vehicle
    {
        return Vehicle::query()->create([
            'dealer_id' => $dealer->id,
            'registration' => $registration,
            'chassis' => fake()->unique()->bothify('VIN##########'),
            'make_name' => 'Ford',
            'model_name' => 'Focus',
            'trim' => 'Titanium',
            'status' => 'stock',
            'stock_number' => fake()->unique()->numberBetween(1, 500),
            'date_bought' => now(),
        ]);
    }
}
