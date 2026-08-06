<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Dealer;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleExtra;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class VehicleManagementTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTenantTestSchema();
    }

    public function test_operational_users_can_view_current_stock_but_unapproved_roles_cannot_write(): void
    {
        $dealer = Dealer::factory()->create();

        foreach (['accounts', 'parts advisor', 'sales executive', 'sales manager', 'service manager', 'technician', 'administrator', 'super admin'] as $accessLevel) {
            $this->actingAs($this->dealerUser($dealer, $accessLevel))
                ->get(route('app.vehicles.index'))
                ->assertOk();
        }

        $this->actingAs($this->dealerUser($dealer, 'technician'))
            ->get(route('app.vehicles.create'))
            ->assertForbidden();
    }

    public function test_current_stock_is_dealer_scoped_and_excludes_sold_archived_and_trade_in_records_by_default(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales executive');
        $stock = $this->vehicle($dealer, ['registration' => '261-D-100', 'status' => 'stock']);
        $awaitingInvoice = $this->vehicle($dealer, ['registration' => '261-D-101', 'status' => 'awaiting invoice']);
        $this->vehicle($dealer, ['registration' => '261-D-102', 'status' => 'sold']);
        $this->vehicle($dealer, ['registration' => '261-D-103', 'status' => 'archived']);
        $this->vehicle($dealer, ['registration' => '261-D-104', 'status' => 'tradein']);
        $this->vehicle($otherDealer, ['registration' => '261-G-999', 'status' => 'stock']);

        $this->actingAs($user)
            ->get(route('app.vehicles.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/Vehicles/Index')
                ->has('vehicles.data', 2)
                ->where('summary.current_stock', 2)
                ->where('summary.in_stock', 1)
                ->where('summary.awaiting_invoice', 1)
                ->where('vehicles.data.0.id', $awaitingInvoice->id)
                ->where('vehicles.data.1.id', $stock->id));
    }

    public function test_authorized_user_can_add_a_vehicle_with_a_serial_stock_number_and_calculated_purchase_vat(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales executive');
        $supplier = Contact::factory()->forDealer($dealer)->create(['type' => 'supplier', 'status' => 'active']);
        $options = $this->vehicleOptions($dealer);
        $this->vehicle($dealer, ['stock_number' => 410]);

        $response = $this->actingAs($user)->post(route('app.vehicles.store'), $this->payload($supplier, $options, [
            'registration' => ' 261 d 1234 ',
            'chassis' => ' vin 123 456 ',
            'purchase_price' => 1230,
        ]));

        $vehicle = Vehicle::query()->where('registration', '261 D 1234')->sole();

        $response->assertRedirectToRoute('app.vehicles.show', $vehicle);
        $this->assertSame($dealer->id, $vehicle->dealer_id);
        $this->assertSame(411, $vehicle->stock_number);
        $this->assertSame('VIN123456', $vehicle->chassis);
        $this->assertSame('stock', $vehicle->status);
        $this->assertSame('230.00', $vehicle->vat);
        $this->assertDatabaseHas('vehicle_extras', [
            'id' => $vehicle->id,
            'colour' => 'Blue',
            'advertise' => 'yes',
        ]);
    }

    public function test_registration_and_chassis_must_be_unique_only_within_the_dealers_active_stock_cycle(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales manager');
        $supplier = Contact::factory()->forDealer($dealer)->create(['type' => 'supplier', 'status' => 'active']);
        $options = $this->vehicleOptions($dealer);
        $this->vehicle($dealer, [
            'registration' => '251-D-500',
            'chassis' => 'HISTORICALVIN',
            'status' => 'sold',
        ]);

        $this->actingAs($user)
            ->post(route('app.vehicles.store'), $this->payload($supplier, $options, [
                'registration' => '251-D-500',
                'chassis' => 'HISTORICALVIN',
            ]))
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->post(route('app.vehicles.store'), $this->payload($supplier, $options, [
                'registration' => '251-D-500',
                'chassis' => 'HISTORICALVIN',
            ]))
            ->assertSessionHasErrors(['registration', 'chassis']);
    }

    public function test_vehicle_relationship_options_cannot_cross_dealer_boundaries(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales executive');
        $supplier = Contact::factory()->forDealer($otherDealer)->create(['type' => 'supplier', 'status' => 'active']);
        $options = $this->vehicleOptions($otherDealer);

        $this->actingAs($user)
            ->post(route('app.vehicles.store'), $this->payload($supplier, $options))
            ->assertSessionHasErrors([
                'supplier_id',
                'vat_type_id',
                'vehicle_type_id',
                'category_id',
                'key_location',
            ]);

        $this->assertDatabaseCount('vehicles', 0);
    }

    public function test_key_position_cannot_be_used_by_two_current_stock_vehicles(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'accounts');
        $supplier = Contact::factory()->forDealer($dealer)->create(['type' => 'supplier', 'status' => 'active']);
        $options = $this->vehicleOptions($dealer);
        $vehicle = $this->vehicle($dealer, ['status' => 'stock']);
        DB::table('vehicle_extras')->insert([
            'id' => $vehicle->id,
            'year' => 261,
            'key_location' => $options['keyboardId'],
            'key_position' => 4,
        ]);

        $this->actingAs($user)
            ->post(route('app.vehicles.store'), $this->payload($supplier, $options, ['key_position' => 4]))
            ->assertSessionHasErrors('key_position');
    }

    public function test_vehicle_details_are_scoped_and_sold_vehicles_are_read_only(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales manager');
        $sold = $this->vehicle($dealer, ['status' => 'sold']);
        $otherVehicle = $this->vehicle($otherDealer);

        $this->actingAs($user)
            ->get(route('app.vehicles.show', $sold))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/Vehicles/Show')
                ->where('vehicle.id', $sold->id)
                ->where('actions.edit_url', null));

        $this->actingAs($user)
            ->get(route('app.vehicles.show', $otherVehicle))
            ->assertNotFound();
        $this->actingAs($user)
            ->put(route('app.vehicles.update', $sold), [])
            ->assertForbidden();
    }

    public function test_updating_vehicle_details_preserves_unmanaged_extra_metadata(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales manager');
        $supplier = Contact::factory()->forDealer($dealer)->create(['type' => 'supplier', 'status' => 'active']);
        $options = $this->vehicleOptions($dealer);
        $vehicle = $this->vehicle($dealer, [
            'registration' => '261-D-777',
            'chassis' => 'PRESERVEEXTRADATA',
        ]);
        VehicleExtra::query()->create([
            'id' => $vehicle->id,
            'colour' => 'Blue',
            'engine' => '1798',
            'body' => 'Hatchback',
            'year' => 261,
            'fuel' => 'hybrid petrol',
            'image' => 'vehicles/preserved.jpg',
            'features' => ['heated_seats'],
            'exciting_features' => ['panoramic_roof'],
        ]);

        $this->actingAs($user)
            ->put(route('app.vehicles.update', $vehicle), $this->payload($supplier, $options, [
                'registration' => $vehicle->registration,
                'chassis' => $vehicle->chassis,
                'colour' => 'Red',
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirectToRoute('app.vehicles.show', $vehicle);

        $extra = VehicleExtra::query()->findOrFail($vehicle->id);

        $this->assertSame('Red', $extra->colour);
        $this->assertSame('vehicles/preserved.jpg', $extra->image);
        $this->assertSame(['heated_seats'], $extra->features);
        $this->assertSame(['panoramic_roof'], $extra->exciting_features);
    }

    public function test_only_sales_managers_and_administrators_can_archive_stock_vehicles(): void
    {
        $dealer = Dealer::factory()->create();

        foreach (['accounts', 'sales executive'] as $accessLevel) {
            $vehicle = $this->vehicle($dealer);

            $this->actingAs($this->dealerUser($dealer, $accessLevel))
                ->patch(route('app.vehicles.archive', $vehicle), ['reason' => 'Not suitable for sale'])
                ->assertForbidden();

            $this->assertSame('stock', $vehicle->fresh()->status);
        }

        foreach (['sales manager', 'administrator', 'super admin'] as $accessLevel) {
            $vehicle = $this->vehicle($dealer);

            $this->actingAs($this->dealerUser($dealer, $accessLevel))
                ->patch(route('app.vehicles.archive', $vehicle), ['reason' => 'Not suitable for sale'])
                ->assertRedirectToRoute('app.vehicles.show', $vehicle);

            $this->assertSame('archived', $vehicle->fresh()->status);
        }
    }

    public function test_archiving_requires_a_reason_disables_advertising_and_records_an_audit_note(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales manager');
        $vehicle = $this->vehicle($dealer);
        VehicleExtra::query()->create([
            'id' => $vehicle->id,
            'year' => 261,
            'advertise' => 'yes',
        ]);

        $this->actingAs($user)
            ->patch(route('app.vehicles.archive', $vehicle), ['reason' => '   '])
            ->assertSessionHasErrors('reason');

        $this->assertSame('stock', $vehicle->fresh()->status);

        $this->actingAs($user)
            ->patch(route('app.vehicles.archive', $vehicle), ['reason' => 'Vehicle failed commercial review'])
            ->assertSessionHasNoErrors()
            ->assertRedirectToRoute('app.vehicles.show', $vehicle);

        $vehicle->refresh();

        $this->assertSame('archived', $vehicle->status);
        $this->assertTrue($vehicle->archive);
        $this->assertSame('Vehicle failed commercial review', $vehicle->archive_reason);
        $this->assertSame("{$user->name} - {$user->id}", $vehicle->archive_by);
        $this->assertSame('no', VehicleExtra::query()->findOrFail($vehicle->id)->advertise);
        $this->assertDatabaseHas('notes', [
            'dealer_id' => $dealer->id,
            'notable_type' => 'vehicle',
            'notable_id' => $vehicle->id,
            'content' => 'Vehicle failed commercial review',
            'author_user_id' => $user->id,
            'status' => 'active',
        ]);

        $this->actingAs($user)
            ->patch(route('app.vehicles.archive', $vehicle), ['reason' => 'Archive again'])
            ->assertForbidden();
    }

    private function dealerUser(Dealer $dealer, string $accessLevel): User
    {
        return User::factory()->forDealer($dealer)->create([
            'permissions' => $accessLevel,
            'type' => $accessLevel,
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function vehicle(Dealer $dealer, array $overrides = []): Vehicle
    {
        return Vehicle::query()->create(array_replace([
            'dealer_id' => $dealer->id,
            'registration' => fake()->unique()->bothify('25#-D-####'),
            'chassis' => fake()->unique()->bothify('VIN##########'),
            'make_name' => 'Toyota',
            'model_name' => 'Corolla',
            'trim' => 'Luna',
            'status' => 'stock',
            'stock_number' => fake()->unique()->numberBetween(1, 400),
            'date_bought' => now(),
        ], $overrides));
    }

    /** @return array<string, int> */
    private function vehicleOptions(Dealer $dealer): array
    {
        $modelId = DB::table('models')->insertGetId(['make' => 'Toyota', 'name' => 'Corolla']);
        $vehicleTypeId = DB::table('vehicle_types')->insertGetId([
            'dealer_id' => $dealer->id,
            'type' => 'used vehicle',
            'name' => 'Used vehicle',
            'status' => 'active',
        ]);
        $categoryId = DB::table('categories')->insertGetId([
            'dealer_id' => $dealer->id,
            'name' => 'Retail stock',
            'order' => 1,
        ]);
        $vatTypeId = DB::table('vat_types')->insertGetId([
            'dealer_id' => $dealer->id,
            'name' => 'VAT qualifying',
            'rate' => 23,
            'status' => 'active',
            'type' => 'purchases',
            'parts' => false,
        ]);
        $keyboardId = DB::table('keyboards')->insertGetId([
            'dealer_id' => $dealer->id,
            'name' => 'Main board',
            'positions' => 20,
            'status' => 'active',
        ]);

        return compact('modelId', 'vehicleTypeId', 'categoryId', 'vatTypeId', 'keyboardId');
    }

    /** @param array<string, mixed> $overrides */
    private function payload(Contact $supplier, array $options, array $overrides = []): array
    {
        return array_replace_recursive([
            'registration' => '261-D-1234',
            'chassis' => 'VIN123456789',
            'model_id' => $options['modelId'],
            'make_name' => 'Toyota',
            'model_name' => 'Corolla',
            'trim' => 'Luna',
            'reg_book' => 'C123456789',
            'date_bought' => now()->format('Y-m-d'),
            'supplier_id' => $supplier->id,
            'supplier_name' => trim("{$supplier->first_name} {$supplier->last_name}"),
            'vat_type_id' => $options['vatTypeId'],
            'vehicle_type_id' => $options['vehicleTypeId'],
            'category_id' => $options['categoryId'],
            'purchase_price' => 24600,
            'sticker_price' => 27950,
            'ready_for_sale' => false,
            'colour' => 'Blue',
            'engine' => '1798',
            'emissions' => '109',
            'body' => 'Hatchback',
            'year' => 261,
            'first_reg' => '2026-01-10',
            'nct_expiry' => '2030-01-10',
            'fuel' => 'hybrid petrol',
            'odometer' => 1200,
            'odometer_type' => 'km',
            'key_location' => $options['keyboardId'],
            'key_position' => 4,
            'advertise' => true,
            'imported' => false,
            'import_data' => [],
            'owners' => 1,
            'doors' => 5,
            'bhp' => 140,
            'mpg' => 62,
            'seats' => 5,
            'transmission' => 'Automatic',
        ], $overrides);
    }
}
