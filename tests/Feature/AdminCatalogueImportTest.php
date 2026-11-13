<?php

namespace Tests\Feature;

use App\DealerInfo\DealerAssetStorage;
use App\Integrations\DealerIntegrationSettings;
use App\Integrations\MotorcheckClient;
use App\Integrations\MotorcheckVehicleLookup;
use App\Models\Apr;
use App\Models\Contact;
use App\Models\Dealer;
use App\Models\DealerImport;
use App\Models\FinancialDocument;
use App\Models\JobCard;
use App\Models\Option;
use App\Models\Part;
use App\Models\Sale;
use App\Models\SaleFinancial;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleExtra;
use App\Models\VehicleModel;
use App\Vehicles\VehicleAdvertFinance;
use App\Vehicles\VehicleOptions;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesJobCardWorkflowSchema;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;
use ZipArchive;

final class AdminCatalogueImportTest extends TestCase
{
    use CreatesJobCardWorkflowSchema, CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
        $this->createWorkflowSchema();
        (require database_path('migrations/2026_10_06_300000_add_admin_catalogue_and_dealer_imports.php'))->up();
        $this->withoutMiddleware(PreventRequestForgery::class);
        Storage::fake('local');
        Mail::fake();
        Http::preventStrayRequests();
        config()->set('queue.connections.integrations-long', ['driver' => 'sync']);
        Schema::table('job_cards', function (Blueprint $table): void {
            $table->integer('financial_document_id')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->date('closure_document_date')->nullable();
            foreach (['closure_net_total', 'closure_vat_total', 'closure_gross_total'] as $field) {
                $table->decimal($field, 14, 2)->default(0);
            }
        });
        Schema::table('job_cards_extras', function (Blueprint $table): void {
            $table->timestamp('collection')->nullable();
            $table->string('final_check')->nullable();
            $table->timestamp('final_check_date')->nullable();
            $table->string('promotion_used')->nullable();
            $table->string('annual_mileage')->nullable();
            $table->integer('technician_id')->nullable()->change();
        });
        Schema::table('job_cards_lines', function (Blueprint $table): void {
            foreach (['net_amount_snapshot', 'vat_amount_snapshot', 'gross_amount_snapshot'] as $field) {
                $table->decimal($field, 14, 2)->nullable();
            }
        });
    }

    public function test_catalogue_requires_explicit_admin_permission(): void
    {
        $user = $this->admin(['dealers.view']);
        $this->actingAs($user, 'admin')->get(route('admin.catalogue.index'))->assertForbidden();
        $this->actingAs($user, 'admin')->post(route('admin.catalogue.aprs.store'), $this->aprData())->assertForbidden();
        $this->actingAs($user, 'admin')->get(route('admin.dealer-imports.index'))->assertForbidden();
    }

    public function test_apr_archive_preserves_references_and_existing_finance_while_removing_new_selection(): void
    {
        $this->actingAs($this->admin(), 'admin')->post(route('admin.catalogue.aprs.store'), $this->aprData())->assertSessionHasNoErrors();
        $apr = Apr::firstOrFail();
        $this->assertSame('29.98', $apr->periods['3 years']);
        $this->actingAs($this->admin(), 'admin')->put(route('admin.catalogue.aprs.update', $apr), [...$this->aprData(), 'status' => 'archived'])->assertSessionHasNoErrors();
        $this->assertSame(0, Apr::query()->selectable()->count());
        $this->assertSame(1, Apr::count());
        $vehicle = new Vehicle(['sticker_price' => 10000]);
        $vehicle->setRelation('extra', new VehicleExtra(['finance_option_api' => ['vehicle apr' => $apr->id, 'finance deposit' => 0]]));
        $this->assertSame(299.8, VehicleAdvertFinance::forVehicle($vehicle)['payments']['3 years']);
        $this->assertSame([], VehicleAdvertFinance::options($vehicle));
    }

    public function test_catalogue_validates_factors_duplicates_and_motorcheck_aliases(): void
    {
        $this->actingAs($this->admin(), 'admin')->post(route('admin.catalogue.aprs.store'), [...$this->aprData(), 'periods' => ['3 years' => -1]])->assertSessionHasErrors(['periods']);
        $model = ['make' => 'Volkswagen', 'name' => 'Golf', 'motorcheck_make' => 'VW', 'motorcheck_model' => 'GOLF', 'status' => 'active'];
        $this->post(route('admin.catalogue.models.store'), $model)->assertSessionHasNoErrors();
        $this->post(route('admin.catalogue.models.store'), $model)->assertSessionHasErrors('name');
        $this->assertSame('VW', VehicleModel::firstOrFail()->motorcheck_make);
        $this->put(route('admin.catalogue.types.update'), ['fuels' => [['name' => 'Petrol', 'motorcheck' => 'petrol', 'status' => 'active'], ['name' => 'Hybrid', 'motorcheck' => 'petrol', 'status' => 'active']], 'bodies' => []])->assertSessionHasErrors('fuels');
        $this->put(route('admin.catalogue.types.update'), ['fuels' => [['name' => 'Hybrid', 'motorcheck' => 'petrol/electric,hybrid', 'status' => 'active']], 'bodies' => [['name' => 'SUV', 'motorcheck' => 'SPORT UTILITY', 'status' => 'archived']]])->assertSessionHasNoErrors();
        $this->assertSame('archived', json_decode(Option::where('title', 'body types')->value('value'), true)[0]['status']);
    }

    public function test_upload_only_previews_and_execute_remaps_dealer_ids_without_external_requests(): void
    {
        $dealer = Dealer::factory()->create();
        $other = Dealer::factory()->create();
        Contact::create(['dealer_id' => $other->id, 'first_name' => 'Other', 'last_name' => 'Dealer', 'email' => '', 'phone_number' => '', 'type' => 'customer', 'status' => 'active']);
        $this->actingAs($this->admin(), 'admin')->post(route('admin.dealer-imports.store'), ['dealer_id' => $dealer->id, 'package' => $this->package(['contacts' => [['custId' => 77, 'custFirstName' => 'Ada', 'custLastName' => 'Lovelace', 'custEmail' => 'ada@example.ie', 'custXeroId' => 'xero-imported']]])])->assertSessionHasNoErrors();
        $import = DealerImport::firstOrFail();
        $this->assertSame('preview', $import->status);
        $this->assertSame(1, Contact::count());
        $this->post(route('admin.dealer-imports.execute', $import), ['confirmed' => true])->assertSessionHasNoErrors();
        $this->assertSame('completed', $import->fresh()->status);
        $contact = Contact::where('dealer_id', $dealer->id)->firstOrFail();
        $this->assertNotSame(77, $contact->id);
        $this->assertSame('xero-imported', $contact->xero_id);
        $this->assertSame('no', $contact->gdpr['email']);
        $this->assertSame(1, Contact::where('dealer_id', $other->id)->count());
        $this->post(route('admin.dealer-imports.execute', $import), ['confirmed' => true])->assertSessionHasErrors('confirmed');
        $this->assertSame(2, Contact::count());
        Mail::assertNothingSent();
        Http::assertNothingSent();
    }

    public function test_catalogue_motorcheck_aliases_resolve_to_active_canonical_model_and_types(): void
    {
        $dealer = Dealer::factory()->create();
        $model = VehicleModel::create(['make' => 'Volkswagen', 'name' => 'Golf', 'motorcheck_make' => 'VW', 'motorcheck_model' => 'GOLF', 'status' => 'active']);
        VehicleModel::create(['make' => 'Archived make', 'name' => 'Archived model', 'motorcheck_make' => 'VW', 'motorcheck_model' => 'GOLF', 'status' => 'archived']);
        Option::create(['title' => 'fuel types', 'value' => json_encode([['name' => 'Hybrid Petrol', 'motorcheck' => 'petrol/electric', 'status' => 'active']])]);
        $settings = \Mockery::mock(DealerIntegrationSettings::class);
        $settings->shouldReceive('motorcheckCredentials')->once()->with($dealer->id)->andReturn(['username' => 'test', 'password' => 'test']);
        $client = \Mockery::mock(MotorcheckClient::class);
        $client->shouldReceive('lookup')->once()->andReturn(['make' => 'VW', 'model' => 'GOLF', 'fuel' => 'petrol/electric']);
        $result = (new MotorcheckVehicleLookup($settings, $client))->lookup($dealer->id, '161D1');
        $this->assertSame($model->id, $result['vehicle']['model_id']);
        $this->assertSame('Volkswagen', $result['vehicle']['make_name']);
        $this->assertSame('Hybrid Petrol', $result['vehicle']['fuel']);
    }

    public function test_dealer_catalogue_extends_vehicle_options_and_motorcheck_only_for_its_owner(): void
    {
        $dealer = Dealer::factory()->create();
        $other = Dealer::factory()->create();
        $actor = User::factory()->forDealer($dealer)->create(['permissions' => 'administrator']);
        $otherActor = User::factory()->forDealer($other)->create(['permissions' => 'administrator']);
        $global = VehicleModel::create(['make' => 'Ford', 'name' => 'Focus', 'status' => 'active']);
        Option::create(['title' => 'fuel types', 'value' => json_encode([['name' => 'Diesel']])]);
        $modelData = ['make' => 'AgriCo', 'name' => 'Field 80', 'motorcheck_make' => 'AGRI CO', 'motorcheck_model' => 'F80', 'status' => 'active'];
        $types = [
            'fuels' => [['name' => 'Hydrogen', 'motorcheck' => 'FCELL', 'status' => 'active']],
            'bodies' => [['name' => 'Tractor', 'motorcheck' => 'AGRI', 'status' => 'active']],
        ];

        $this->actingAs($actor)->post(route('app.vehicle-catalogue.models.store'), $modelData + ['dealer_id' => $other->id])
            ->assertSessionHasNoErrors();
        $model = VehicleModel::query()->where('dealer_id', $dealer->id)->sole();
        $this->post(route('app.vehicle-catalogue.models.store'), $modelData)->assertSessionHasErrors('name');
        $this->put(route('app.vehicle-catalogue.types.update'), $types)->assertSessionHasNoErrors();
        $this->get(route('app.vehicle-catalogue.index'))->assertInertia(fn (Assert $page) => $page
            ->has('models', 1)->where('models.0.id', $model->id)
            ->where('models.0.update_url', route('app.vehicle-catalogue.models.update', $model))
            ->has('global_models.data', 1)->where('global_models.data.0.id', $global->id)
            ->missing('global_models.data.0.update_url'));
        $this->put(route('app.vehicle-catalogue.models.update', $global), $modelData)->assertNotFound();

        $options = app(VehicleOptions::class)->forDealer($dealer->id);
        $this->assertSame([$model->id, $global->id], $options['models']->pluck('id')->all());
        $this->assertSame(['Diesel', 'Hydrogen'], $options['fuel_types']);
        $this->assertSame(['Tractor'], $options['body_types']);
        $otherOptions = app(VehicleOptions::class)->forDealer($other->id);
        $this->assertSame([$global->id], $otherOptions['models']->pluck('id')->all());
        $this->assertSame(['Diesel'], $otherOptions['fuel_types']);
        $this->assertSame([], $otherOptions['body_types']);

        $settings = \Mockery::mock(DealerIntegrationSettings::class);
        $settings->shouldReceive('motorcheckCredentials')->once()->with($dealer->id)->andReturn(['username' => 'test', 'password' => 'test']);
        $settings->shouldReceive('motorcheckCredentials')->once()->with($other->id)->andReturn(['username' => 'test', 'password' => 'test']);
        $client = \Mockery::mock(MotorcheckClient::class);
        $client->shouldReceive('lookup')->twice()->andReturn(['make' => 'AGRI CO', 'model' => 'F80', 'fuel' => 'FCELL', 'body' => 'AGRI']);
        $lookup = new MotorcheckVehicleLookup($settings, $client);
        $ownVehicle = $lookup->lookup($dealer->id, '161D1')['vehicle'];
        $this->assertSame($model->id, $ownVehicle['model_id']);
        $this->assertSame('Field 80', $ownVehicle['model_name']);
        $this->assertSame('Hydrogen', $ownVehicle['fuel']);
        $this->assertSame('Tractor', $ownVehicle['body']);
        $otherVehicle = $lookup->lookup($other->id, '161D1')['vehicle'];
        $this->assertNull($otherVehicle['model_id']);
        $this->assertSame('FCELL', $otherVehicle['fuel']);
        $this->assertSame('AGRI', $otherVehicle['body']);

        $this->actingAs($otherActor)->get(route('app.vehicle-catalogue.index'))->assertInertia(
            fn (Assert $page) => $page->component('App/VehicleCatalogue/Index')->has('models', 0)->has('fuels', 0)->has('bodies', 0)
                ->has('global_models.data', 1)->where('global_models.data.0.id', $global->id),
        );
        $this->put(route('app.vehicle-catalogue.models.update', $model), $modelData)->assertNotFound();
        $this->actingAs($this->admin(), 'admin')->put(route('admin.catalogue.models.update', $model), $modelData)->assertNotFound();

        $this->actingAs($actor)->put(route('app.vehicle-catalogue.models.update', $model), [...$modelData, 'status' => 'archived'])
            ->assertSessionHasNoErrors();
        $this->assertSame([$global->id], app(VehicleOptions::class)->forDealer($dealer->id)['models']->pluck('id')->all());
        $this->assertDatabaseHas('models', ['id' => $model->id, 'status' => 'archived']);
    }

    public function test_global_models_can_be_searched_and_paginated_without_exposing_private_models(): void
    {
        $dealer = Dealer::factory()->create();
        $other = Dealer::factory()->create();
        $actor = User::factory()->forDealer($dealer)->create(['permissions' => 'administrator']);
        foreach (range(1, 16) as $number) {
            VehicleModel::create(['make' => 'AgriCo', 'name' => sprintf('Field %02d', $number), 'status' => 'active']);
        }
        VehicleModel::create(['dealer_id' => $other->id, 'make' => 'AgriCo', 'name' => 'Field 17', 'status' => 'active']);
        $url = route('app.vehicle-catalogue.index', ['global_search' => 'AgriCo']);
        $this->actingAs($actor)->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('global_models.total', 16)->has('global_models.data', 15)
            ->where('global_models.next_page_url', route('app.vehicle-catalogue.index', ['global_search' => 'AgriCo', 'global_page' => 2])));
        $this->get($url.'&global_page=2')->assertInertia(fn (Assert $page) => $page
            ->has('global_models.data', 1)->where('global_models.data.0.name', 'Field 16'));
        $this->get(route('app.vehicle-catalogue.index', ['global_search' => 'Field 16']))->assertInertia(fn (Assert $page) => $page
            ->where('global_models.total', 1)->where('global_models.data.0.name', 'Field 16'));
    }

    public function test_preview_rejects_invalid_numeric_values_and_existing_destination_records(): void
    {
        $dealer = Dealer::factory()->create();
        $this->actingAs($this->admin(), 'admin');
        Part::create(['dealer_id' => $dealer->id, 'name' => 'Existing', 'code' => 'FILTER', 'status' => 'active', 'stock' => 0]);
        foreach ([['partId' => 1, 'partNumber' => 'FILTER', 'partDescription' => 'Duplicate', 'partStock' => 2], ['partId' => 2, 'partNumber' => 'INVALID', 'partDescription' => 'Invalid', 'partStock' => 'not-a-number']] as $part) {
            $this->post(route('admin.dealer-imports.store'), ['dealer_id' => $dealer->id, 'package' => $this->package(['parts' => [$part]])])->assertSessionHasErrors('package');
        }
        $this->assertSame(0, DealerImport::count());
        $this->assertSame(1, Part::count());
    }

    public function test_imported_logo_paths_cannot_replace_managed_dealer_assets(): void
    {
        $dealer = Dealer::factory()->create(['invoice' => ['logo' => 'existing-logo.png', 'Footer Text' => 'Existing footer']]);
        $this->actingAs($this->admin(), 'admin')->post(route('admin.dealer-imports.store'), ['dealer_id' => $dealer->id, 'package' => $this->package([
            'dealer' => ['userId' => 22, 'userName' => 'Imported dealer', 'userEmail' => 'imported@example.ie', 'userDetails' => ['invoice' => ['image' => 'dealers/11/dealer-info/../../12/dealer-info/logo/foreign.png', 'footer' => 'Imported footer']]],
        ])])->assertSessionHasNoErrors();
        $import = DealerImport::firstOrFail();
        $this->post(route('admin.dealer-imports.execute', $import), ['confirmed' => true])->assertSessionHasNoErrors();
        $this->assertSame('completed', $import->fresh()->status);
        $this->assertSame('existing-logo.png', $dealer->fresh()->invoice['logo']);
        $this->assertSame('Imported footer', $dealer->fresh()->invoice['Footer Text']);
        $this->assertSame('archived', User::where('email', 'imported@example.ie')->firstOrFail()->status);
    }

    public function test_dealer_assets_reject_traversal_backslash_controls_and_foreign_paths(): void
    {
        Storage::fake('legacy_uploads');
        $dealer = Dealer::factory()->create();
        $other = Dealer::factory()->create();
        $foreign = "dealers/{$other->id}/dealer-info/logo/foreign.png";
        Storage::disk('local')->put($foreign, 'foreign');
        $storage = app(DealerAssetStorage::class);
        foreach (["dealers/{$dealer->id}/dealer-info/../../{$other->id}/dealer-info/logo/foreign.png", str_replace('/', '\\', $foreign), "logo\0.png", $foreign, '../logo.png'] as $path) {
            $dealer->invoice = ['logo' => $path];
            $this->assertNull($storage->logo($dealer));
            $storage->deleteManaged($dealer, $path);
            Storage::disk('local')->assertExists($foreign);
        }
    }

    public function test_package_rejects_traversal_missing_references_and_malformed_json_before_staging(): void
    {
        $dealer = Dealer::factory()->create();
        $this->actingAs($this->admin(), 'admin');
        foreach ([['../contacts.json' => '[]'], ['contacts.json' => '{invalid'], ['stock.json' => json_encode([['carId' => 1, 'carRegistration' => '161D1', 'carMake' => 'VW', 'carModel' => 'Golf', 'carSupplier' => 999]])]] as $files) {
            $this->post(route('admin.dealer-imports.store'), ['dealer_id' => $dealer->id, 'package' => $this->zip($files)])->assertSessionHasErrors('package');
        }
        $this->assertSame(0, DealerImport::count());
    }

    public function test_failed_execution_rolls_back_all_records_and_can_be_cancelled(): void
    {
        $dealer = Dealer::factory()->create();
        $this->actingAs($this->admin(), 'admin');
        $this->post(route('admin.dealer-imports.store'), ['dealer_id' => $dealer->id, 'package' => $this->package(['contacts' => [['custId' => 1, 'custFirstName' => 'Rollback']], 'parts' => [['partId' => 2, 'partNumber' => 'TEST', 'partDescription' => 'Test', 'partStock' => 2]]])])->assertSessionHasNoErrors();
        $import = DealerImport::firstOrFail();
        Part::creating(fn () => throw new \DomainException('Simulated database failure after contacts were created.'));
        $this->post(route('admin.dealer-imports.execute', $import), ['confirmed' => true])->assertSessionHasNoErrors();
        $this->assertSame('failed', $import->fresh()->status);
        $this->assertSame(0, Contact::count());
        $this->assertSame(0, Part::count());
        $this->delete(route('admin.dealer-imports.cancel', $import))->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $import->fresh()->status);
        Storage::disk('local')->assertMissing($import->package_path);
    }

    public function test_full_stock_and_workshop_package_preserves_historical_totals_and_opening_stock(): void
    {
        $dealer = Dealer::factory()->create();
        $this->actingAs($this->admin(), 'admin');
        $this->post(route('admin.dealer-imports.store'), ['dealer_id' => $dealer->id, 'package' => $this->package([
            'contacts' => [['custId' => 1, 'custFirstName' => 'Ada', 'custLastName' => 'Lovelace']],
            'vat' => [['vatId' => 2, 'vatTitle' => 'Qualifying', 'vatRate' => 23, 'vatType' => 'purchases']],
            'keyboards' => [['boardId' => 3, 'boardTitle' => 'Keys', 'boardNumbers' => [0, 10]]],
            'parts' => [['partId' => 4, 'partNumber' => 'FILTER', 'partDescription' => 'Filter', 'partStock' => 2]],
            'stock' => [['carId' => 5, 'carRegistration' => '161D1', 'carMake' => 'VW', 'carModel' => 'Golf', 'carStatus' => 'sold', 'carVatType' => 2, 'carKeyBoard' => 3, 'carDateBought' => '2025-01-01', 'carPurchasePrice' => 1000, 'carVAT' => 230, 'carStickerPrice' => 1230, 'sale' => [['saleId' => 6, 'saleCustomer' => 1, 'saleDate' => '2025-02-01', 'saleInvoice' => 1230, 'saleVAT' => 230, 'saleNetInvoice' => 1000, 'saleVatId' => 2, 'saleVatType' => 'qualifying', 'saleCosts' => [['Historic preparation', 50, 11.50]], 'saleNet' => -50]]]],
            'jobcards' => [['jobId' => 7, 'jobNumber' => 88, 'jobStatus' => 'closed', 'jobDate' => '2025-01-15', 'jobDropOff' => '09:00', 'jobCollection' => '17:00', 'jobReg' => '161D1', 'jobStoredDetails' => ['customer' => ['id' => 1, 'name' => 'Ada Lovelace']], 'lines' => [['lineType' => 'parts', 'lineTypeId' => 4, 'lineDescription' => 'Oil filter', 'lineQuantity' => 1, 'lineCost' => 20, 'lineVAT' => 4.6]]]],
        ])])->assertSessionHasNoErrors();
        $import = DealerImport::firstOrFail();
        $this->post(route('admin.dealer-imports.execute', $import), ['confirmed' => true])->assertSessionHasNoErrors();
        $this->assertSame('completed', $import->fresh()->status, $import->fresh()->error ?? '');
        $this->assertSame(1, Vehicle::count());
        $this->assertSame(1, Sale::count());
        $this->assertSame(1, JobCard::count());
        $this->assertSame('2.000', Part::firstOrFail()->stock);
        $this->assertDatabaseCount('part_inventory_movements', 1);
        $this->assertSame(2, FinancialDocument::count());
        $this->assertSame('1230.00', FinancialDocument::where('source_type', 'vehicle_sale')->firstOrFail()->gross_total);
        $this->assertSame('24.60', FinancialDocument::where('source_type', 'job_card')->firstOrFail()->gross_total);
        $this->assertSame(Vehicle::firstOrFail()->id, JobCard::firstOrFail()->vehicle_id);
        $this->assertSame(Contact::firstOrFail()->id, Sale::firstOrFail()->customer_id);
        $financial = SaleFinancial::firstOrFail();
        $this->assertSame('1050.00', $financial->total_cost_net);
        $this->assertSame('241.50', $financial->total_cost_vat);
        $this->assertSame('1291.50', $financial->total_cost_gross);
        $this->assertSame('50.00', $financial->other_cost_net);
        $this->assertSame('-50.00', $financial->actual_net_profit);
    }

    private function admin(array $permissions = ['*']): User
    {
        return User::factory()->create(['can_access_admin' => true, 'admin_status' => 'active', 'admin_permissions' => $permissions]);
    }

    private function aprData(): array
    {
        return ['name' => '6.9%', 'status' => 'active', 'periods' => ['3 years' => '29.98', '4 years' => '23.25', '5 years' => '19.10']];
    }

    private function package(array $modules): UploadedFile
    {
        return $this->zip(collect($modules)->mapWithKeys(fn ($rows, $kind) => [$kind.'.json' => json_encode($rows)])->all());
    }

    private function zip(array $files): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'h2ov3');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        return new UploadedFile($path, 'dealer.zip', 'application/zip', null, true);
    }
}
