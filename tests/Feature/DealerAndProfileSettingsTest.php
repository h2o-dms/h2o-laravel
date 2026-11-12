<?php

namespace Tests\Feature;

use App\Models\BreakPeriod;
use App\Models\Dealer;
use App\Models\OpeningTime;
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
                ->where('dealer_info.email_sender_mode', 'dealer')
                ->where('can_manage_system_fields', false));

        $this->actingAs($accounts)->put(route('app.dealer-info.update'), $this->dealerPayload([
            'name' => 'Updated Dealer',
            'email_sender_mode' => 'user_dealer',
            'tan' => 'SHOULD-NOT-SAVE',
            'part_sale_tolerance' => 99,
        ]))->assertSessionHasNoErrors();

        $dealer->refresh();
        $this->assertSame('Updated Dealer', $dealer->name);
        $this->assertSame('user_dealer', $dealer->email_sender_mode);
        $this->assertSame('ORIGINAL', $dealer->tan);
        $this->assertSame(5, $dealer->part_sale_tolerance);

        $this->actingAs($this->dealerUser($dealer, 'sales manager'))
            ->get(route('app.dealer-info.edit'))
            ->assertForbidden();
    }

    public function test_sender_preference_is_validated_and_only_updates_the_current_dealer(): void
    {
        $dealer = Dealer::factory()->create(['email_sender_mode' => 'user']);
        $other = Dealer::factory()->create();
        $this->actingAs($this->dealerUser($dealer, 'accounts'));
        $this->put(route('app.dealer-info.update'), $this->dealerPayload(['email_sender_mode' => 'smtp']))
            ->assertSessionHasErrors('email_sender_mode');
        $this->assertSame('user', $dealer->fresh()->email_sender_mode);
        $this->put(route('app.dealer-info.update'), $this->dealerPayload())->assertSessionHasNoErrors();
        $this->assertSame('user', $dealer->fresh()->email_sender_mode);
        $this->put(route('app.dealer-info.update'), $this->dealerPayload(['email_sender_mode' => 'dealer', 'dealer_id' => $other->id]))
            ->assertSessionHasNoErrors();
        $this->assertSame('dealer', $dealer->fresh()->email_sender_mode);
        $this->assertSame('dealer', $other->fresh()->email_sender_mode);
        $this->actingAs($this->dealerUser($dealer, 'sales manager'))
            ->put(route('app.dealer-info.update'), $this->dealerPayload(['email_sender_mode' => 'user']))->assertForbidden();
        $this->assertSame('dealer', $dealer->fresh()->email_sender_mode);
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

    public function test_workshop_lift_changes_preserve_the_initial_count_and_require_explicit_corrections(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 11)->setTime(12, 0));
        $dealer = Dealer::factory()->create(['lifts' => 3]);
        $other = Dealer::factory()->create(['lifts' => 8]);
        $accounts = $this->dealerUser($dealer, 'accounts');
        $this->actingAs($accounts);
        $url = route('app.dealer-info.workshop.lifts.update');
        $change = ['effective_from' => '2026-10-01', 'lift_count' => 4, 'correct' => false];

        $this->put($url, $change + ['dealer_id' => $other->id])->assertSessionHasNoErrors();
        $this->put($url, ['effective_from' => '2026-12-01', 'lift_count' => 5, 'correct' => false])->assertSessionHasNoErrors();
        $this->put($url, array_replace($change, ['lift_count' => 6]))->assertSessionHasErrors('effective_from');
        $this->put($url, array_replace($change, ['lift_count' => -1]))->assertSessionHasErrors('lift_count');

        $this->get(route('app.dealer-info.edit'))->assertInertia(fn (Assert $page): Assert => $page
            ->component('App/DealerInfo/Edit')
            ->where('workshop.lifts.current_count', 4)
            ->where('workshop.lifts.initial_count', 3)
            ->has('workshop.lifts.changes', 2)
            ->where('workshop.lifts.changes.1.recorded_by', $accounts->name));

        $this->put($url, array_replace($change, ['lift_count' => 0, 'correct' => true]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('dealer_lift_history', ['dealer_id' => $dealer->id, 'effective_from' => '2026-10-01', 'lift_count' => 0, 'recorded_by' => $accounts->id]);
        $this->assertDatabaseMissing('dealer_lift_history', ['dealer_id' => $other->id]);
        $this->put(route('app.dealer-info.update'), $this->dealerPayload(['lifts' => 99]))->assertSessionHasNoErrors();
        $this->assertSame(3, $dealer->fresh()->lifts);
        $this->actingAs($this->dealerUser($dealer, 'sales manager'))->put($url, $change)->assertForbidden();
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
            'file' => UploadedFile::fake()->image('replacement.png', 320, 180),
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

    public function test_users_without_dealer_info_access_cannot_manage_assets_or_workshop_settings(): void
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
        $this->actingAs($salesExecutive)->put(route('app.dealer-info.workshop.hours.update'), [
            'week_start' => '2026-08-24',
            'hours' => $this->workshopHours(),
            'carry_over' => false,
        ])->assertForbidden();
        $this->actingAs($salesExecutive)->put(route('app.dealer-info.workshop.breaks.update'), [
            'breaks' => [],
        ])->assertForbidden();
    }

    public function test_dealer_info_includes_transplanted_workshop_hours_and_breaks(): void
    {
        $dealer = Dealer::factory()->create();
        $accounts = $this->dealerUser($dealer, 'accounts');
        OpeningTime::query()->create([
            'dealer_id' => $dealer->id,
            'start' => '2026-08-24 00:00:00',
            'end' => '2026-08-24 08:30:00',
            'type' => 'Open',
            'status' => 'active',
        ]);
        OpeningTime::query()->create([
            'dealer_id' => $dealer->id,
            'start' => '2026-08-24 00:00:00',
            'end' => '2026-08-24 01:00:00',
            'type' => 'Closed',
            'status' => 'active',
        ]);
        BreakPeriod::query()->create([
            'dealer_id' => $dealer->id,
            'day' => 1,
            'start_time' => '11:00',
            'end_time' => '11:15',
        ]);

        $this->actingAs($accounts)->get(route('app.dealer-info.edit'))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('workshop.opening_weeks.2026-08-24.mon.open', 8.5)
                ->where('workshop.opening_weeks.2026-08-24.mon.closed', 1)
                ->where('workshop.breaks.0.day', 1)
                ->where('workshop.breaks.0.start_time', '11:00'));
    }

    public function test_accounts_can_replace_a_workshop_week_and_carry_open_hours_forward(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $accounts = $this->dealerUser($dealer, 'accounts');
        OpeningTime::query()->create([
            'dealer_id' => $dealer->id,
            'start' => '2026-08-31 00:00:00',
            'end' => '2026-08-31 03:00:00',
            'type' => 'Open',
            'status' => 'active',
        ]);
        OpeningTime::query()->create([
            'dealer_id' => $otherDealer->id,
            'start' => '2026-08-24 00:00:00',
            'end' => '2026-08-24 06:00:00',
            'type' => 'Open',
            'status' => 'active',
        ]);

        $this->actingAs($accounts)->put(route('app.dealer-info.workshop.hours.update'), [
            'week_start' => '2026-08-24',
            'hours' => $this->workshopHours(['mon' => ['open' => 8.5, 'closed' => 1]]),
            'carry_over' => true,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('opening_times', [
            'dealer_id' => $dealer->id,
            'start' => '2026-08-24 00:00:00',
            'end' => '2026-08-24 08:30:00',
            'type' => 'Open',
        ]);
        $this->assertDatabaseHas('opening_times', [
            'dealer_id' => $dealer->id,
            'start' => '2026-08-24 00:00:00',
            'end' => '2026-08-24 01:00:00',
            'type' => 'Closed',
        ]);
        $this->assertDatabaseHas('opening_times', [
            'dealer_id' => $dealer->id,
            'start' => '2026-08-31 00:00:00',
            'end' => '2026-08-31 08:30:00',
            'type' => 'Open',
        ]);
        $this->assertDatabaseHas('opening_times', [
            'dealer_id' => $otherDealer->id,
            'start' => '2026-08-24 00:00:00',
            'end' => '2026-08-24 06:00:00',
        ]);
    }

    public function test_accounts_can_replace_technician_break_times(): void
    {
        $dealer = Dealer::factory()->create();
        $accounts = $this->dealerUser($dealer, 'accounts');
        BreakPeriod::query()->create([
            'dealer_id' => $dealer->id,
            'day' => 1,
            'start_time' => '10:00',
            'end_time' => '10:15',
        ]);

        $this->actingAs($accounts)->put(route('app.dealer-info.workshop.breaks.update'), [
            'breaks' => [
                ['day' => 1, 'start_time' => '11:00', 'end_time' => '11:15'],
                ['day' => 5, 'start_time' => '13:00', 'end_time' => '13:30'],
            ],
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('breaks', ['dealer_id' => $dealer->id, 'start_time' => '10:00']);
        $this->assertDatabaseHas('breaks', ['dealer_id' => $dealer->id, 'day' => 1, 'start_time' => '11:00', 'end_time' => '11:15']);
        $this->assertDatabaseHas('breaks', ['dealer_id' => $dealer->id, 'day' => 5, 'start_time' => '13:00', 'end_time' => '13:30']);
    }

    public function test_user_can_update_own_profile_favourites_and_password(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'sales executive');

        $this->actingAs($user)->put(route('app.profile.update'), [
            'first_name' => 'Nora', 'last_name' => 'Kelly', 'email' => 'nora@example.ie',
            'chat_email_notifications' => false,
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
        $this->assertFalse($user->chat_email_notifications);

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

    private function dealerPayload(array $overrides = []): array
    {
        return array_replace_recursive([
            'name' => 'H2O Motors', 'email' => 'dealer@example.ie', 'contact_number' => '012345678',
            'address' => ['line_1' => '1 Main Street', 'line_2' => '', 'town' => 'Dublin', 'county' => 'Dublin', 'postcode' => 'D01', 'country' => 'Ireland'],
            'multi_address' => [], 'invoice_footer' => 'Bank details', 'quote_footer' => 'Terms',
            'price_check' => 15, 'ready_for_sale' => true, 'stock_balance' => true, 'currency' => 'EUR',
            'parts_depreciation' => [
                ['days' => 0, 'percentage' => 0], ['days' => 90, 'percentage' => 10],
                ['days' => 180, 'percentage' => 25], ['days' => 365, 'percentage' => 50],
            ],
            'tan' => '', 'active_period_start' => null, 'active_period_end' => null,
            'part_sale_tolerance' => 0, 'tech_profile_data' => false,
        ], $overrides);
    }

    private function workshopHours(array $overrides = []): array
    {
        return array_replace_recursive([
            'mon' => ['open' => 0, 'closed' => 0],
            'tue' => ['open' => 0, 'closed' => 0],
            'wed' => ['open' => 0, 'closed' => 0],
            'thu' => ['open' => 0, 'closed' => 0],
            'fri' => ['open' => 0, 'closed' => 0],
            'sat' => ['open' => 0, 'closed' => 0],
            'sun' => ['open' => 0, 'closed' => 0],
        ], $overrides);
    }
}
