<?php

namespace Tests\Feature;

use App\Models\Apr;
use App\Models\Contact;
use App\Models\CustomField;
use App\Models\Dealer;
use App\Models\JobCard;
use App\Models\Part;
use App\Models\PartExtra;
use App\Models\PartSale;
use App\Models\Report;
use App\Models\Sale;
use App\Models\SavedView;
use App\Models\User;
use App\Models\UserViewPreference;
use App\Models\Vehicle;
use App\Models\VehicleExtra;
use App\Reports\Vrt17Data;
use App\Vehicles\VehiclePhotos;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

final class LegacyDocumentExportsTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
        $this->createJobCardListingTestSchema();
    }

    private function actor(Dealer $dealer): User
    {
        return User::factory()->forDealer($dealer)->create(['type' => 'administrator', 'permissions' => 'administrator']);
    }

    private function workbook(string $url): Spreadsheet
    {
        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $file = tempnam(sys_get_temp_dir(), 'xlsx');
        try {
            file_put_contents($file, $response->streamedContent());

            return IOFactory::load($file);
        } finally {
            unlink($file);
        }
    }

    public function test_contact_excel_uses_the_saved_view_custom_columns_filters_order_and_all_pages(): void
    {
        $dealer = Dealer::factory()->create();
        $actor = $this->actor($dealer);
        $field = CustomField::query()->create(['dealer_id' => $dealer->id, 'name' => 'Customer label', 'section' => 'contacts', 'category' => 'Export', 'type' => 'text', 'status' => 'active']);
        foreach (range(1, 28) as $i) {
            Contact::factory()->forDealer($dealer)->create(['name' => sprintf('Customer %02d', $i), 'type' => 'customer', 'mobile' => '0012345', 'custom' => ['Customer label' => '=1+1']]);
        }
        Contact::factory()->forDealer($dealer)->create(['name' => 'Excluded supplier', 'type' => 'supplier']);
        Contact::factory()->forDealer(Dealer::factory()->create())->create(['name' => 'Foreign customer']);
        $view = SavedView::query()->create(['dealer_id' => $dealer->id, 'owner_id' => $actor->id, 'title' => 'Excel View', 'listing_key' => 'contacts',
            'columns' => ['phone', 'contact', 'custom_field_'.$field->id], 'visibility' => 'private', 'status' => 'active']);
        UserViewPreference::query()->create(['user_id' => $actor->id, 'listing_key' => 'contacts', 'view_id' => $view->id]);
        $this->actingAs($actor);
        $book = $this->workbook(route('app.contacts.excel', ['type' => 'customer', 'sort' => 'contact:desc', 'per_page' => 25, 'page' => 2]));
        $sheet = $book->getActiveSheet();
        $this->assertSame(['Phone number', 'Contact', 'Customer label'], $sheet->rangeToArray('A1:C1')[0]);
        $this->assertSame(29, $sheet->getHighestRow());
        $this->assertSame('Customer 28', $sheet->getCell('B2')->getValue());
        $this->assertSame('Customer 01', $sheet->getCell('B29')->getValue());
        $this->assertSame('0012345', $sheet->getCell('A2')->getValue());
        $this->assertSame('=1+1', $sheet->getCell('C2')->getValue());
        $this->assertSame('s', $sheet->getCell('C2')->getDataType());
        $book->disconnectWorksheets();
        $this->get(route('app.contacts.excel', ['sort' => 'invalid:desc']))->assertSessionHasErrors('sort');
    }

    public function test_stock_sold_stock_parts_and_job_card_excel_preserve_visible_values_and_dealer_scope(): void
    {
        $dealer = Dealer::factory()->create();
        $this->actingAs($this->actor($dealer));
        $vehicle = Vehicle::query()->create(['dealer_id' => $dealer->id, 'registration' => 'TEST-01', 'make_name' => 'Toyota', 'model_name' => 'Corolla', 'stock_number' => 1, 'status' => 'stock', 'date_bought' => '2026-07-01', 'sticker_price' => 15000]);
        VehicleExtra::query()->create(['id' => $vehicle->id, 'odometer' => 12345, 'odometer_type' => 'km']);
        Vehicle::query()->create(['dealer_id' => Dealer::factory()->create()->id, 'registration' => 'FOREIGN', 'make_name' => 'Ford', 'model_name' => 'Focus', 'status' => 'stock']);
        $stock = $this->workbook(route('app.vehicles.excel', ['search' => 'TEST-01']));
        $this->assertSame(2, $stock->getActiveSheet()->getHighestRow());
        $this->assertContains('Toyota Corolla', $stock->getActiveSheet()->rangeToArray('A2:Z2')[0]);
        $stock->disconnectWorksheets();
        $sale = Sale::query()->create(['dealer_id' => $dealer->id, 'vehicle_id' => $vehicle->id, 'status' => 'sold', 'date' => '2026-07-02', 'customer_name' => 'Buyer', 'retail_price' => 15000]);
        $sold = $this->workbook(route('app.sold-stock.excel', ['date_from' => '2026-07-01', 'date_to' => '2026-07-31']));
        $this->assertSame(2, $sold->getActiveSheet()->getHighestRow());
        $this->assertContains('Buyer', $sold->getActiveSheet()->rangeToArray('A2:Z2')[0]);
        $sold->disconnectWorksheets();
        $part = Part::query()->create(['dealer_id' => $dealer->id, 'code' => '00123', 'name' => 'Filter', 'stock' => 3, 'status' => 'active']);
        PartExtra::query()->create(['id' => $part->id, 'cost_price' => 10, 'price' => 25]);
        $parts = $this->workbook(route('app.parts.excel', ['stock' => 'in_stock']));
        $this->assertSame('00123', $parts->getActiveSheet()->getCell('B2')->getValue());
        $this->assertSame('n', $parts->getActiveSheet()->getCell('D2')->getDataType());
        $parts->disconnectWorksheets();
        JobCard::query()->create(['dealer_id' => $dealer->id, 'status' => 'active', 'archived' => false, 'number' => 123, 'registration' => 'TEST-01', 'date' => '2026-07-03', 'contact_name' => 'Customer']);
        JobCard::query()->create(['dealer_id' => $dealer->id, 'status' => 'closed', 'archived' => false, 'number' => 456, 'date' => '2026-07-03']);
        $jobs = $this->workbook(route('app.job-cards.excel', ['job_status' => 'active', 'search' => 'TEST-01']));
        $this->assertSame(2, $jobs->getActiveSheet()->getHighestRow());
        $this->assertContains('Customer', $jobs->getActiveSheet()->rangeToArray('A2:Z2')[0]);
        $jobs->disconnectWorksheets();
    }

    public function test_stock_excel_purchase_values_require_accounting_permission_even_in_a_saved_view(): void
    {
        $dealer = Dealer::factory()->create();
        Vehicle::query()->create([
            'dealer_id' => $dealer->id, 'registration' => 'TEST-01', 'status' => 'stock',
            'make_name' => 'Toyota', 'model_name' => 'Corolla',
            'purchase_price' => 10000, 'vat' => 2300, 'total_cost' => 12500, 'supplier_name' => 'Supplier',
        ]);
        foreach (['sales executive', 'sales manager'] as $role) {
            $user = User::factory()->forDealer($dealer)->create(['type' => $role, 'permissions' => $role]);
            $view = SavedView::query()->create([
                'dealer_id' => $dealer->id, 'owner_id' => $user->id, 'listing_key' => 'vehicles',
                'title' => 'Purchase values', 'visibility' => 'private', 'status' => 'active',
                'columns' => ['registration', 'purchase_price', 'vat', 'total_cost', 'supplier'],
            ]);
            UserViewPreference::query()->create(['user_id' => $user->id, 'listing_key' => 'vehicles', 'view_id' => $view->id]);
            $this->actingAs($user);
            $book = $this->workbook(route('app.vehicles.excel'));
            $expected = $role === 'sales manager' ? ['10000', '2300', '12500', 'Supplier'] : [null, null, null, null];
            $this->assertSame(['TEST-01', ...$expected], $book->getActiveSheet()->rangeToArray('A2:E2')[0]);
            $book->disconnectWorksheets();
        }
    }

    public function test_invoice_excel_supports_every_source_and_signed_parts_credit_notes(): void
    {
        $dealer = Dealer::factory()->create();
        $this->actingAs($this->actor($dealer));
        foreach (['documents', 'vehicles', 'services', 'part_purchases', 'lead_quotes'] as $category) {
            $book = $this->workbook(route('app.financial-documents.excel', ['category' => $category]));
            $this->assertSame(1, $book->getActiveSheet()->getHighestRow());
            $book->disconnectWorksheets();
        }
        PartSale::query()->create(['dealer_id' => $dealer->id, 'document_type' => 'credit_note', 'added_by' => 'Accounts', 'number' => 7, 'status' => 'posted', 'customer_name_snapshot' => 'Credit buyer', 'document_date' => '2026-07-02', 'gross_total' => 123]);
        PartSale::query()->create(['dealer_id' => $dealer->id, 'document_type' => 'invoice', 'added_by' => 'Accounts', 'status' => 'posted', 'customer_name_snapshot' => 'Other period', 'document_date' => '2026-08-02', 'gross_total' => 999]);
        $book = $this->workbook(route('app.financial-documents.excel', ['category' => 'part_sales', 'date_from' => '2026-07-01', 'date_to' => '2026-07-31', 'sort' => 'amount:desc']));
        $this->assertSame(2, $book->getActiveSheet()->getHighestRow());
        $this->assertSame(-123.0, (float) $book->getActiveSheet()->getCell('I2')->getValue());
        $this->assertSame('n', $book->getActiveSheet()->getCell('I2')->getDataType());
        $book->disconnectWorksheets();
    }

    public function test_vrt17_counts_annexes_excel_and_pdf_use_stock_history_with_saved_filters(): void
    {
        $dealer = Dealer::factory()->create(['tan' => '1234567']);
        $this->actingAs($this->actor($dealer));
        foreach ([['Opening', '2026-06-01', null], ['Opening sold', '2026-06-01', '2026-07-10'], ['Received', '2026-07-01', null], ['Received sold', '2026-07-01', '2026-07-10'], ['Previously sold', '2026-06-01', '2026-06-10'], ['Future', '2026-08-01', null]] as [$registration, $bought, $sold]) {
            $vehicle = Vehicle::query()->create(['dealer_id' => $dealer->id, 'registration' => $registration, 'stock_number' => 100, 'chassis' => 'VIN123', 'make_name' => 'Toyota', 'model_name' => 'Corolla', 'supplier_name' => 'Supplier', 'status' => $sold ? 'sold' : 'stock', 'date_bought' => $bought]);
            VehicleExtra::query()->create(['id' => $vehicle->id, 'import_data' => ['original registration' => 'ORIGINAL']]);
            if ($sold) {
                DB::table('sales')->insert(['dealer_id' => $dealer->id, 'vehicle_id' => $vehicle->id, 'date' => $sold, 'status' => 'sold']);
            }
        }
        Vehicle::query()->create(['dealer_id' => Dealer::factory()->create()->id, 'registration' => 'Foreign', 'make_name' => 'Ford', 'model_name' => 'Focus', 'status' => 'stock', 'date_bought' => '2026-07-01']);
        $report = Report::query()->create(['dealer_id' => $dealer->id, 'title' => 'VRT source', 'created_by' => 'Accounts', 'created_date' => now(), 'section' => 'stock number', 'status' => 'active', 'fields' => ['registration'], 'rules' => [], 'share' => []]);
        $args = ['report' => $report->id, 'from' => '2026-07-01', 'to' => '2026-07-31'];
        $data = app(Vrt17Data::class)->forReport($report, $args['from'], $args['to']);
        $this->assertSame(['Opening Stock' => 2, 'Received Stock' => 2, 'Delivered Stock' => 2, 'Closing Stock' => 2], $data['counts']);
        $this->assertArrayNotHasKey('_finance_details', $data['groups']['Opening Stock'][0]);
        $this->get(route('app.reports.vrt17', $args))->assertOk()->assertInertia(fn (Assert $page) => $page->where('data.counts.Opening Stock', 2)->where('tan', '1234567'));
        $book = $this->workbook(route('app.reports.vrt17', [...$args, 'format' => 'xlsx']));
        $this->assertSame(['Summary', 'Opening Stock', 'Received Stock', 'Delivered Stock', 'Closing Stock'], $book->getSheetNames());
        foreach (array_slice($book->getAllSheets(), 1) as $sheet) {
            $this->assertSame(3, $sheet->getHighestRow());
        }
        $book->disconnectWorksheets();
        $pdf = $this->get(route('app.reports.vrt17', [...$args, 'format' => 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertSame(5, preg_match_all('~/Type /Page\b~', $pdf));
        if (getenv('EXPORT_SAMPLE_PDFS')) {
            file_put_contents(storage_path('app/vrt17-sample.pdf'), $pdf);
        }
        $dealer->update(['tan' => null]);
        $this->get(route('app.reports.vrt17', [...$args, 'format' => 'pdf', 'tan' => ' ']))->assertSessionHasErrors('tan');
        $report->update(['rules' => [['field' => 'registration', 'operator' => 'contains', 'value' => 'Opening', 'boolean' => 'and']]]);
        $filtered = app(Vrt17Data::class)->forReport($report->refresh(), $args['from'], $args['to']);
        $this->assertSame(['Opening Stock' => 2, 'Received Stock' => 0, 'Delivered Stock' => 1, 'Closing Stock' => 1], $filtered['counts']);
        // A foreign dealer can never use the source report or its annexes.
        $this->actingAs($this->actor(Dealer::factory()->create()))->get(route('app.reports.vrt17', $args))->assertNotFound();
    }

    public function test_portrait_windscreen_contains_a_managed_photo_and_finance_and_stays_one_page(): void
    {
        $dealer = Dealer::factory()->create();
        $this->actingAs($this->actor($dealer));
        $apr = Apr::query()->create(['name' => 'Example APR', 'periods' => ['3 years' => 30, '4 years' => 24, '5 years' => 20]]);
        $vehicle = Vehicle::query()->create(['dealer_id' => $dealer->id, 'registration' => 'TEST-01', 'stock_number' => 1, 'status' => 'stock', 'sticker_price' => 26000, 'make_name' => 'Toyota', 'model_name' => 'Corolla']);
        $name = 'uploader-12345678-1234-1234-1234-123456789abc.png';
        VehicleExtra::query()->create(['id' => $vehicle->id, 'image' => $name, 'finance_option_api' => ['vehicle apr' => $apr->id, 'finance deposit' => 6000], 'features' => ['specs_1', 'specs_59'], 'odometer' => 12345]);
        Storage::fake('local');
        Storage::disk('local')->put(VehiclePhotos::path($vehicle, $name), UploadedFile::fake()->image('vehicle.png', 900, 500)->getContent());
        foreach (['portrait', 'landscape'] as $orientation) {
            $pdf = $this->get(route('app.vehicles.windscreen', ['vehicle' => $vehicle->id, 'orientation' => $orientation]))->assertOk()->getContent();
            $this->assertStringStartsWith('%PDF-', $pdf);
            $this->assertSame(1, preg_match_all('~/Type /Page\b~', $pdf));
            if ($orientation === 'portrait') {
                $this->assertStringContainsString('/Subtype /Image', $pdf);
            }
            if (getenv('EXPORT_SAMPLE_PDFS')) {
                file_put_contents(storage_path('app/windscreen-'.$orientation.'-sample.pdf'), $pdf);
            }
        }
    }

    public function test_export_routes_deny_technicians(): void
    {
        $dealer = Dealer::factory()->create();
        $user = User::factory()->forDealer($dealer)->create(['type' => 'technician', 'permissions' => 'technician']);
        $this->actingAs($user);
        foreach (['contacts', 'vehicles', 'sold-stock', 'parts', 'financial-documents', 'job-cards'] as $listing) {
            $this->get(route('app.'.$listing.'.excel'))->assertForbidden();
        }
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
}
