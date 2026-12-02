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

    private const SCOPES = [
        'offline_access',
        'accounting.settings.read',
        'accounting.invoices',
        'accounting.banktransactions',
        'accounting.contacts',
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
     * @return array{organisations: list<array{id: string, name: string}>, refresh_token: string}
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

        if (! is_string($accessToken) || $accessToken === '' || ! is_string($refreshToken) || $refreshToken === '') {
            throw new RuntimeException('Xero did not return the required OAuth tokens.');
        }

        $organisations = array_map(fn (array $connection): array => [
            'id' => $connection['tenant_id'],
            'name' => $connection['name'],
        ], $this->connections($accessToken));
        if ($organisations === []) {
            throw new RuntimeException('Xero did not return an organisation.');
        }

        return ['organisations' => $organisations, 'refresh_token' => $refreshToken];
    }

    /**
     * @return list<array{id: string, tenant_id: string, name: string}>
     */
    public function connections(string $accessToken): array
    {
        $rows = $this->request()->withToken($accessToken)->get(self::CONNECTIONS_URL)->throw()->json();
        if (! is_array($rows) || ! array_is_list($rows)) {
            throw new RuntimeException('Xero returned an invalid list of connections.');
        }

        $connections = [];
        foreach ($rows as $row) {
            if (($row['tenantType'] ?? 'ORGANISATION') !== 'ORGANISATION') {
                continue;
            }
            if (! is_string($row['id'] ?? null) || $row['id'] === '' || ! is_string($row['tenantId'] ?? null) || $row['tenantId'] === '') {
                throw new RuntimeException('Xero returned an invalid organisation.');
            }
            $connections[$row['tenantId']] = [
                'id' => $row['id'],
                'tenant_id' => $row['tenantId'],
                'name' => (is_string($row['tenantName'] ?? null) ? trim($row['tenantName']) : '') ?: $row['tenantId'],
            ];
        }

        return array_values($connections);
    }

    public function deleteConnection(string $accessToken, string $connectionId): void
    {
        $response = $this->request()->withToken($accessToken)
            ->delete(self::CONNECTIONS_URL.'/'.rawurlencode($connectionId));
        if ($response->status() !== 404) {
            $response->throw();
        }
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
