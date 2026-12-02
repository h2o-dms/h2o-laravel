<?php

namespace Tests\Feature;

use App\Integrations\DealerIntegrationSettings;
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
        $this->fakeXero([
            ['id' => 'other-connection', 'tenantId' => 'other-tenant', 'tenantName' => 'Other Company'],
            ['id' => 'dealer-connection', 'tenantId' => 'tenant', 'tenantName' => 'Dealer Company'],
        ]);
        $dealer = Dealer::factory()->create();
        $otherDealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'administrator');

        foreach (['intXeroStatus' => 'active', 'intXeroTenant' => 'tenant', 'intXeroRefreshToken' => 'token', 'intXeroNewSalesCode' => '200'] as $name => $value) {
            $this->setting($dealer, $name, $value);
        }
        $this->setting($otherDealer, 'intXeroRefreshToken', 'other-token');

        $this->actingAs($user)
            ->delete(route('app.integrations.xero.disconnect'))
            ->assertSessionHas('status', 'Xero disconnected.');

        Http::assertSent(fn ($request) => $request->method() === 'DELETE'
            && $request->url() === 'https://api.xero.com/connections/dealer-connection'
            && $request->hasHeader('Authorization', 'Bearer access-token'));
        Http::assertNotSent(fn ($request) => $request->method() === 'DELETE'
            && $request->url() !== 'https://api.xero.com/connections/dealer-connection');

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
        config(['services.xero.client_id' => 'client-id', 'services.xero.client_secret' => 'client-secret']);
        $this->setting($dealer, 'intXeroStatus', 'active');
        $this->setting($dealer, 'intXeroTenant', 'tenant');
        $this->setting($dealer, 'intXeroRefreshToken', Crypt::encryptString('refresh-token'));
        $accounts = collect($this->xeroCodes())->map(fn ($code, $key) => [
            'Code' => $code, 'Name' => $key, 'Status' => 'ACTIVE',
            'Type' => in_array($code, ['402', '403', '405', '409'], true) ? 'DIRECTCOSTS' : 'REVENUE',
            'SystemAccount' => $code === '412' ? 'DEBTORS' : '',
        ])->values()->all();
        Http::preventStrayRequests();
        Http::fake([
            'https://identity.xero.com/connect/token' => Http::response(['access_token' => 'access-token', 'refresh_token' => 'new-token']),
            'https://api.xero.com/api.xro/2.0/Accounts' => Http::response(['Accounts' => $accounts]),
        ]);

        $this->actingAs($user)->getJson(route('app.integrations.xero.accounts'))
            ->assertOk()->assertJsonPath('choices.contact_deposits.0.code', '412');
        $this->put(route('app.integrations.xero.update'), [
            'tenant' => 'tenant',
            'account_codes' => [...$this->xeroCodes(), 'used_vehicle_sales' => '402'],
        ])->assertSessionHasErrors('account_codes.used_vehicle_sales');
        $this->put(route('app.integrations.xero.update'), [
            'tenant' => 'tenant',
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
        $this->assertSame(
            'offline_access accounting.settings.read accounting.invoices accounting.banktransactions accounting.contacts accounting.attachments',
            $query['scope'],
        );
    }

    public function test_xero_callback_requires_selecting_an_organisation_when_xero_returns_multiple(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'administrator');
        $otherUser = $this->dealerUser(Dealer::factory()->create(), 'administrator');
        $this->fakeXero([
            ['id' => 'older-connection', 'tenantId' => 'older-tenant', 'tenantName' => 'Older Company'],
            ['id' => 'latest-connection', 'tenantId' => 'latest-tenant', 'tenantName' => 'Latest Company'],
        ]);

        $this->actingAs($user)
            ->withSession(['xero.oauth' => [
                'state' => 'valid-state',
                'dealer_id' => $dealer->id,
                'user_id' => $user->id,
                'expires_at' => now()->addMinutes(5)->getTimestamp(),
            ]])
            ->get(route('app.integrations.xero.callback', [
                'state' => 'valid-state',
                'code' => 'authorization-code',
            ]))
            ->assertRedirectToRoute('app.integrations.index')
            ->assertSessionHas('xero.pending.refresh_token', fn (string $token): bool => Crypt::decryptString($token) === 'new-refresh-token');

        $this->assertNull(app(DealerIntegrationSettings::class)->xeroConnection($dealer->id));
        $this->get(route('app.integrations.index'))->assertInertia(fn (Assert $page) => $page
            ->where('integrations.xero.organisations.0.name', 'Older Company')
            ->where('integrations.xero.organisations.1.name', 'Latest Company')
            ->missing('integrations.xero.refresh_token'));

        $selectionUrl = route('app.integrations.xero.select-organisation');
        $this->post($selectionUrl, ['tenant_id' => 'unlisted'])->assertSessionHasErrors('tenant_id');
        $this->actingAs($otherUser)->post($selectionUrl, ['tenant_id' => 'older-tenant'])->assertSessionHas('error');
        $this->assertNull(app(DealerIntegrationSettings::class)->xeroConnection($otherUser->dealer_id));
        $this->actingAs($user)->post($selectionUrl, ['tenant_id' => 'older-tenant'])
            ->assertRedirectToRoute('app.integrations.index')
            ->assertSessionMissing('xero.pending')
            ->assertSessionHas('status', 'Xero connected successfully.');

        $this->assertDatabaseHas('integrations', [
            'dealer_id' => $dealer->id,
            'name' => 'intXeroTenant',
            'value' => 'older-tenant',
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
        $this->post($selectionUrl, ['tenant_id' => 'latest-tenant'])->assertSessionHas('error');
    }

    public function test_xero_connects_a_single_organisation_and_marks_it_when_access_is_removed(): void
    {
        $dealer = Dealer::factory()->create();
        $user = $this->dealerUser($dealer, 'administrator');
        config(['services.xero.client_id' => 'client-id', 'services.xero.client_secret' => 'client-secret']);
        Http::preventStrayRequests();
        Http::fake([
            'https://identity.xero.com/connect/token' => Http::response(['access_token' => 'access-token', 'refresh_token' => 'refresh-token']),
            'https://api.xero.com/connections' => Http::sequence()
                ->push([['id' => 'connection', 'tenantId' => 'tenant', 'tenantName' => 'Dealer Company']])
                ->push([]),
        ]);

        $this->actingAs($user)->withSession(['xero.oauth' => [
            'state' => 'valid-state',
            'dealer_id' => $dealer->id,
            'user_id' => $user->id,
            'expires_at' => now()->addMinutes(5)->getTimestamp(),
        ]])->get(route('app.integrations.xero.callback', ['state' => 'valid-state', 'code' => 'code']))
            ->assertSessionHas('status', 'Xero connected successfully.')
            ->assertSessionMissing('xero.pending');
        $this->assertDatabaseHas('integrations', ['dealer_id' => $dealer->id, 'name' => 'intXeroOrganisationName', 'value' => 'Dealer Company']);

        $this->get(route('app.integrations.index'))->assertInertia(fn (Assert $page) => $page
            ->where('integrations.xero.state', 'attention')
            ->where('integrations.xero.connected', false)
            ->where('integrations.xero.organisation_name', 'Dealer Company'));
        $this->assertNull(app(DealerIntegrationSettings::class)->xeroConnection($dealer->id));
    }

    public function test_xero_disconnect_retains_the_connection_if_xero_cannot_remove_it(): void
    {
        $dealer = Dealer::factory()->create();
        $settings = app(DealerIntegrationSettings::class);
        $settings->connectXero($dealer->id, 'tenant', 'token', 'Dealer Company');
        $this->fakeXero([['id' => 'connection', 'tenantId' => 'tenant']], 503);

        $this->actingAs($this->dealerUser($dealer, 'administrator'))
            ->delete(route('app.integrations.xero.disconnect'))
            ->assertSessionHas('error');

        $this->assertSame('tenant', $settings->xeroConnection($dealer->id)['tenant_id']);
        $this->assertSame('new-refresh-token', $settings->xeroConnection($dealer->id)['refresh_token']);
    }

    public function test_xero_disconnect_can_clear_an_expired_connection(): void
    {
        $dealer = Dealer::factory()->create();
        $settings = app(DealerIntegrationSettings::class);
        $settings->connectXero($dealer->id, 'tenant', 'token', 'Dealer Company');
        config(['services.xero.client_id' => 'client-id', 'services.xero.client_secret' => 'client-secret']);
        Http::preventStrayRequests();
        Http::fake(['https://identity.xero.com/connect/token' => Http::response(['error' => 'invalid_grant'], 400)]);

        $this->actingAs($this->dealerUser($dealer, 'administrator'))
            ->delete(route('app.integrations.xero.disconnect'))
            ->assertSessionHas('status', 'Local Xero connection removed. If H2O still appears in Xero Connected Apps, remove it there too.');

        $this->assertNull($settings->xeroConnection($dealer->id));
        Http::assertSentCount(1);
    }

    public function test_legacy_encrypted_xero_token_can_be_read_and_rotated(): void
    {
        $dealer = Dealer::factory()->create();
        $key = random_bytes(32);
        $iv = random_bytes(12);
        $ciphertext = openssl_encrypt('legacy-refresh-token', 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        $this->setting($dealer, 'intXeroStatus', 'active');
        $this->setting($dealer, 'intXeroTenant', 'tenant');
        $token = $this->setting($dealer, 'intXeroRefreshToken', 'enc:v1:'.base64_encode($iv.$tag.$ciphertext));

        $settings = app(DealerIntegrationSettings::class);
        $this->assertNull($settings->xeroConnection($dealer->id));

        config(['services.xero.legacy_token_encryption_key' => base64_encode($key)]);
        $this->assertSame('legacy-refresh-token', $settings->xeroConnection($dealer->id)['refresh_token']);
        $settings->rotateXeroToken($dealer->id, 'tenant', 'legacy-refresh-token', 'new-token');
        $this->assertStringStartsWith('encrypted:', $token->refresh()->value);
        $this->assertSame('new-token', $settings->xeroConnection($dealer->id)['refresh_token']);
    }

    public function test_xero_callback_rejects_an_invalid_state_without_calling_xero(): void
    {
        config()->set('services.xero.client_id', 'client-id');
        config()->set('services.xero.client_secret', 'client-secret');
        Http::fake();

        $dealer = Dealer::factory()->create();

        $user = $this->dealerUser($dealer, 'administrator');
        $this->actingAs($user)
            ->withSession(['xero.oauth' => [
                'state' => 'expected-state',
                'dealer_id' => $dealer->id,
                'user_id' => $user->id,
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

    private function fakeXero(array $connections, int $deleteStatus = 204): void
    {
        config(['services.xero.client_id' => 'client-id', 'services.xero.client_secret' => 'client-secret']);
        Http::preventStrayRequests();
        Http::fake([
            'https://identity.xero.com/connect/token' => Http::response([
                'access_token' => 'access-token',
                'refresh_token' => 'new-refresh-token',
            ]),
            'https://api.xero.com/connections' => Http::response($connections),
            'https://api.xero.com/connections/*' => Http::response('', $deleteStatus),
        ]);
    }

    private function dealerUser(Dealer $dealer, string $accessLevel): User
    {
        return User::factory()->forDealer($dealer)->create([
            'permissions' => $accessLevel,
            'type' => $accessLevel,
        ]);
    }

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
