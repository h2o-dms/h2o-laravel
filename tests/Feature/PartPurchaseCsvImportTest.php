<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Dealer;
use App\Models\Part;
use App\Models\PartPurchase;
use App\Models\User;
use App\Parts\Purchases\PostPartPurchase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class PartPurchaseCsvImportTest extends TestCase
{
    use CreatesTenantTestSchema;

    private const HEADER = 'Part number,Description,Quantity,Unit price,Extended price';

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
    }

    public function test_preview_handles_bom_quoted_descriptions_and_rounding_without_writing(): void
    {
        [$dealer, $user] = $this->context();
        $part = $this->part($dealer, 'EXISTING');
        $this->actingAs($user)->preview("\xEF\xBB\xBF".self::HEADER."\r\nexisting,\"Filter, large\",2,30,20\r\nNEW,\"First line\nSecond line\",3,15,10\r\n")
            ->assertOk()->assertJsonCount(2, 'lines')->assertJsonCount(0, 'errors')
            ->assertJsonPath('lines.0.part_id', $part->id)->assertJsonPath('lines.0.unit_cost_net', '10.00')
            ->assertJsonPath('lines.0.retail_price', '30.00')->assertJsonPath('lines.0.additional_description', 'Filter, large')
            ->assertJsonPath('lines.1.new_part.code', 'NEW')->assertJsonPath('lines.1.unit_cost_net', '3.33')
            ->assertJsonPath('lines.1.rounding_difference', '-0.01');
        $this->assertDatabaseCount('parts', 1);
        $this->assertDatabaseCount('parts_purchases', 0);
        self::assertSame('20.00', $part->extra->refresh()->price);
        self::assertSame('2.000', $part->refresh()->stock);
    }

    public function test_posting_imported_lines_creates_parts_updates_retail_prices_and_receives_stock_atomically(): void
    {
        [$dealer, $user, $supplier] = $this->context();
        $part = $this->part($dealer, 'EXISTING');
        $foreign = $this->part(Dealer::factory()->create(), 'NEW');
        $lines = $this->actingAs($user)->preview(self::HEADER."\nEXISTING,Filter,2,30,20\nNEW,New filter,2.5,40,25\n")->assertOk()->json('lines');
        $this->post(route('app.part-purchases.store'), $this->document($supplier, $lines))->assertSessionHasNoErrors()->assertRedirect();
        $purchase = PartPurchase::query()->sole();
        self::assertSame('45.00', $purchase->net_total);
        self::assertSame('4.000', $part->refresh()->stock);
        self::assertSame('30.00', $part->extra->refresh()->price);
        self::assertSame('36.90', $part->extra->retail_price);
        $new = Part::query()->forDealer($dealer->id)->where('code', 'NEW')->sole();
        self::assertSame('2.500', $new->stock);
        self::assertSame('10.00', $new->extra->cost_price);
        self::assertSame('40.00', $new->extra->price);
        self::assertSame('23.00', $new->extra->retail_vat);
        self::assertSame('13.50', $new->extra->service_vat);
        self::assertNull($new->extra->xero_p_code);
        self::assertSame('20.00', $foreign->extra->refresh()->price);
        $this->assertDatabaseCount('part_inventory_movements', 2);
        $this->assertDatabaseCount('financial_documents', 1);
        $this->assertDatabaseCount('parts_purchases_lines', 2);
    }

    public function test_a_part_created_after_preview_is_reused_and_repeated_rows_do_not_duplicate_the_catalogue(): void
    {
        [$dealer, $user, $supplier] = $this->context();
        $lines = $this->actingAs($user)->preview(self::HEADER."\nNEW,Filter,1,30,10\nNEW,Filter,2,30,20\n")->assertOk()->json('lines');
        $part = $this->part($dealer, 'new');
        $this->post(route('app.part-purchases.store'), $this->document($supplier, $lines))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('parts', 1);
        self::assertSame('5.000', $part->refresh()->stock);
        self::assertSame('30.00', $part->extra->refresh()->price);
    }

    public function test_failed_posting_rolls_back_new_catalogue_parts_retail_updates_and_document_numbers(): void
    {
        [$dealer, $user, $supplier] = $this->context();
        $part = $this->part($dealer, 'EXISTING');
        $foreign = $this->part(Dealer::factory()->create(), 'FOREIGN');
        $lines = $this->actingAs($user)->preview(self::HEADER."\nNEW,New filter,1,30,10\nEXISTING,Filter,1,40,10\n")->assertOk()->json('lines');
        $lines[] = ['part_id' => $foreign->id, 'qty' => '1.000', 'unit_cost_net' => '10.00', 'vat_rate' => '23.00'];
        try {
            app(PostPartPurchase::class)->handle($this->document($supplier, $lines), $user);
            self::fail('Posting a foreign part must fail.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('lines.2.part_id', $exception->errors());
        }
        $this->assertDatabaseMissing('parts', ['dealer_id' => $dealer->id, 'code' => 'NEW']);
        self::assertSame('20.00', $part->extra->refresh()->price);
        self::assertSame('2.000', $part->refresh()->stock);
        $this->assertDatabaseCount('parts_purchases', 0);
        $this->assertDatabaseCount('parts_purchases_lines', 0);
        $this->assertDatabaseCount('part_inventory_movements', 0);
        $this->assertDatabaseCount('financial_documents', 0);
        $this->assertDatabaseCount('document_sequences', 0);
    }

    public function test_semicolon_and_windows_1252_csvs_are_supported(): void
    {
        [, $user] = $this->context();
        $this->actingAs($user)->preview("Part number;Description;Quantity;Unit price;Extended price\nNEW;Caf\xe9 filter;1;30;10\n")
            ->assertOk()->assertJsonPath('lines.0.new_part.name', 'Café filter')->assertJsonPath('lines.0.unit_cost_net', '10.00');
    }

    public function test_invalid_rows_and_conflicting_or_ambiguous_codes_are_reported(): void
    {
        [$dealer, $user] = $this->context();
        $this->part($dealer, 'DUPLICATE');
        $this->part($dealer, 'DUPLICATE');
        $this->actingAs($user)->preview(self::HEADER."\nNEW,Valid,1,20,10\nBAD,Invalid,0,20,10\nNEW,Conflicting,1,21,10\nDUPLICATE,Ambiguous,1,20,10\nBROKEN,Too,few\n")
            ->assertOk()->assertJsonCount(1, 'lines')->assertJsonCount(4, 'errors')
            ->assertJsonPath('errors.0.row', 3)->assertJsonPath('errors.1.row', 4)->assertJsonPath('errors.2.row', 5)->assertJsonPath('errors.3.row', 6);
        $this->assertDatabaseCount('parts', 2);
        $this->assertDatabaseCount('parts_purchases', 0);
    }

    public function test_invalid_headers_binary_data_excess_rows_and_disallowed_roles_are_rejected(): void
    {
        [$dealer, $user] = $this->context();
        $this->actingAs($user)->preview('code,name,qty')->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->preview(self::HEADER."\nNEW,\0binary,1,30,10\n")->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->preview(self::HEADER."\n".str_repeat("NEW,Filter,1,30,10\n", 251))->assertUnprocessable()->assertJsonValidationErrors('file');
        foreach (['technician', 'sales executive'] as $role) {
            $this->actingAs(User::factory()->forDealer($dealer)->create(['type' => $role, 'permissions' => $role]))
                ->preview(self::HEADER."\nNEW,Filter,1,30,10\n")->assertForbidden();
        }
        $this->assertDatabaseCount('parts', 0);
    }

    public function test_new_parts_require_all_catalogue_fields_and_cannot_be_added_to_credit_notes(): void
    {
        [, $user, $supplier] = $this->context();
        $lines = $this->actingAs($user)->preview(self::HEADER."\nNEW,Filter,1,30,10\n")->assertOk()->json('lines');
        $invalid = $lines;
        unset($invalid[0]['new_part']['name']);
        $this->postJson(route('app.part-purchases.store'), $this->document($supplier, $invalid))
            ->assertUnprocessable()->assertJsonValidationErrors('lines.0.new_part.name');
        $this->postJson(route('app.part-purchases.store'), [...$this->document($supplier, $lines), 'type' => 'credit_note'])
            ->assertUnprocessable()->assertJsonValidationErrors(['lines.0.new_part', 'lines.0.retail_price']);
        $lines[0]['new_part'] = null;
        $this->postJson(route('app.part-purchases.store'), $this->document($supplier, $lines))
            ->assertUnprocessable()->assertJsonValidationErrors('lines.0.part_id');
        $this->assertDatabaseCount('parts', 0);
        $this->assertDatabaseCount('parts_purchases', 0);
    }

    private function preview(string $csv): TestResponse
    {
        return $this->postJson(route('app.part-purchases.csv-preview'), ['file' => UploadedFile::fake()->createWithContent('parts.csv', $csv)]);
    }

    private function context(): array
    {
        $dealer = Dealer::factory()->create();
        $user = User::factory()->forDealer($dealer)->create(['type' => 'parts advisor', 'permissions' => 'parts advisor']);
        $supplier = Contact::factory()->forDealer($dealer)->create(['kind' => 'company', 'type' => 'supplier', 'name' => 'Supplier Ltd']);

        return [$dealer, $user, $supplier];
    }

    private function part(Dealer $dealer, string $code): Part
    {
        $part = Part::query()->create(['dealer_id' => $dealer->id, 'code' => $code, 'name' => 'Filter', 'status' => 'active', 'stock' => '2.000']);
        $part->extra()->create(['stock' => 0, 'cost_price' => '5.00', 'price' => '20.00', 'retail_price' => '24.60',
            'retail_vat' => '23.00', 'service_vat' => '13.50', 'custom' => []]);

        return $part->load('extra');
    }

    private function document(Contact $supplier, array $lines): array
    {
        return ['type' => 'invoice', 'supplier_id' => $supplier->id, 'supplier_reference' => 'CSV-001',
            'document_date' => '2026-10-05', 'xero_tracking' => [], 'lines' => $lines];
    }
}
