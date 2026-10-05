<?php

namespace Tests\Feature;

use App\Models\Dealer;
use App\Models\Sale;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleExtra;
use App\Models\VehicleLog;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

final class VehicleWebsiteDetailsTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
    }

    public function test_imported_website_fields_features_and_dealer_scoped_price_history_are_displayed(): void
    {
        $dealer = Dealer::factory()->create();
        $vehicle = $this->vehicle($dealer);
        $vehicle->extra->update(['inc_vat_price_api' => 27000, 'vehicle_api' => ['trim' => 'Website trim', 'engine size' => '2000', 'body type' => 'SUV', 'fuel type' => 'Diesel'],
            'vehicle_description' => '<p>One owner &amp; serviced</p><p>Ready to drive</p><script>alert(1)</script>',
            'features' => ['specs_1' => '1', 'specs_59' => '59', 'specs_999' => '999'], 'exciting_features' => ['specs_59']]);
        $this->log($vehicle, 'created', '', '30000.00', '2026-08-01 10:00:00');
        $this->log($vehicle, 'updated', '30000.00', '28000.00', '2026-09-01 10:00:00');
        $this->log($vehicle, 'updated', '28000.00', '26000.00', '2026-10-01 10:00:00');
        $foreign = $this->log($vehicle, 'updated', '1', '9', '2026-10-02 10:00:00');
        $foreign->update(['dealer_id' => Dealer::factory()->create()->id]);
        $this->actingAs($this->user($dealer))->get(route('app.vehicles.show', $vehicle))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('vehicle.website.derivative', 'Website trim')->where('vehicle.website.engine_cc', '2000')
            ->where('vehicle.website.body_type', 'SUV')->where('vehicle.website.fuel_type', 'Diesel')
            ->where('vehicle.website.price_including_vat', 27000)->where('vehicle.website.feature_ids', [1, 59, 999])
            ->where('vehicle.website.features.0.name', 'Bluetooth')->where('vehicle.website.features.1.name', 'Apple CarPlay')
            ->where('vehicle.website.features.2.name', 'Feature #999')->where('vehicle.website.highlight_ids', [59])
            ->where('vehicle.website.description_text', "One owner & serviced\nReady to drive")
            ->where('vehicle.website.retail_history.current_price', 26000)->where('vehicle.website.retail_history.last_price', 28000)
            ->where('vehicle.website.retail_history.original_price', 30000)->where('vehicle.website.retail_history.current_date', '2026-10-01 10:00:00')
            ->where('vehicle.website.update_url', route('app.vehicles.website.update', $vehicle)));
    }

    public function test_website_edit_preserves_stock_accounting_and_unrelated_api_metadata(): void
    {
        $dealer = Dealer::factory()->create();
        $vehicle = $this->vehicle($dealer);
        $vehicle->extra->update(['vehicle_api' => ['trim' => 'Old', 'external_id' => 'preserve'], 'stocking_balance' => 12500, 'features' => ['specs_999' => '999']]);
        $this->actingAs($this->user($dealer, 'sales executive'))->patch(route('app.vehicles.website.update', $vehicle), [
            'price_including_vat' => 28000, 'derivative' => 'New website trim', 'engine_cc' => '1987', 'body_type' => '', 'fuel_type' => 'Hybrid',
            'description' => 'A well maintained vehicle.', 'feature_ids' => [59, 1, 999], 'highlight_ids' => [59, 1],
            'purchase_price' => 1, 'status' => 'sold', 'dealer_id' => 999,
        ])->assertSessionHasNoErrors();
        $vehicle->refresh();
        $this->assertSame('26000.00', $vehicle->sticker_price);
        $this->assertSame('20000.00', $vehicle->purchase_price);
        $this->assertSame('stock', $vehicle->status);
        $this->assertSame('12500.00', $vehicle->extra->stocking_balance);
        $this->assertSame(['trim' => 'New website trim', 'external_id' => 'preserve', 'engine size' => '1987', 'fuel type' => 'Hybrid'], $vehicle->extra->vehicle_api);
        $this->assertSame(['specs_59' => '59', 'specs_1' => '1', 'specs_999' => '999'], $vehicle->extra->features);
        $this->assertSame(['specs_59', 'specs_1'], $vehicle->extra->exciting_features);
        $this->assertDatabaseCount('vehicle_logs', 0);
    }

    public function test_retail_price_updates_are_logged_once_and_do_not_change_the_website_vat_price(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->user($dealer);
        $vehicle = $this->vehicle($dealer);
        $vehicle->extra->update(['inc_vat_price_api' => 29000]);
        foreach ([25000, 25000, 0, 24000] as $price) {
            $this->actingAs($user)->patch(route('app.vehicles.website.update', $vehicle), ['retail_price' => $price])->assertSessionHasNoErrors();
        }
        $this->assertDatabaseCount('vehicle_logs', 3);
        $this->assertDatabaseHas('vehicle_logs', ['vehicle_id' => $vehicle->id, 'dealer_id' => $dealer->id, 'user_id' => $user->id,
            'field' => 'vehicleStickerPrice', 'old_value' => '26000.00', 'new_value' => '25000.00']);
        $this->assertSame('24000.00', $vehicle->fresh()->sticker_price);
        $this->assertEquals(29000, $vehicle->extra->fresh()->inc_vat_price_api);
        $this->actingAs($user)->get(route('app.vehicles.show', $vehicle))->assertInertia(fn (Assert $page) => $page
            ->where('vehicle.website.retail_history.last_price', 25000)->where('vehicle.website.retail_history.original_price', 26000)
            ->where('vehicle.website.retail_history.original_date', null));
    }

    public function test_invalid_prices_features_highlights_and_oversized_api_fields_do_not_write(): void
    {
        $dealer = Dealer::factory()->create();
        $vehicle = $this->vehicle($dealer);
        $this->actingAs($this->user($dealer));
        foreach ([['retail_price' => '-1'], ['retail_price' => '2.123'], ['feature_ids' => [123456]],
            ['feature_ids' => [1], 'highlight_ids' => [59]], ['feature_ids' => [1, 2, 3, 4, 5, 6], 'highlight_ids' => [1, 2, 3, 4, 5, 6]],
            ['derivative' => str_repeat('x', 255), 'engine_cc' => str_repeat('y', 255)], ['derivative' => str_repeat('é', 100)]] as $data) {
            $this->patchJson(route('app.vehicles.website.update', $vehicle), $data)->assertUnprocessable();
        }
        $this->assertSame('26000.00', $vehicle->fresh()->sticker_price);
        $this->assertDatabaseCount('vehicle_logs', 0);
    }

    public function test_margin_is_visible_only_to_managers_and_administrators_and_matches_the_legacy_formula(): void
    {
        $dealer = Dealer::factory()->create();
        $vehicle = $this->vehicle($dealer);
        $vatId = DB::table('vat_types')->insertGetId(['dealer_id' => $dealer->id, 'name' => 'Margin', 'scheme' => 'margin', 'rate' => 0]);
        $vehicle->update(['vat_type_id' => $vatId]);
        $vehicle->extra->update(['inc_vat_price_api' => 26150]);
        foreach (['sales executive', 'accounts', 'salesperson', 'service manager'] as $role) {
            $this->actingAs($this->user($dealer, $role))->get(route('app.vehicles.show', $vehicle))->assertInertia(fn (Assert $page) => $page
                ->where('vehicle.website.can_view_margin', false)->where('vehicle.website.margin', null));
        }
        foreach (['sales manager', 'administrator', 'super admin'] as $role) {
            $this->actingAs($this->user($dealer, $role))->get(route('app.vehicles.show', $vehicle))->assertInertia(fn (Assert $page) => $page
                ->where('vehicle.website.can_view_margin', true)->where('vehicle.website.margin', 5000));
        }
    }

    public function test_foreign_dealers_read_only_roles_and_sold_vehicles_cannot_edit_website_fields(): void
    {
        $dealer = Dealer::factory()->create();
        $vehicle = $this->vehicle($dealer);
        $this->actingAs($this->user(Dealer::factory()->create()))->patch(route('app.vehicles.website.update', $vehicle), ['retail_price' => 1])->assertNotFound();
        $this->actingAs($this->user($dealer, 'service manager'))->patch(route('app.vehicles.website.update', $vehicle), ['retail_price' => 1])->assertForbidden();
        $vehicle->update(['status' => 'sold']);
        $sale = Sale::query()->create(['dealer_id' => $dealer->id, 'vehicle_id' => $vehicle->id, 'status' => 'sold', 'retail_price' => 27000, 'date' => now()]);
        $user = $this->user($dealer);
        $this->actingAs($user)->patch(route('app.vehicles.website.update', $vehicle), ['retail_price' => 1])->assertForbidden();
        $this->actingAs($user)->get(route('app.vehicle-sales.show', $sale))->assertInertia(fn (Assert $page) => $page
            ->where('vehicle_details.website.derivative', 'Luna')->where('vehicle_details.website.update_url', null)
            ->where('vehicle_details.website.retail_history.current_price', 26000));
    }

    public function test_both_windscreen_orientations_generate_pdfs_and_are_dealer_scoped(): void
    {
        $dealer = Dealer::factory()->create();
        $vehicle = $this->vehicle($dealer);
        foreach (['portrait' => '/MediaBox [0 0 595.280 841.890]', 'landscape' => '/MediaBox [0 0 841.890 595.280]'] as $orientation => $dimensions) {
            $response = $this->actingAs($this->user($dealer))->get(route('app.vehicles.windscreen', [$vehicle, $orientation]))->assertOk();
            $response->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF-', $response->getContent());
            $this->assertStringContainsString($dimensions, $response->getContent());
        }
        $this->actingAs($this->user(Dealer::factory()->create()))->get(route('app.vehicles.windscreen', [$vehicle, 'portrait']))->assertNotFound();
        $this->actingAs($this->user($dealer))->get(route('app.vehicles.windscreen', [$vehicle, 'invalid']))->assertNotFound();
    }

    private function log(Vehicle $vehicle, string $event, string $old, string $new, string $date): VehicleLog
    {
        return $vehicle->vehicleLogs()->create(['dealer_id' => $vehicle->dealer_id, 'field' => 'vehicleStickerPrice', 'event' => $event,
            'old_value' => $old, 'new_value' => $new, 'date' => $date]);
    }

    private function vehicle(Dealer $dealer): Vehicle
    {
        $vehicle = Vehicle::query()->create(['dealer_id' => $dealer->id, 'status' => 'stock', 'registration' => '261-D-100', 'chassis' => 'VIN1234',
            'make_name' => 'Toyota', 'model_name' => 'Corolla', 'trim' => 'Luna', 'stock_number' => 100, 'sticker_price' => 26000, 'purchase_price' => 20000]);
        VehicleExtra::query()->create(['id' => $vehicle->id, 'engine' => '1800', 'body' => 'Hatchback', 'fuel' => 'Petrol']);

        return $vehicle->load('extra');
    }

    private function user(Dealer $dealer, string $role = 'sales manager'): User
    {
        return User::factory()->forDealer($dealer)->create(['permissions' => $role, 'type' => $role]);
    }
}
