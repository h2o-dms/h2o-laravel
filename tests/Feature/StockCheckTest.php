<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Dealer;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Http\UploadedFile;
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
            ->assertJsonPath('summary.no_lender', 1)->assertJsonPath('summary.missing_stock', 3)->assertJsonPath('rows.0.balance', '100.00');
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
