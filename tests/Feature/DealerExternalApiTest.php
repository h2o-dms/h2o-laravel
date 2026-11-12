<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Contact;
use App\Models\Dealer;
use App\Models\DealerApiCredential;
use App\Models\User;
use App\Models\VatType;
use App\Models\Vehicle;
use App\Models\VehicleExtra;
use App\Models\VehicleModel;
use App\Vehicles\VehiclePhotos;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

final class DealerExternalApiTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
        (require database_path('migrations/2026_10_06_400000_add_dealer_api_and_gowan_exports.php'))->up();
        (require database_path('migrations/2026_11_09_100000_add_lovable_api_credential.php'))->up();
        RateLimiter::clear('dealer-api-ip:'.hash('sha256', '127.0.0.1'));
    }

    public function test_api_is_dealer_scoped_advertised_only_and_does_not_expose_financial_or_contact_data(): void
    {
        [$dealer, $credential, $token] = $this->credential();
        $vehicle = $this->vehicle($dealer);
        $this->vehicle($dealer, 'no');
        $this->vehicle(Dealer::factory()->create());
        $this->withToken($token)->getJson('/api/v1/vehicles')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $vehicle->id)
            ->assertJsonMissingPath('data.0.purchase_price')->assertJsonMissingPath('data.0.supplier_id');
        $this->withToken($token)->getJson('/api/v1/contacts')->assertForbidden();
        $this->withToken($token)->getJson('/api/v1/vehicles?sort=dealer_id')->assertUnprocessable();
        $credential->update(['allowed_ips' => ['192.0.2.1']]);
        $this->withToken($token)->getJson('/api/v1/vehicles')->assertForbidden();
        $credential->update(['enabled' => false]);
        $this->withToken($token)->getJson('/api/v1/vehicles')->assertUnauthorized();
    }

    public function test_models_include_global_and_own_dealer_catalogue_only(): void
    {
        [$dealer, , $token] = $this->credential();
        $global = VehicleModel::create(['make' => 'Ford', 'name' => 'Focus']);
        $local = VehicleModel::create(['dealer_id' => $dealer->id, 'make' => 'AgriCo', 'name' => 'Field 80']);
        VehicleModel::create(['dealer_id' => Dealer::factory()->create()->id, 'make' => 'AgriCo', 'name' => 'Field 90']);

        $response = $this->withToken($token)->getJson('/api/v1/models')->assertOk()->assertJsonCount(2, 'data');
        $this->assertEqualsCanonicalizing([$global->id, $local->id], collect($response->json('data'))->pluck('id')->all());
    }

    public function test_legacy_envelope_filters_and_explicit_contact_scope(): void
    {
        [$dealer, $credential, $token] = $this->credential();
        $vehicle = $this->vehicle($dealer);
        $credential->update(['scopes' => ['vehicles', 'contacts']]);
        Contact::query()->create(['dealer_id' => $dealer->id, 'first_name' => 'Test', 'last_name' => 'Customer',
            'email' => 'test@example.test', 'phone_number' => '', 'status' => 'active', 'type' => 'customer']);
        $this->postJson('/api', ['credentials' => ['secret' => $token], 'get' => [
            'vehicles' => ['filter' => ['id' => $vehicle->id]], 'contacts' => ['filter' => ['name' => 'Test']],
        ]])->assertOk()->assertJsonPath('Status', 200)->assertJsonCount(1, 'Response.Get.Vehicles')
            ->assertJsonCount(1, 'Response.Get.Contacts')->assertJsonMissingPath('Response.Get.Contacts.0.xero_id');
        $this->postJson('/api', ['credentials' => ['secret' => $token], 'update' => ['vehicles' => []]])->assertUnprocessable();
        $this->assertDatabaseMissing('dealer_api_logs', ['resource' => $token]);
        $this->assertStringNotContainsString($token, json_encode($credential->toArray()));
    }

    public function test_signed_vehicle_photos_are_private_and_revoked_by_key_rotation(): void
    {
        Storage::fake('local');
        [$dealer, $credential, $token] = $this->credential();
        $vehicle = $this->vehicle($dealer);
        $name = 'uploader-'.Str::uuid().'.jpg';
        $vehicle->extra->update(['image' => $name, 'images' => [$name]]);
        Storage::disk('local')->put(VehiclePhotos::path($vehicle, $name), 'test-photo');
        $url = $this->withToken($token)->getJson('/api/v1/vehicles')->assertOk()->json('data.0.images.0');
        $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->get(Str::before($url, '?'))->assertForbidden();
        $credential->update(['token_version' => Str::uuid()]);
        $this->get($url)->assertNotFound();
    }

    public function test_settings_rotate_key_without_storing_plaintext_and_block_other_roles(): void
    {
        [$dealer, $credential, $oldToken] = $this->credential();
        $user = User::factory()->create(['dealer_id' => $dealer->id, 'status' => 'active', 'type' => 'super admin', 'permissions' => 'super admin']);
        $newToken = $this->actingAs($user)->postJson(route('app.integrations.api.key'))->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('token');
        $this->assertNotSame($oldToken, $newToken);
        $this->assertSame(hash('sha256', $newToken), $credential->fresh()->token_hash);
        $this->assertStringNotContainsString($newToken, json_encode($credential->fresh()->toArray()));
        $this->withToken($oldToken)->getJson('/api/v1/vehicles')->assertUnauthorized();
        $this->withToken($newToken)->getJson('/api/v1/vehicles')->assertOk();
        $user->update(['type' => 'service advisor', 'permissions' => 'service advisor']);
        $this->postJson(route('app.integrations.api.key'))->assertForbidden();
    }

    public function test_vat_and_stocklists_preserve_labels_and_tenant_scope(): void
    {
        [$dealer, $credential, $token] = $this->credential();
        $credential->update(['scopes' => ['vat', 'stocklists']]);
        VatType::query()->create(['dealer_id' => $dealer->id, 'name' => 'Standard VAT']);
        Category::query()->create(['dealer_id' => $dealer->id, 'name' => 'Passenger vehicles']);
        VatType::query()->create(['dealer_id' => Dealer::factory()->create()->id, 'name' => 'Foreign VAT']);
        $this->withToken($token)->getJson('/api/v1/vat')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Standard VAT');
        $this->withToken($token)->getJson('/api/v1/stocklists')->assertOk()->assertJsonPath('data.0.title', 'Passenger vehicles');
    }

    public function test_lovable_key_rotates_independently_without_fixed_ip_and_remains_dealer_scoped(): void
    {
        [$dealer, $credential, $token] = $this->credential();
        $vehicle = $this->vehicle($dealer);
        $this->vehicle(Dealer::factory()->create());
        $user = User::factory()->forDealer($dealer)->create(['permissions' => 'administrator']);
        $secret = $this->actingAs($user)->postJson(route('app.integrations.api.lovable'), ['action' => 'generate'])->assertOk()->json('token');
        self::assertStringStartsWith('lv_', $secret);
        self::assertSame(hash('sha256', $token), $credential->fresh()->token_hash);
        $this->putJson(route('app.integrations.api.update'), ['enabled' => false, 'allowed_ips' => [], 'scopes' => ['vehicles']])->assertRedirect()->assertSessionHasNoErrors();
        self::assertArrayNotHasKey('lovable_token_hash', $credential->fresh()->toArray());
        $credential->update(['allowed_ips' => ['192.0.2.1']]);
        $this->withToken($secret)->getJson('/api/v1/vehicles')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $vehicle->id);
        $this->withToken($secret)->getJson('/api/v1/contacts')->assertForbidden();
        $this->postJson(route('app.integrations.api.lovable'), ['action' => 'revoke'])->assertOk();
        $this->withToken($secret)->getJson('/api/v1/vehicles')->assertUnauthorized();
        self::assertSame(hash('sha256', $token), $credential->fresh()->token_hash);
    }

    private function credential(): array
    {
        $dealer = Dealer::factory()->create(['status' => 'active']);
        $token = Str::random(64);
        $credential = DealerApiCredential::query()->create(['dealer_id' => $dealer->id, 'enabled' => true,
            'token_hash' => hash('sha256', $token), 'token_suffix' => substr($token, -8), 'token_version' => Str::uuid(),
            'allowed_ips' => ['127.0.0.1'], 'scopes' => ['vehicles', 'models']]);

        return [$dealer, $credential, $token];
    }

    private function vehicle(Dealer $dealer, string $advertise = 'yes'): Vehicle
    {
        $vehicle = Vehicle::query()->create(['dealer_id' => $dealer->id, 'registration' => '261D1',
            'make_name' => 'Toyota', 'model_name' => 'Corolla', 'purchase_price' => 12345]);
        VehicleExtra::query()->create(['id' => $vehicle->id, 'advertise' => $advertise]);

        return $vehicle;
    }
}
