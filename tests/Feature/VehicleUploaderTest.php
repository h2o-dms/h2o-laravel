<?php

namespace Tests\Feature;

use App\Models\Apr;
use App\Models\Dealer;
use App\Models\Keyboard;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleExtra;
use App\Vehicles\VehiclePhotos;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

final class VehicleUploaderTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
        Storage::fake('local');
        Storage::fake('legacy_uploads');
    }

    public function test_listing_filters_search_sort_and_dealer_scope(): void
    {
        $dealer = Dealer::factory()->create();
        $advertised = $this->vehicle($dealer, 1);
        $advertised->extra->update(['advertise' => 'yes']);
        $notAdvertised = $this->vehicle($dealer, 2);
        $pending = $this->vehicle($dealer, 3);
        $pending->update(['status' => 'awaiting approval']);
        $sold = $this->vehicle($dealer, 4);
        $sold->update(['status' => 'sold']);
        $archived = $this->vehicle($dealer, 5);
        $archived->update(['archive' => true]);
        $this->vehicle(Dealer::factory()->create(), 6)->extra->update(['advertise' => 'yes']);
        $this->actingAs($this->user($dealer, 'service advisor'))->get(route('app.uploader.index'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('App/Uploader/Index')->where('auth.can.manage_uploader', true)
                ->where('vehicles.total', 1)->where('vehicles.data.0.id', $advertised->id)->where('counts.all', 3)
                ->where('counts.advertised', 1)->where('counts.not-advertised', 2)->missing('vehicles.data.0.purchase_price'));
        $this->get(route('app.uploader.index', ['category' => 'not-advertised', 'sort' => 'registration', 'direction' => 'asc']))
            ->assertInertia(fn (Assert $p) => $p->where('vehicles.total', 2)->where('vehicles.data.0.id', $notAdvertised->id));
        $this->get(route('app.uploader.index', ['category' => 'all', 'search' => 'Toyota Corolla 261-D-3']))
            ->assertInertia(fn (Assert $p) => $p->where('vehicles.total', 1)->where('vehicles.data.0.id', $pending->id));
        $this->getJson(route('app.uploader.index', ['sort' => 'password']))->assertUnprocessable();
    }

    public function test_editing_preserves_accounting_and_metadata_and_finance_uses_legacy_factors(): void
    {
        $dealer = Dealer::factory()->create();
        $vehicle = $this->vehicle($dealer);
        $vehicle->extra->update(['stocking_balance' => 17000, 'vehicle_api' => ['external_id' => 'retain'],
            'import_data' => ['price' => 10000], 'finance_option_api' => ['provider' => 'retain']]);
        $apr = Apr::query()->create(['name' => '9.9%', 'periods' => ['3 years' => 32.5, '4 years' => 25, '5 years' => 21, 'bad' => 'bad']]);
        $salesperson = $this->user($dealer, 'sales executive');
        $this->actingAs($this->user($dealer, 'service advisor'))->patch(route('app.uploader.update', $vehicle), [
            'retail_price' => 25000, 'price_including_vat' => 26000, 'advertise' => true, 'chassis' => ' new vin ',
            'colour' => 'Blue', 'doors' => 5, 'seats' => 5, 'owners' => 2, 'transmission' => 'Automatic', 'odometer' => 12345,
            'emissions' => '110', 'first_reg' => '2020-01-01', 'original_registration' => 'UK123', 'salesperson_id' => $salesperson->id,
            'finance_deposit' => 5000, 'apr_id' => $apr->id, 'derivative' => 'Web trim', 'description' => 'Fresh description',
            'feature_ids' => [1, 59], 'highlight_ids' => [59], 'dealer_id' => 999, 'purchase_price' => 1, 'status' => 'sold',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $vehicle->refresh();
        $this->assertSame('stock', $vehicle->status);
        $this->assertSame('20000.00', $vehicle->purchase_price);
        $this->assertSame('NEWVIN', $vehicle->chassis);
        $this->assertSame('25000.00', $vehicle->sticker_price);
        $this->assertSame('17000.00', $vehicle->extra->stocking_balance);
        $this->assertSame('yes', $vehicle->extra->advertise);
        $this->assertSame(['external_id' => 'retain', 'trim' => 'Web trim'], $vehicle->extra->vehicle_api);
        $this->assertSame('retain', $vehicle->extra->finance_option_api['provider']);
        $this->assertSame(10000, $vehicle->extra->import_data['price']);
        $this->assertDatabaseHas('vehicle_logs', ['vehicle_id' => $vehicle->id, 'old_value' => '26000.00', 'new_value' => '25000.00']);
        $this->get(route('app.uploader.edit', $vehicle))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('App/Uploader/Edit')->where('finance.payments.3 years', 650)->where('finance.payments.4 years', 500)
            ->where('finance.payments.5 years', 420)->where('website.update_url', route('app.uploader.update', $vehicle))
            ->where('website.can_view_margin', false)->missing('details.purchase_price'));
    }

    public function test_all_legacy_uploader_roles_can_edit_but_foreign_sold_archived_and_technician_access_is_denied(): void
    {
        $dealer = Dealer::factory()->create();
        $vehicle = $this->vehicle($dealer);
        foreach (['accounts', 'sales manager', 'sales executive', 'salesperson', 'service manager', 'service advisor', 'parts advisor', 'administrator', 'super admin'] as $role) {
            $this->actingAs($this->user($dealer, $role))->patch(route('app.uploader.update', $vehicle), ['colour' => 'Red'])->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->actingAs($this->user($dealer, 'technician'))->get(route('app.uploader.index'))->assertForbidden();
        $this->post(route('app.uploader.photos.store', $vehicle), ['photos' => [UploadedFile::fake()->image('x.jpg')]])->assertForbidden();
        $this->actingAs($this->user(Dealer::factory()->create()))->get(route('app.uploader.edit', $vehicle))->assertNotFound();
        $this->patch(route('app.uploader.update', $vehicle), ['colour' => 'Foreign'])->assertNotFound();
        $this->actingAs($this->user($dealer));
        $vehicle->update(['archive' => true]);
        $this->get(route('app.uploader.edit', $vehicle))->assertForbidden();
        $vehicle->update(['archive' => false, 'status' => 'sold']);
        $this->patch(route('app.uploader.update', $vehicle), ['retail_price' => 1])->assertForbidden();
        $this->post(route('app.uploader.photos.store', $vehicle), ['photos' => [UploadedFile::fake()->image('x.jpg')]])->assertForbidden();
        $this->assertSame('26000.00', $vehicle->fresh()->sticker_price);
    }

    public function test_photo_upload_primary_order_read_and_removal_flow(): void
    {
        $dealer = Dealer::factory()->create();
        $vehicle = $this->vehicle($dealer);
        $this->actingAs($this->user($dealer))->post(route('app.uploader.photos.store', $vehicle), [
            'photos' => [UploadedFile::fake()->image('front.jpg'), UploadedFile::fake()->image('rear.png')],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $vehicle->refresh();
        $first = $vehicle->extra->image;
        $second = $vehicle->extra->images[0];
        Storage::disk('local')->assertExists(VehiclePhotos::path($vehicle, $first));
        $this->get(VehiclePhotos::url($vehicle, $first))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $revision = VehiclePhotos::revision($vehicle);
        $this->patch(route('app.uploader.photos.update', $vehicle), ['revision' => $revision, 'operation' => 'order', 'names' => [$second, $first]])
            ->assertRedirect()->assertSessionHasNoErrors();
        $vehicle->refresh();
        $this->assertSame($second, $vehicle->extra->image);
        $this->get(route('app.vehicles.show', $vehicle))->assertInertia(fn (Assert $p) => $p->where('vehicle.image', VehiclePhotos::url($vehicle, $second)));
        $this->actingAs($this->user(Dealer::factory()->create()))->get(VehiclePhotos::url($vehicle, $second))->assertNotFound();
        $this->post(route('app.uploader.photos.store', $vehicle), ['photos' => [UploadedFile::fake()->image('foreign.jpg')]])->assertNotFound();
        $this->actingAs($this->user($dealer, 'service advisor'))->patch(route('app.uploader.photos.update', $vehicle), [
            'revision' => VehiclePhotos::revision($vehicle), 'operation' => 'remove', 'names' => [$second],
        ])->assertSessionHasNoErrors();
        $vehicle->refresh();
        $this->assertSame($first, $vehicle->extra->image);
        Storage::disk('local')->assertMissing(VehiclePhotos::path($vehicle, $second));
        $this->get(VehiclePhotos::url($vehicle, $second))->assertNotFound();
        $this->patch(route('app.uploader.photos.update', $vehicle), ['revision' => VehiclePhotos::revision($vehicle), 'operation' => 'remove', 'names' => [$first]])->assertSessionHasNoErrors();
        $this->assertSame('', $vehicle->fresh()->extra->image);
        $this->assertSame([], $vehicle->fresh()->extra->images);
        Storage::disk('local')->assertMissing(VehiclePhotos::path($vehicle, $first));
    }

    public function test_stale_photo_changes_invalid_orders_and_unsafe_files_are_rejected_without_data_loss(): void
    {
        $dealer = Dealer::factory()->create();
        $vehicle = $this->vehicle($dealer);
        $vehicle->extra->update(['image' => 'legacy.jpg']);
        $oldRevision = VehiclePhotos::revision($vehicle->refresh());
        $this->actingAs($this->user($dealer))->post(route('app.uploader.photos.store', $vehicle), ['photos' => [UploadedFile::fake()->image('new.jpg')]])->assertSessionHasNoErrors();
        $vehicle->refresh();
        $names = VehiclePhotos::names($vehicle);
        $this->patchJson(route('app.uploader.photos.update', $vehicle), ['revision' => $oldRevision, 'operation' => 'remove', 'names' => ['legacy.jpg']])->assertUnprocessable();
        foreach ([['legacy.jpg'], [...$names, 'unknown.jpg'], [$names[0], $names[0]], ['../escape.jpg']] as $invalid) {
            $this->patchJson(route('app.uploader.photos.update', $vehicle), ['revision' => VehiclePhotos::revision($vehicle), 'operation' => 'order', 'names' => $invalid])->assertUnprocessable();
        }
        $this->postJson(route('app.uploader.photos.store', $vehicle), ['photos' => [UploadedFile::fake()->create('script.svg', 1, 'image/svg+xml')]])->assertUnprocessable();
        $this->postJson(route('app.uploader.photos.store', $vehicle), ['photos' => [UploadedFile::fake()->image('big.jpg')->size(6000)]])->assertUnprocessable();
        $this->assertSame($names, VehiclePhotos::names($vehicle->refresh()));
        $beforeFiles = Storage::disk('local')->allFiles();
        $vehicle->extra->update(['image' => 'legacy.jpg', 'images' => array_map(fn ($i) => 'photo-'.$i.'.jpg', range(1, 99))]);
        $this->postJson(route('app.uploader.photos.store', $vehicle), ['photos' => [UploadedFile::fake()->image('over-limit.jpg')]])->assertUnprocessable();
        $this->assertCount(100, VehiclePhotos::names($vehicle->refresh()));
        $this->assertSame($beforeFiles, Storage::disk('local')->allFiles());
    }

    public function test_imported_photos_are_read_from_the_vehicle_directory_and_removing_them_preserves_legacy_files(): void
    {
        $dealer = Dealer::factory()->create();
        $vehicle = $this->vehicle($dealer);
        $vehicle->extra->update(['image' => 'legacy.jpg', 'images' => ['https://example.test/car.jpg']]);
        $path = 'sys_dealers/'.$dealer->id.'/cars/'.$vehicle->id.'/legacy.jpg';
        $file = UploadedFile::fake()->image('legacy.jpg');
        Storage::disk('legacy_uploads')->put($path, file_get_contents($file->getPathname()));
        $this->actingAs($this->user($dealer))->get(VehiclePhotos::url($vehicle, 'legacy.jpg'))->assertOk();
        $this->get(route('app.uploader.photos.show', ['vehicle' => $vehicle->id, 'filename' => 'unattached.jpg']))->assertNotFound();
        $this->patch(route('app.uploader.photos.update', $vehicle), ['revision' => VehiclePhotos::revision($vehicle->refresh()), 'operation' => 'remove', 'names' => VehiclePhotos::names($vehicle)])
            ->assertSessionHasNoErrors();
        Storage::disk('legacy_uploads')->assertExists($path);
        $this->assertSame([], VehiclePhotos::names($vehicle->refresh()));
    }

    public function test_deposit_key_position_apr_and_salesperson_validation(): void
    {
        $dealer = Dealer::factory()->create();
        $vehicle = $this->vehicle($dealer);
        $other = $this->vehicle($dealer, 2);
        $board = Keyboard::query()->create(['dealer_id' => $dealer->id, 'name' => 'Main', 'positions' => 10, 'status' => 'active']);
        $other->extra->update(['key_location' => $board->id, 'key_position' => 2]);
        $foreign = Dealer::factory()->create();
        $foreignBoard = Keyboard::query()->create(['dealer_id' => $foreign->id, 'name' => 'Foreign', 'positions' => 10, 'status' => 'active']);
        $foreignPerson = $this->user($foreign);
        $technician = $this->user($dealer, 'technician');
        $this->actingAs($this->user($dealer));
        $vehicle->update(['salesperson_id' => 0]);
        $this->get(route('app.uploader.edit', $vehicle))->assertInertia(fn (Assert $p) => $p->where('details.salesperson_id', null));
        $this->patch(route('app.uploader.update', $vehicle), ['salesperson_id' => 0, 'colour' => 'White'])->assertSessionHasNoErrors();
        foreach ([['finance_deposit' => 26001], ['finance_deposit' => -1], ['apr_id' => 9999], ['finance_deposit' => '2.123'],
            ['key_location' => $board->id, 'key_position' => 2], ['key_location' => $board->id, 'key_position' => 11],
            ['key_location' => $foreignBoard->id, 'key_position' => 1], ['salesperson_id' => $foreignPerson->id], ['salesperson_id' => $technician->id], ['chassis' => $other->chassis]] as $data) {
            $this->patchJson(route('app.uploader.update', $vehicle), $data)->assertUnprocessable();
        }
        $this->patch(route('app.uploader.update', $vehicle), ['key_location' => $board->id, 'key_position' => 3])->assertSessionHasNoErrors();
        $this->assertSame('Main (3)', $vehicle->fresh()->extra->key_location_text);
        $this->patch(route('app.uploader.update', $vehicle), ['key_position' => 4])->assertSessionHasNoErrors();
        $this->assertSame('Main (4)', $vehicle->fresh()->extra->key_location_text);
        $this->patch(route('app.uploader.update', $vehicle), ['key_location' => null, 'key_position' => null, 'advertise' => false])->assertSessionHasNoErrors();
        $this->assertSame('x', $vehicle->fresh()->extra->price_check);
        $this->assertDatabaseCount('vehicle_logs', 0);
    }

    public function test_upload_creates_missing_extras_without_changing_stock_fields(): void
    {
        $dealer = Dealer::factory()->create();
        $vehicle = $this->vehicle($dealer);
        $vehicle->extra()->delete();
        $this->actingAs($this->user($dealer))->post(route('app.uploader.photos.store', $vehicle), ['photos' => [UploadedFile::fake()->image('new.jpg')]])
            ->assertRedirect()->assertSessionHasNoErrors();
        $vehicle->refresh();
        $this->assertNotEmpty($vehicle->extra->image);
        $this->assertSame('no', $vehicle->extra->advertise);
        $this->assertSame('26000.00', $vehicle->sticker_price);
    }

    private function vehicle(Dealer $dealer, int $number = 1): Vehicle
    {
        $vehicle = Vehicle::query()->create(['dealer_id' => $dealer->id, 'status' => 'stock', 'archive' => false, 'registration' => '261-D-'.$number,
            'chassis' => 'VIN'.$number, 'make_name' => 'Toyota', 'model_name' => 'Corolla', 'trim' => 'Luna', 'stock_number' => $number,
            'sticker_price' => 26000, 'purchase_price' => 20000]);
        VehicleExtra::query()->create(['id' => $vehicle->id, 'colour' => 'Black', 'engine' => '1800', 'body' => 'Hatchback', 'fuel' => 'Petrol']);

        return $vehicle->load('extra');
    }

    private function user(Dealer $dealer, string $role = 'sales manager'): User
    {
        return User::factory()->forDealer($dealer)->create(['permissions' => $role, 'type' => $role]);
    }
}
