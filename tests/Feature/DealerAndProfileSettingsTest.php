<?php

namespace Tests\Feature;

use App\Models\Dealer;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class DealerAndProfileSettingsTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTenantTestSchema();
    }

    public function test_accounts_can_update_general_dealer_info_but_not_super_admin_fields(): void
    {
        $dealer = Dealer::factory()->create(['tan' => 'ORIGINAL', 'part_sale_tolerance' => 5]);
        $accounts = $this->dealerUser($dealer, 'accounts');

        $this->actingAs($accounts)->get(route('app.dealer-info.edit'))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/DealerInfo/Edit')
                ->where('can_manage_system_fields', false));

        $this->actingAs($accounts)->put(route('app.dealer-info.update'), $this->dealerPayload([
            'name' => 'Updated Dealer',
            'tan' => 'SHOULD-NOT-SAVE',
            'part_sale_tolerance' => 99,
        ]))->assertSessionHasNoErrors();

        $dealer->refresh();
        $this->assertSame('Updated Dealer', $dealer->name);
        $this->assertSame('ORIGINAL', $dealer->tan);
        $this->assertSame(5, $dealer->part_sale_tolerance);

        $this->actingAs($this->dealerUser($dealer, 'sales manager'))
            ->get(route('app.dealer-info.edit'))
            ->assertForbidden();
    }

    public function test_super_admin_can_update_protected_dealer_fields(): void
    {
        $dealer = Dealer::factory()->create();
        $superAdmin = $this->dealerUser($dealer, 'super admin');

        $this->actingAs($superAdmin)->put(route('app.dealer-info.update'), $this->dealerPayload([
            'tan' => 'TAN-123',
            'active_period_start' => '2026-01-01',
            'active_period_end' => '2026-12-31',
            'part_sale_tolerance' => 25,
            'tech_profile_data' => true,
        ]))->assertSessionHasNoErrors();

        $dealer->refresh();
        $this->assertSame('TAN-123', $dealer->tan);
        $this->assertSame(25, $dealer->part_sale_tolerance);
        $this->assertSame('on', $dealer->tech_profile_data);
        $this->assertSame('2026-01-01', $dealer->active_period_start->format('Y-m-d'));
    }

    public function test_accounts_can_manage_dealer_logo_and_vehicle_invoice_details(): void
    {
        Storage::fake('local');

        $dealer = Dealer::factory()->create([
            'invoice' => ['Footer Text' => 'Keep this footer'],
            'warranty_doc_path' => null,
        ]);
        $accounts = $this->dealerUser($dealer, 'accounts');

        $this->actingAs($accounts)->post(route('app.dealer-info.logo.store'), [
            'file' => UploadedFile::fake()->image('dealer-logo.png', 320, 180),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $dealer->refresh();
        $firstLogo = (string) $dealer->invoice['logo'];
        $this->assertStringStartsWith("dealers/{$dealer->id}/dealer-info/logo/", $firstLogo);
        $this->assertSame('Keep this footer', $dealer->invoice['Footer Text']);
        Storage::disk('local')->assertExists($firstLogo);
        $this->actingAs($accounts)->get(route('app.dealer-info.logo'))->assertOk();

        $this->actingAs($accounts)->post(route('app.dealer-info.logo.store'), [
            'file' => UploadedFile::fake()->image('replacement.webp', 320, 180),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $dealer->refresh();
        Storage::disk('local')->assertMissing($firstLogo);
        Storage::disk('local')->assertExists((string) $dealer->invoice['logo']);

        $this->actingAs($accounts)->post(route('app.dealer-info.invoice-details.store'), [
            'file' => UploadedFile::fake()->create('invoice-details.pdf', 120, 'application/pdf'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $dealer->refresh();
        $invoiceDetails = (string) $dealer->warranty_doc_path;
        $this->assertStringStartsWith("dealers/{$dealer->id}/dealer-info/invoice-details/", $invoiceDetails);
        Storage::disk('local')->assertExists($invoiceDetails);
        $this->actingAs($accounts)->get(route('app.dealer-info.invoice-details'))->assertOk();

        $this->actingAs($accounts)->delete(route('app.dealer-info.logo.destroy'))->assertRedirect();
        $this->actingAs($accounts)->delete(route('app.dealer-info.invoice-details.destroy'))->assertRedirect();

        $dealer->refresh();
        $this->assertNull($dealer->invoice['logo']);
        $this->assertNull($dealer->warranty_doc_path);
        $this->assertSame('Keep this footer', $dealer->invoice['Footer Text']);
        Storage::disk('local')->assertMissing($invoiceDetails);
    }

    public function test_transplanted_legacy_dealer_assets_remain_available(): void
    {
        Storage::fake('legacy_uploads');

        $dealer = Dealer::factory()->create([
            'invoice' => ['logo' => 'legacy-logo.png'],
            'warranty_doc_path' => 'legacy-invoice-details.pdf',
        ]);
        $accounts = $this->dealerUser($dealer, 'accounts');
        Storage::disk('legacy_uploads')->put("sys_dealers/{$dealer->id}/legacy-logo.png", 'logo');
        Storage::disk('legacy_uploads')->put("sys_dealers/{$dealer->id}/legacy-invoice-details.pdf", 'pdf');

        $this->actingAs($accounts)->get(route('app.dealer-info.edit'))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('dealer_info.logo.name', 'legacy-logo.png')
                ->where('dealer_info.invoice_details.name', 'legacy-invoice-details.pdf'));
        $this->actingAs($accounts)->get(route('app.dealer-info.logo'))->assertOk();
        $this->actingAs($accounts)->get(route('app.dealer-info.invoice-details'))->assertOk();
    }

    public function test_users_without_dealer_info_access_cannot_manage_assets(): void
    {
        Storage::fake('local');

        $dealer = Dealer::factory()->create();
        $salesExecutive = $this->dealerUser($dealer, 'sales executive');

        $this->actingAs($salesExecutive)->post(route('app.dealer-info.logo.store'), [
            'file' => UploadedFile::fake()->image('dealer-logo.png'),
        ])->assertForbidden();
        $this->actingAs($salesExecutive)->post(route('app.dealer-info.invoice-details.store'), [
            'file' => UploadedFile::fake()->create('invoice-details.pdf', 20, 'application/pdf'),
        ])->assertForbidden();
    }

    public function test_user_can_update_own_profile_favourites_and_password(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales executive');

        $this->actingAs($user)->put(route('app.profile.update'), [
            'first_name' => 'Nora', 'last_name' => 'Kelly', 'email' => 'nora@example.ie',
            'landing_page' => '/app/vehicles',
            'favourites' => [
                ['name' => 'Current Stock', 'url' => '/app/vehicles'],
                ['name' => '', 'url' => ''], ['name' => '', 'url' => ''], ['name' => '', 'url' => ''], ['name' => '', 'url' => ''],
            ],
        ])->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame('Nora Kelly', $user->name);
        $this->assertSame('/app/vehicles', $user->landing_page);
        $this->assertSame('Current Stock', $user->favourite_1_name);

        $this->actingAs($user)->put(route('app.profile.password'), [
            'current_password' => 'password',
            'password' => 'NewPassword123',
            'password_confirmation' => 'NewPassword123',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('NewPassword123', $user->fresh()->password));
    }

    private function dealerUser(Dealer $dealer, string $accessLevel): User
    {
        return User::factory()->forDealer($dealer)->create(['permissions' => $accessLevel, 'type' => $accessLevel]);
    }

    /** @param array<string, mixed> $overrides @return array<string, mixed> */
    private function dealerPayload(array $overrides = []): array
    {
        return array_replace_recursive([
            'name' => 'H2O Motors', 'email' => 'dealer@example.ie', 'contact_number' => '012345678',
            'address' => ['line_1' => '1 Main Street', 'line_2' => '', 'town' => 'Dublin', 'county' => 'Dublin', 'postcode' => 'D01', 'country' => 'Ireland'],
            'multi_address' => [], 'invoice_footer' => 'Bank details', 'quote_footer' => 'Terms',
            'price_check' => 15, 'lifts' => 4, 'ready_for_sale' => true, 'stock_balance' => true, 'currency' => 'EUR',
            'parts_depreciation' => [
                ['days' => 0, 'percentage' => 0], ['days' => 90, 'percentage' => 10],
                ['days' => 180, 'percentage' => 25], ['days' => 365, 'percentage' => 50],
            ],
            'tan' => '', 'active_period_start' => null, 'active_period_end' => null,
            'part_sale_tolerance' => 0, 'tech_profile_data' => false,
        ], $overrides);
    }
}
