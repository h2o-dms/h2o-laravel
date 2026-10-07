<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Dealer;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class StockCheckTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
    }

    public function test_reconciliation_classifies_stock_and_lender_rows_with_aliases_and_normalized_chassis(): void
    {
        [$dealer, $user] = $this->context();
        $this->vehicle($dealer, ' abc-123 ', 'Peugeot');
        $this->vehicle($dealer, 'WRONG', 'Other lender');
        $this->vehicle($dealer, 'ABSENT', 'Peugeot');
        $this->vehicle($dealer, 'UNFUNDED', 'None');
        $this->vehicle($dealer, 'SOLD', 'Peugeot', 'sold');
        $this->vehicle(Dealer::factory()->create(), 'FOREIGN', 'Peugeot');
        $result = $this->actingAs($user)->preview("Chassis,Description,Utilised\nABC123,Car,100\nWRONG,Car,200\nMISSING,Not in stock,300\nSOLD,Sold car,400\nFOREIGN,Other dealer,500\n", 'AIB', 'Peugeot')->assertOk();
        $result->assertJsonPath('summary.matched', 1)->assertJsonPath('summary.wrong_lender', 2)
            ->assertJsonPath('summary.no_lender', 1)->assertJsonPath('summary.missing_stock', 3)->assertJsonPath('rows.0.flag', 'missing_stock');
        self::assertSame('100.00', collect($result->json('rows'))->firstWhere('chassis', 'ABC123')['balance']);
        $this->assertDatabaseCount('vehicle_extras', 6);
    }

    public function test_selected_balances_are_applied_with_zero_supported_and_other_fields_preserved(): void
    {
        [$dealer, $user] = $this->context();
        $vehicle = $this->vehicle($dealer, 'ABC', 'AIB');
        $other = $this->vehicle($dealer, 'DEF', 'AIB');
        $token = $this->actingAs($user)->preview("VIN;Stock balance\nABC;0\nDEF;123.45\n")->assertOk()->json('token');
        $this->postJson(route('app.stock-check.apply'), ['token' => $token, 'vehicle_ids' => [$vehicle->id]])->assertOk()->assertJsonPath('updated', 1);
        self::assertSame('0.00', $vehicle->extra->refresh()->stocking_balance);
        self::assertSame('Blue', $vehicle->extra->colour);
        self::assertSame('50.00', $other->extra->refresh()->stocking_balance);
        $this->postJson(route('app.stock-check.apply'), ['token' => $token, 'vehicle_ids' => [$vehicle->id]])->assertUnprocessable();
    }

    public function test_changed_stock_rejects_the_whole_update_without_partial_writes(): void
    {
        [$dealer, $user] = $this->context();
        $first = $this->vehicle($dealer, 'ABC', 'AIB');
        $second = $this->vehicle($dealer, 'DEF', 'AIB');
        $token = $this->actingAs($user)->preview("VIN,Balance\nABC,100\nDEF,200\n")->assertOk()->json('token');
        $second->update(['status' => 'sold']);
        $this->postJson(route('app.stock-check.apply'), ['token' => $token, 'vehicle_ids' => [$first->id, $second->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('token');
        self::assertSame('50.00', $first->extra->refresh()->stocking_balance);
    }

    public function test_duplicate_stock_chassis_and_conflicting_files_are_ambiguous_and_not_applicable(): void
    {
        [$dealer, $user] = $this->context();
        $vehicle = $this->vehicle($dealer, 'ABC', 'AIB');
        $this->vehicle($dealer, 'abc', 'AIB');
        $result = $this->actingAs($user)->preview("VIN,Balance\nABC,100\n")->assertOk()->assertJsonPath('summary.ambiguous', 2);
        $this->postJson(route('app.stock-check.apply'), ['token' => $result->json('token'), 'vehicle_ids' => [$vehicle->id]])->assertUnprocessable();
        $this->postJson(route('app.stock-check.reconcile'), ['files' => [$this->upload("VIN,Balance\nABC,100\n"), $this->upload("VIN,Balance\nABC,200\n")]])
            ->assertOk()->assertJsonPath('rows.0.can_apply', false);
    }

    public function test_preview_is_private_to_the_actor_and_rejects_foreign_vehicle_ids(): void
    {
        [$dealer, $user] = $this->context();
        $vehicle = $this->vehicle($dealer, 'ABC', 'AIB');
        $foreign = $this->vehicle(Dealer::factory()->create(), 'ABC', 'AIB');
        $token = $this->actingAs($user)->preview("VIN,Balance\nABC,100\n")->assertOk()->json('token');
        $this->postJson(route('app.stock-check.apply'), ['token' => $token, 'vehicle_ids' => [$foreign->id]])->assertUnprocessable()->assertJsonValidationErrors('vehicle_ids');
        $second = User::factory()->forDealer($dealer)->create(['type' => 'administrator', 'permissions' => 'administrator']);
        $this->actingAs($second)->postJson(route('app.stock-check.apply'), ['token' => $token, 'vehicle_ids' => [$vehicle->id]])->assertUnprocessable()->assertJsonValidationErrors('token');
    }

    public function test_invalid_csvs_are_rejected_and_preview_without_a_balance_is_read_only(): void
    {
        [$dealer, $user] = $this->context();
        $this->vehicle($dealer, 'ABC', 'AIB');
        foreach (["Name,Balance\nABC,100", "VIN,Balance\nABC,-5", "VIN,Balance\nABC,1.001", "VIN,Balance\nABC,100\nABC,200", "VIN,Balance\n,100"] as $csv) {
            $this->actingAs($user)->preview($csv)->assertUnprocessable()->assertJsonValidationErrors('files');
        }
        $this->preview("VIN,Description\nABC,Car\n")->assertOk()->assertJsonPath('rows.0.can_apply', false);
        $this->preview("VIN,Balance\nABC,\"1,234.50\"\n")->assertOk()->assertJsonPath('rows.0.balance', '1234.50');
    }

    public function test_non_administrators_cannot_open_reconcile_or_apply_stock_check(): void
    {
        [$dealer] = $this->context();
        $user = User::factory()->forDealer($dealer)->create(['type' => 'accounts', 'permissions' => 'accounts']);
        $this->actingAs($user)->get(route('app.stock-check.index'))->assertForbidden();
        $this->preview("VIN,Balance\nABC,100")->assertForbidden();
        $this->postJson(route('app.stock-check.apply'), [])->assertForbidden();
        $this->getJson(route('app.stock-check.export'))->assertForbidden();
    }

    public function test_legacy_inventory_notes_order_description_and_acceptance_fallback(): void
    {
        [$dealer, $user] = $this->context();
        $matched = $this->vehicle($dealer, 'ABC', 'Peugeot');
        $matched->update(['date_bought' => now()->subDays(7)->startOfDay(), 'registration' => '']);
        $wrong = $this->vehicle($dealer, 'WRONG', 'Other');
        $absent = $this->vehicle($dealer, 'ABSENT', 'Peugeot', 'awaiting approval');
        $blank = $this->vehicle($dealer, '', 'Peugeot', 'booked');
        $this->vehicle($dealer, 'SOLD', 'Peugeot', 'sold');
        $this->vehicle(Dealer::factory()->create(), 'FOREIGN', 'Peugeot');
        $this->actingAs($user)->get(route('app.stock-check.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('App/StockChecks/Index')->where('inventory.count', 4)->where('inventory.stock_lists.0.name', 'Peugeot')->where('inventory.stock_lists.0.count', 3));
        $result = $this->preview("Chassis,Acceptance,Invoice,Description,Utilised,Balance\nABC,ACC,INV,Lender description,100,999\nWRONG,ACC2,,Wrong car,200,999\nMISSING,ACC3,,Missing car,300,999\n,IGNORE,,Skip row,400,999\n", 'AIB', 'peugeot')->assertOk();
        $rows = $result->json('rows');
        self::assertSame(['missing_stock', 'wrong_lender', 'wrong_lender', 'matched', 'no_lender'], array_column($rows, 'flag'));
        self::assertSame('ACC3', $rows[0]['registration']);
        self::assertSame($absent->id, $rows[1]['vehicle_id']);
        self::assertSame('Tagged "Peugeot" but not found on AIB CSV', $rows[1]['note']);
        self::assertSame($wrong->id, $rows[2]['vehicle_id']);
        self::assertSame('On AIB upload but tagged "Other"', $rows[2]['note']);
        self::assertSame($matched->id, $rows[3]['vehicle_id']);
        self::assertSame('Lender description', $rows[3]['description']);
        self::assertSame('INV', $rows[3]['registration']);
        self::assertSame('Reconciled with AIB CSV', $rows[3]['note']);
        self::assertSame(7, $rows[3]['days_in_stock']);
        self::assertSame('100.00', $rows[3]['balance']);
        self::assertSame($blank->id, $rows[4]['vehicle_id']);
        self::assertSame('No lender found (tagged "Peugeot")', $rows[4]['note']);
    }

    public function test_excel_files_use_the_first_sheet_and_its_saved_formatted_values(): void
    {
        [$dealer, $user] = $this->context();
        $vin = 'VF32AHFXF44668815';
        $vehicle = $this->vehicle($dealer, $vin, 'AIB');
        foreach (['xls', 'xlsx'] as $format) {
            $book = new Spreadsheet;
            $sheet = $book->getActiveSheet();
            $sheet->fromArray([['Vehicle Identification Number', 'Utilised', 'Description'], ['VIN: '.$vin.' / approved', 1234.5, 'Excel vehicle']]);
            $sheet->getStyle('B2')->getNumberFormat()->setFormatCode('#,##0.00');
            $book->createSheet()->fromArray([['VIN', 'Utilised'], ['IGNORED', 99]]);
            $file = $this->workbook($book, $format);
            $result = $this->actingAs($user)->postJson(route('app.stock-check.reconcile'), ['files' => [['file' => $file, 'lender' => 'AIB']]])->assertOk();
            $result->assertJsonPath('rows.0.vehicle_id', $vehicle->id)->assertJsonPath('rows.0.balance', '1234.50')
                ->assertJsonPath('rows.0.description', 'Excel vehicle')->assertJsonPath('uploads.0.count', 1);
            $book->disconnectWorksheets();
        }
    }

    public function test_matching_owner_takes_precedence_over_other_lenders_and_equal_duplicate_files(): void
    {
        [$dealer, $user] = $this->context();
        $vehicle = $this->vehicle($dealer, 'ABC', 'AIB');
        $result = $this->actingAs($user)->postJson(route('app.stock-check.reconcile'), ['files' => [
            $this->upload("VIN,Utilised\nABC,999\n", 'Other'), $this->upload("VIN,Utilised\nABC,100\n"), $this->upload("VIN,Utilised\nABC,100\n"),
        ]])->assertOk()->assertJsonPath('rows.0.flag', 'matched')->assertJsonPath('rows.0.balance', '100.00')->assertJsonPath('rows.0.can_apply', true);
        $this->postJson(route('app.stock-check.apply'), ['token' => $result->json('token'), 'vehicle_ids' => [$vehicle->id]])->assertOk()->assertJsonPath('updated', 1);
    }

    public function test_excel_formulas_use_cached_values_without_recalculation(): void
    {
        [$dealer, $user] = $this->context();
        $this->vehicle($dealer, 'ABC', 'AIB');
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->fromArray([['VIN', 'Utilised'], ['ABC', '=1+1']]);
        $sheet->getCell('B2')->setCalculatedValue(1234.5);
        $sheet->getStyle('B2')->getNumberFormat()->setFormatCode('#,##0.00');
        $file = $this->workbook($book, 'xlsx');
        // The writer omits caches when calculation is disabled; supply the saved Excel result explicitly.
        $zip = new \ZipArchive;
        $zip->open($file->getRealPath());
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $xml = preg_replace('/(<c\b[^>]*r="B2"[^>]*>).*?(<\/c>)/s', '$1<f>1+1</f><v>1234.5</v>$2', $xml);
        $zip->addFromString('xl/worksheets/sheet1.xml', $xml);
        $zip->close();
        $this->actingAs($user)->postJson(route('app.stock-check.reconcile'), ['files' => [['file' => $file, 'lender' => 'AIB']]])
            ->assertOk()->assertJsonPath('rows.0.balance', '1234.50');
        $book->disconnectWorksheets();
    }

    public function test_update_all_includes_wrong_lender_and_counts_only_changed_balances(): void
    {
        [$dealer, $user] = $this->context();
        $matched = $this->vehicle($dealer, 'ABC', 'AIB');
        $wrong = $this->vehicle($dealer, 'WRONG', 'Other');
        $token = $this->actingAs($user)->preview("VIN,Utilised\nABC,50\nWRONG,200\nMISSING,300\n")->assertOk()->json('token');
        $this->postJson(route('app.stock-check.apply'), ['token' => $token, 'vehicle_ids' => [$matched->id, $wrong->id]])->assertOk()->assertJsonPath('updated', 1);
        self::assertSame('200.00', $wrong->extra->refresh()->stocking_balance);
        $token = $this->preview("VIN,Utilised\nABC,50\nWRONG,200\n")->json('token');
        $this->postJson(route('app.stock-check.apply'), ['token' => $token, 'vehicle_ids' => [$matched->id, $wrong->id]])->assertOk()->assertJsonPath('updated', 0);
    }

    public function test_excel_and_pdf_exports_use_filtered_preview_and_keep_formula_text_inert(): void
    {
        [$dealer, $user] = $this->context();
        $vehicle = $this->vehicle($dealer, 'ABC', 'AIB');
        $vehicle->update(['registration' => '001234']);
        $token = $this->actingAs($user)->preview("VIN,Utilised,Description\nABC,100,=HYPERLINK(\"\"bad\"\")\nMISSING,200,Missing car\n")->assertOk()->json('token');
        $this->postJson(route('app.stock-check.apply'), ['token' => $token, 'vehicle_ids' => [$vehicle->id]])->assertOk();
        $response = $this->get(route('app.stock-check.export', ['token' => $token, 'format' => 'xlsx', 'flags' => ['matched']]))->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'stock-export');
        try {
            file_put_contents($path, $response->streamedContent());
            $book = IOFactory::load($path);
            $sheet = $book->getSheet(0);
            self::assertSame(2, $sheet->getHighestDataRow());
            self::assertSame('Days In Stock', $sheet->getCell('I1')->getValue());
            self::assertSame('GREEN', $sheet->getCell('A2')->getValue());
            self::assertSame('001234', $sheet->getCell('D2')->getValue());
            self::assertSame(DataType::TYPE_STRING, $sheet->getCell('C2')->getDataType());
            self::assertSame('100.00', $sheet->getCell('H2')->getValue());
            $book->disconnectWorksheets();
        } finally {
            unlink($path);
        }
        $pdf = $this->get(route('app.stock-check.export', ['token' => $token, 'format' => 'pdf', 'flags' => ['matched']]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        self::assertStringStartsWith('%PDF-', $pdf->getContent());
        $other = User::factory()->forDealer($dealer)->create(['type' => 'administrator', 'permissions' => 'administrator']);
        $this->actingAs($other)->getJson(route('app.stock-check.export', ['token' => $token, 'format' => 'pdf', 'flags' => ['matched']]))->assertUnprocessable();
        Cache::flush();
        $this->actingAs($user)->getJson(route('app.stock-check.export', ['token' => $token, 'format' => 'pdf', 'flags' => ['matched']]))->assertUnprocessable();
    }

    public function test_invalid_excel_and_excessive_dimensions_are_rejected(): void
    {
        [, $user] = $this->context();
        $this->actingAs($user)->postJson(route('app.stock-check.reconcile'), ['files' => [['file' => UploadedFile::fake()->createWithContent('bad.xlsx', '<html>invalid</html>'), 'lender' => 'AIB']]])->assertUnprocessable();
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray([['VIN', 'Utilised'], ['ABC', 100]]);
        $book->getActiveSheet()->setCellValue('A5002', 'TOO MANY');
        $this->postJson(route('app.stock-check.reconcile'), ['files' => [['file' => $this->workbook($book, 'xlsx'), 'lender' => 'AIB']]])->assertUnprocessable()->assertJsonValidationErrors('files');
        $book->disconnectWorksheets();
    }

    private function workbook(Spreadsheet $book, string $format): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'stock-input');
        try {
            $writer = $format === 'xls' ? new Xls($book) : new Xlsx($book);
            $writer->setPreCalculateFormulas(false);
            $writer->save($path);

            return UploadedFile::fake()->createWithContent('AIB.'.$format, file_get_contents($path));
        } finally {
            unlink($path);
        }
    }

    private function context(): array
    {
        $dealer = Dealer::factory()->create();

        return [$dealer, User::factory()->forDealer($dealer)->create(['type' => 'administrator', 'permissions' => 'administrator'])];
    }

    private function upload(string $csv, string $lender = 'AIB', string $aliases = ''): array
    {
        return ['file' => UploadedFile::fake()->createWithContent('lender.csv', $csv), 'lender' => $lender, 'aliases' => $aliases];
    }

    private function preview(string $csv, string $lender = 'AIB', string $aliases = '')
    {
        return $this->postJson(route('app.stock-check.reconcile'), ['files' => [$this->upload($csv, $lender, $aliases)]]);
    }

    private function vehicle(Dealer $dealer, string $chassis, string $lender, string $status = 'stock'): Vehicle
    {
        $category = Category::query()->create(['dealer_id' => $dealer->id, 'name' => $lender]);
        $vehicle = Vehicle::query()->create(['dealer_id' => $dealer->id, 'registration' => 'REG', 'chassis' => $chassis,
            'make_name' => 'Toyota', 'model_name' => 'Corolla', 'status' => $status, 'stock_number' => random_int(1, 9999), 'category_id' => $category->id]);
        $vehicle->extra()->create(['stocking_balance' => '50.00', 'colour' => 'Blue']);

        return $vehicle;
    }
}
