<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\AdminAuditLog;
use App\Models\Category;
use App\Models\Dealer;
use App\Models\MailSetting;
use App\Models\Plan;
use App\Models\User;
use App\Models\VatType;
use App\Models\VehicleType;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

final class BackofficeManagementTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
        $this->withoutMiddleware(PreventRequestForgery::class);
    }

    public function test_administrator_can_create_a_plan_and_dealer_subscription(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin, 'admin')->post(route('admin.plans.store'), [
            'product' => 'H2O Professional',
            'nickname' => 'Professional',
            'description' => 'Dealer management plan',
            'features' => "Stock management\nWorkshop",
            'interval' => 'month',
            'amount' => '299.00',
            'currency' => 'eur',
            'status' => 'active',
        ])->assertSessionHasNoErrors();

        $plan = Plan::query()->firstOrFail();

        $response = $this->actingAs($admin, 'admin')->post(route('admin.dealers.store'), [
            'name' => 'Dublin H2O Motors',
            'first_name' => 'Dublin',
            'last_name' => 'Administrator',
            'email' => 'hello@dublinh2o.ie',
            'contact_number' => '01 555 0100',
            'status' => 'active',
            'currency' => 'EUR',
            'simi' => true,
            'sales_sheet' => 1,
            'closed_pipeline_enabled' => true,
            'reply_to_name' => 'Dublin Sales',
            'reply_to_email' => 'sales@dublinh2o.ie',
            'plan_id' => $plan->getKey(),
            'subscription_status' => 'active',
            'trial_end' => null,
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'subscription_notes' => 'Initial rebuild subscription',
        ]);

        $dealer = Dealer::query()->where('email', 'hello@dublinh2o.ie')->firstOrFail();
        $response->assertRedirect(route('admin.dealers.edit', $dealer));
        $this->assertSame($plan->getKey(), $dealer->subscription->plan_id);
        $this->assertSame('sales@dublinh2o.ie', $dealer->reply_to_email);
        $this->assertTrue($dealer->simi);
        $this->assertSame(1, $dealer->sales_sheet);
        $this->assertTrue($dealer->closed_pipeline_enabled);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'dealer.created', 'dealer_id' => $dealer->getKey()]);
        $this->assertSame(1, AdminAuditLog::query()->where('action', 'dealer.created')->firstOrFail()->metadata['sales_sheet']);
        $this->assertSame(11, VatType::query()->where('dealer_id', $dealer->getKey())->count());
        $this->assertSame($admin->getKey(), VatType::query()->where('dealer_id', $dealer->getKey())->value('created_by_user_id'));
        $this->assertSame(['Sample'], Category::query()->where('dealer_id', $dealer->getKey())->pluck('name')->all());
        $this->assertSame(
            ['New Vehicle', 'Other Vehicle', 'Used Vehicle'],
            VehicleType::query()->where('dealer_id', $dealer->getKey())->orderBy('name')->pluck('name')->all(),
        );
    }

    public function test_dealer_features_can_be_edited_and_reloaded_without_changing_other_dealers(): void
    {
        $admin = $this->admin();
        $dealer = Dealer::factory()->create(['simi' => true, 'sales_sheet' => 1, 'closed_pipeline_enabled' => true]);
        $otherDealer = Dealer::factory()->create(['simi' => true, 'sales_sheet' => 1, 'closed_pipeline_enabled' => true]);

        $payload = [
            'name' => $dealer->name,
            'email' => $dealer->email,
            'contact_number' => $dealer->contact_number,
            'status' => 'active',
            'currency' => 'EUR',
            'simi' => false,
            'sales_sheet' => 0,
            'closed_pipeline_enabled' => false,
        ];

        $this->actingAs($admin, 'admin')->put(route('admin.dealers.update', $dealer), $payload)
            ->assertSessionHasNoErrors();

        $dealer->refresh();
        $this->assertFalse($dealer->simi);
        $this->assertSame(0, $dealer->sales_sheet);
        $this->assertFalse($dealer->closed_pipeline_enabled);
        $this->assertTrue($otherDealer->fresh()->simi);
        $this->assertSame(1, $otherDealer->fresh()->sales_sheet);
        $this->assertTrue($otherDealer->fresh()->closed_pipeline_enabled);

        $audit = AdminAuditLog::query()->where('action', 'dealer.updated')->firstOrFail();
        $this->assertSame(true, $audit->metadata['before']['simi']);
        $this->assertSame(false, $audit->metadata['after']['simi']);

        $this->actingAs($admin, 'admin')->put(route('admin.dealers.update', $dealer), [
            ...$payload,
            'simi' => 'invalid',
            'sales_sheet' => 2,
            'closed_pipeline_enabled' => 'invalid',
        ])->assertSessionHasErrors(['simi', 'sales_sheet', 'closed_pipeline_enabled']);

        $this->assertFalse($dealer->fresh()->simi);

        $this->actingAs($admin, 'admin')->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
        ])->get(route('admin.dealers.edit', $dealer))
            ->assertOk()
            ->assertJsonPath('props.dealer.simi', false)
            ->assertJsonPath('props.dealer.sales_sheet', 0)
            ->assertJsonPath('props.dealer.closed_pipeline_enabled', false);

        $this->actingAs($admin, 'admin')->get(route('admin.dealers.edit', $otherDealer))
            ->assertOk()
            ->assertJsonPath('props.dealer.simi', true)
            ->assertJsonPath('props.dealer.sales_sheet', 1)
            ->assertJsonPath('props.dealer.closed_pipeline_enabled', true);
    }

    public function test_central_mail_password_is_encrypted_and_can_be_left_unchanged(): void
    {
        $this->freezeTime();
        $admin = $this->admin();
        $payload = [
            'enabled' => true,
            'mailer' => 'smtp',
            'host' => 'smtp.example.ie',
            'port' => 587,
            'scheme' => 'smtp',
            'username' => 'mailer@example.ie',
            'password' => 'not-plain-text',
            'from_name' => 'H2O DMS',
            'from_address' => 'notifications@h2o.ie',
        ];

        $this->actingAs($admin, 'admin')->put(route('admin.mail-settings.update'), $payload)
            ->assertSessionHasNoErrors();
        self::assertSame(now()->timestamp, Cache::get('illuminate:queue:restart'));

        $stored = DB::table('mail_settings')->value('password');
        $this->assertNotSame('not-plain-text', $stored);
        $this->assertSame('not-plain-text', MailSetting::query()->firstOrFail()->password);

        $this->travel(1)->seconds();
        $this->actingAs($admin, 'admin')->put(route('admin.mail-settings.update'), [
            ...$payload,
            'password' => '',
            'host' => 'smtp2.example.ie',
        ])->assertSessionHasNoErrors();

        self::assertSame(now()->timestamp, Cache::get('illuminate:queue:restart'));
        $this->assertSame('not-plain-text', MailSetting::query()->firstOrFail()->password);
    }

    public function test_administrator_can_impersonate_an_active_dealer_user_and_return(): void
    {
        $admin = $this->admin();
        $dealer = Dealer::factory()->create();
        $target = User::factory()->forDealer($dealer)->create([
            'permissions' => 'sales executive',
            'type' => 'sales executive',
        ]);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.dealers.impersonate', [$dealer, $target]))
            ->assertRedirect(route('app.dashboard'))
            ->assertSessionHas('impersonator_admin_id', $admin->getKey());

        $this->assertAuthenticatedAs($target, 'web');
        $this->assertAuthenticatedAs($admin, 'admin');

        $this->actingAs($target, 'web')->post(route('app.impersonation.stop'))
            ->assertRedirect(route('admin.dealers.edit', $dealer));

        $this->assertGuest('web');
        $this->assertAuthenticatedAs($admin, 'admin');
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'impersonation.stopped']);
    }

    public function test_archiving_a_dealer_blocks_existing_sessions_and_new_logins(): void
    {
        $dealer = Dealer::factory()->create();
        $user = User::factory()->forDealer($dealer)->create([
            'type' => 'sales executive', 'permissions' => 'sales executive', 'password' => bcrypt('test-password'),
        ]);
        $this->actingAs($user)->get(route('app.vehicles.index'))->assertOk();
        $dealer->update(['status' => 'archived']);
        $this->actingAs($user->fresh())->get(route('app.vehicles.index'))->assertForbidden();
        $this->post(route('logout'))->assertRedirect();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'test-password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_admin_permissions_are_enforced(): void
    {
        $admin = $this->admin(['dealers.view']);

        $this->actingAs($admin, 'admin')->get(route('admin.dealers.index'))->assertOk();
        $this->actingAs($admin, 'admin')->get(route('admin.plans.index'))->assertForbidden();
        $this->actingAs($admin, 'admin')->get(route('admin.mail-settings.edit'))->assertForbidden();
    }

    public function test_impersonating_a_technician_lands_in_the_restricted_workspace(): void
    {
        $admin = $this->admin();
        $dealer = Dealer::factory()->create();
        $technician = User::factory()->forDealer($dealer)->create([
            'permissions' => 'administrator',
            'type' => 'technician',
        ]);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.dealers.impersonate', [$dealer, $technician]))
            ->assertRedirect(route('app.technician.job-cards.index'));
    }

    private function admin(array $permissions = ['*']): User
    {
        return User::factory()->create([
            'admin_name' => 'Backoffice Admin',
            'admin_status' => 'active',
            'can_access_admin' => true,
            'admin_permissions' => $permissions,
        ]);
    }
}
