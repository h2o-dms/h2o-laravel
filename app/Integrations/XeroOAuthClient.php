<?php

namespace App\Integrations;

use App\Models\Option;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class XeroOAuthClient
{
    private const AUTHORIZE_URL = 'https://login.xero.com/identity/connect/authorize';

    private const TOKEN_URL = 'https://identity.xero.com/connect/token';

    private const CONNECTIONS_URL = 'https://api.xero.com/connections';

    // Accounting API scopes changes on 13 September 2027
    // Update your app to request granular scopes before 13 September 2027. The granular scopes map to the broad scopes as follows:
    // accounting.transactions → accounting.invoices, accounting.payments, accounting.banktransactions, accounting.manualjournals
    // accounting.reports.read → individual report scopes (e.g. accounting.reports.balancesheet.read, accounting.reports.profitandloss.read)

    private const SCOPES = [
        'openid',
        'email',
        'profile',
        'offline_access',
        'accounting.settings',
        'accounting.transactions',
        'accounting.contacts',
        'accounting.journals.read',
        'accounting.reports.read',
        'accounting.attachments',
    ];

    public function configured(): bool
    {
        return filled($this->clientId()) && filled($this->clientSecret());
    }

    public function redirectUri(): string
    {
        return trim((string) config('services.xero.redirect_uri'))
            ?: route('app.integrations.xero.callback');
    }

    public function authorizationUrl(string $state): string
    {
        $this->ensureConfigured();

        return self::AUTHORIZE_URL.'?'.http_build_query([
            'response_type' => 'code',
            'client_id' => $this->clientId(),
            'redirect_uri' => $this->redirectUri(),
            'scope' => implode(' ', self::SCOPES),
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * @return array{tenant_id: string, refresh_token: string}
     */
    public function exchangeAuthorizationCode(string $code): array
    {
        $this->ensureConfigured();

        $token = $this->request()
            ->asForm()
            ->withBasicAuth($this->clientId(), $this->clientSecret())
            ->post(self::TOKEN_URL, [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => $this->redirectUri(),
            ])
            ->throw()
            ->json();

        $accessToken = $token['access_token'] ?? null;
        $refreshToken = $token['refresh_token'] ?? null;

        if (! is_string($accessToken) || ! is_string($refreshToken)) {
            throw new RuntimeException('Xero did not return the required OAuth tokens.');
        }

        $connections = $this->request()
            ->withToken($accessToken)
            ->get(self::CONNECTIONS_URL)
            ->throw()
            ->json();

        if (! is_array($connections) || $connections === []) {
            throw new RuntimeException('Xero did not return an organisation.');
        }

        usort($connections, static function (array $left, array $right): int {
            $leftDate = $left['updatedDateUtc'] ?? $left['createdDateUtc'] ?? '';
            $rightDate = $right['updatedDateUtc'] ?? $right['createdDateUtc'] ?? '';

            return strcmp((string) $rightDate, (string) $leftDate);
        });

        $tenantId = $connections[0]['tenantId'] ?? null;

        if (! is_string($tenantId) || $tenantId === '') {
            throw new RuntimeException('Xero returned an invalid organisation.');
        }

        return [
            'tenant_id' => $tenantId,
            'refresh_token' => $refreshToken,
        ];
    }

    protected function request(): PendingRequest
    {
        return Http::acceptJson()->timeout(20);
    }

    public function refresh(string $refreshToken): array
    {
        $this->ensureConfigured();
        $token = $this->request()->asForm()->withBasicAuth($this->clientId(), $this->clientSecret())
            ->post(self::TOKEN_URL, ['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken])->throw()->json();
        if (! is_string($token['access_token'] ?? null) || ! is_string($token['refresh_token'] ?? null)) {
            throw new RuntimeException('Xero did not return the required OAuth tokens.');
        }

        return $token;
    }

    private function clientId(): string
    {
        return $this->configurationValue('client_id', 'xero client id');
    }

    private function clientSecret(): string
    {
        return $this->configurationValue('client_secret', 'xero client secret');
    }

    private function configurationValue(string $configKey, string $legacyTitle): string
    {
        $configured = trim((string) config("services.xero.{$configKey}"));

        if ($configured !== '') {
            return $configured;
        }

        return trim((string) Option::query()
            ->where('title', $legacyTitle)
            ->value('value'));
    }

    private function ensureConfigured(): void
    {
        if (! $this->configured()) {
            throw new RuntimeException('Xero OAuth credentials are not configured.');
        }
    }
}
