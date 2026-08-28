<?php

namespace Tests\Feature;

use App\Models\Dealer;
use App\Models\Integration;
use App\Models\Option;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class IntegrationManagementTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTenantTestSchema();
    }

    public function test_only_dealer_administrators_can_access_integrations(): void
    {
        $dealer = Dealer::factory()->create();

        foreach (['administrator', 'super admin'] as $accessLevel) {
            $this->actingAs($this->dealerUser($dealer, $accessLevel))
                ->get(route('app.integrations.index'))
                ->assertOk();
        }

        $this->actingAs($this->dealerUser($dealer, 'sales manager'))
            ->get(route('app.integrations.index'))
            ->assertForbidden();
    }

    public function test_integration_page_reads_legacy_keys_without_exposing_secrets(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'administrator');
        $this->setting($dealer, 'intMCStatus', 'active');
        $this->setting($dealer, 'intMCUsername', 'motor-user');
        $this->setting($dealer, 'intMCPassword', 'legacy-secret');
        $this->setting($dealer, 'intXeroStatus', 'active');
        $this->setting($dealer, 'intXeroTenant', '12345678-1234-1234-1234-123456789abc');
        $this->setting($dealer, 'intXeroRefreshToken', 'refresh-secret');
        $this->setting($dealer, 'intXeroUsedSalesCode', '200');
        $this->setting($dealer, 'intImapHost', 'imap.example.ie');
        $this->setting($dealer, 'intImapUsername', 'leads@example.ie');
        $this->setting($dealer, 'intImapPassword', 'legacy-inbox-secret');

        $this->actingAs($user)
            ->get(route('app.integrations.index'))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('App/Integrations/Index')
                ->where('integrations.motorcheck.state', 'connected')
                ->where('integrations.motorcheck.username', 'motor-user')
                ->where('integrations.motorcheck.has_password', true)
                ->missing('integrations.motorcheck.password')
                ->where('integrations.xero.state', 'connected')
                ->where('integrations.xero.tenant_reference', '****789abc')
                ->where('integrations.xero.account_mappings', 1)
                ->where('integrations.xero.account_codes.0.label', 'Used Car Sales')
                ->where('integrations.xero.account_codes.0.value', '200')
                ->where('integrations.imap.state', 'inactive')
                ->where('integrations.imap.username', 'leads@example.ie')
                ->where('integrations.imap.has_password', true)
                ->missing('integrations.imap.password')
                ->missing('integrations.email')
                ->missing('integrations.parts')
                ->missing('integrations.xero.refresh_token'));
    }

    public function test_administrator_can_update_motorcheck_for_their_dealer(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'administrator');
        $this->setting($dealer, 'intMCPassword', 'existing-password');
        $this->setting($otherDealer, 'intMCUsername', 'other-user');

        $this->actingAs($user)
            ->put(route('app.integrations.motorcheck.update'), [
                'status' => 'active',
                'username' => 'updated-user',
                'password' => '',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('integrations', [
            'dealer_id' => $dealer->id,
            'name' => 'intMCPassword',
            'value' => 'existing-password',
        ]);
        $this->assertDatabaseHas('integrations', [
            'dealer_id' => $otherDealer->id,
            'name' => 'intMCUsername',
            'value' => 'other-user',
        ]);

        $this->actingAs($user)
            ->put(route('app.integrations.motorcheck.update'), [
                'status' => 'active',
                'username' => 'updated-user',
                'password' => 'new-secret',
            ])
            ->assertSessionHasNoErrors();

        $storedPassword = Integration::query()
            ->forDealer($dealer)
            ->where('name', 'intMCPassword')
            ->value('value');

        $this->assertStringStartsWith('encrypted:', $storedPassword);
        $this->assertStringNotContainsString('new-secret', $storedPassword);
    }

    public function test_motorcheck_requires_a_password_when_first_enabled(): void
    {
        $dealer = Dealer::factory()->create();

        $this->actingAs($this->dealerUser($dealer, 'administrator'))
            ->put(route('app.integrations.motorcheck.update'), [
                'status' => 'active',
                'username' => 'motor-user',
                'password' => '',
            ])
            ->assertSessionHasErrors('password');
    }

    public function test_xero_disconnect_is_scoped_and_preserves_account_mappings(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'administrator');

        foreach (['intXeroStatus' => 'active', 'intXeroTenant' => 'tenant', 'intXeroRefreshToken' => 'token', 'intXeroNewSalesCode' => '200'] as $name => $value) {
            $this->setting($dealer, $name, $value);
        }
        $this->setting($otherDealer, 'intXeroRefreshToken', 'other-token');

        $this->actingAs($user)
            ->delete(route('app.integrations.xero.disconnect'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('integrations', [
            'dealer_id' => $dealer->id,
            'name' => 'intXeroStatus',
            'value' => 'inactive',
        ]);
        $this->assertDatabaseHas('integrations', [
            'dealer_id' => $dealer->id,
            'name' => 'intXeroNewSalesCode',
            'value' => '200',
        ]);
        $this->assertDatabaseHas('integrations', [
            'dealer_id' => $otherDealer->id,
            'name' => 'intXeroRefreshToken',
            'value' => 'other-token',
        ]);
        $this->assertDatabaseHas('integrations', [
            'dealer_id' => $dealer->id,
            'name' => 'intXeroRefreshToken',
            'value' => null,
        ]);
    }

    public function test_administrator_can_update_all_xero_account_codes_for_their_dealer(): void
    {
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'administrator');
        $this->setting($otherDealer, 'intXeroUsedSalesCode', 'other-code');

        $this->actingAs($user)
            ->put(route('app.integrations.xero.update'), [
                'account_codes' => $this->xeroCodes(),
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Xero account codes updated.');

        $this->assertDatabaseHas('integrations', [
            'dealer_id' => $dealer->id,
            'name' => 'intXeroUsedSalesCode',
            'value' => '400',
        ]);
        $this->assertDatabaseHas('integrations', [
            'dealer_id' => $dealer->id,
            'name' => 'intXeroContactDepositsCode',
            'value' => '412',
        ]);
        $this->assertDatabaseHas('integrations', [
            'dealer_id' => $otherDealer->id,
            'name' => 'intXeroUsedSalesCode',
            'value' => 'other-code',
        ]);
    }

    public function test_xero_connect_uses_transplanted_global_credentials_and_stores_oauth_state(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'administrator');
        Option::query()->create(['title' => 'xero client id', 'value' => 'legacy-client-id']);
        Option::query()->create(['title' => 'xero client secret', 'value' => 'legacy-client-secret']);

        $response = $this->actingAs($user)
            ->get(route('app.integrations.xero.connect'));

        $response->assertRedirectContains('https://login.xero.com/identity/connect/authorize');
        $response->assertSessionHas('xero.oauth', function (array $oauth) use ($dealer): bool {
            return $oauth['dealer_id'] === $dealer->id
                && is_string($oauth['state'])
                && strlen($oauth['state']) === 64;
        });

        $location = $response->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->assertSame('legacy-client-id', $query['client_id']);
        $this->assertSame(route('app.integrations.xero.callback'), $query['redirect_uri']);
        $this->assertStringContainsString('offline_access', $query['scope']);
    }

    public function test_xero_callback_stores_the_latest_tenant_and_an_encrypted_refresh_token(): void
    {
        config()->set('services.xero.client_id', 'client-id');
        config()->set('services.xero.client_secret', 'client-secret');

        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'administrator');

        Http::fake([
            'https://identity.xero.com/connect/token' => Http::response([
                'access_token' => 'access-token',
                'refresh_token' => 'new-refresh-token',
            ]),
            'https://api.xero.com/connections' => Http::response([
                [
                    'tenantId' => 'older-tenant',
                    'updatedDateUtc' => '2026-01-01T10:00:00.0000000',
                ],
                [
                    'tenantId' => 'latest-tenant',
                    'updatedDateUtc' => '2026-07-01T10:00:00.0000000',
                ],
            ]),
        ]);

        $this->actingAs($user)
            ->withSession(['xero.oauth' => [
                'state' => 'valid-state',
                'dealer_id' => $dealer->id,
                'expires_at' => now()->addMinutes(5)->getTimestamp(),
            ]])
            ->get(route('app.integrations.xero.callback', [
                'state' => 'valid-state',
                'code' => 'authorization-code',
            ]))
            ->assertRedirectToRoute('app.integrations.index')
            ->assertSessionHas('status', 'Xero connected successfully.');

        $this->assertDatabaseHas('integrations', [
            'dealer_id' => $dealer->id,
            'name' => 'intXeroTenant',
            'value' => 'latest-tenant',
        ]);
        $this->assertDatabaseHas('integrations', [
            'dealer_id' => $dealer->id,
            'name' => 'intXeroStatus',
            'value' => 'active',
        ]);

        $storedToken = Integration::query()
            ->forDealer($dealer)
            ->where('name', 'intXeroRefreshToken')
            ->value('value');

        $this->assertStringStartsWith('encrypted:', $storedToken);
        $this->assertSame('new-refresh-token', Crypt::decryptString(substr($storedToken, 10)));
    }

    public function test_xero_callback_rejects_an_invalid_state_without_calling_xero(): void
    {
        config()->set('services.xero.client_id', 'client-id');
        config()->set('services.xero.client_secret', 'client-secret');
        Http::fake();

        $dealer = Dealer::factory()->create();

        $this->actingAs($this->dealerUser($dealer, 'administrator'))
            ->withSession(['xero.oauth' => [
                'state' => 'expected-state',
                'dealer_id' => $dealer->id,
                'expires_at' => now()->addMinutes(5)->getTimestamp(),
            ]])
            ->get(route('app.integrations.xero.callback', [
                'state' => 'wrong-state',
                'code' => 'authorization-code',
            ]))
            ->assertRedirectToRoute('app.integrations.index')
            ->assertSessionHas('error');

        Http::assertNothingSent();
        $this->assertDatabaseMissing('integrations', [
            'dealer_id' => $dealer->id,
            'name' => 'intXeroTenant',
        ]);
    }

    private function setting(Dealer $dealer, string $name, ?string $value): Integration
    {
        return Integration::query()->create([
            'dealer_id' => $dealer->id,
            'name' => $name,
            'value' => $value,
        ]);
    }

    private function dealerUser(Dealer $dealer, string $accessLevel): User
    {
        return User::factory()->forDealer($dealer)->create([
            'permissions' => $accessLevel,
            'type' => $accessLevel,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function xeroCodes(): array
    {
        return [
            'used_vehicle_sales' => '400',
            'new_vehicle_sales' => '401',
            'used_vehicle_purchases' => '402',
            'new_vehicle_purchases' => '403',
            'trade_ins' => '404',
            'vrt' => '405',
            'profit' => '406',
            'taxes_and_charges' => '407',
            'warranty' => '408',
            'parts_purchases' => '409',
            'job_card_parts_sales' => '410',
            'counter_parts_sales' => '411',
            'contact_deposits' => '412',
        ];
    }
}
