<?php

namespace App\Integrations\DocuSign;

use App\Models\DocuSignConnection;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

final class DocuSignClient
{
    public function configured(): bool
    {
        return (bool) (config('services.docusign.client_id') && config('services.docusign.client_secret'));
    }

    public function authBase(): string
    {
        return config('services.docusign.environment', 'demo') === 'production' ? 'https://account.docusign.com' : 'https://account-d.docusign.com';
    }

    public function redirectUri(): string
    {
        return config('services.docusign.redirect_uri') ?: route('app.docusign.callback');
    }

    public function authorizationUrl(string $state): string
    {
        return $this->authBase().'/oauth/auth?'.http_build_query(['response_type' => 'code', 'scope' => 'signature extended', 'client_id' => config('services.docusign.client_id'), 'redirect_uri' => $this->redirectUri(), 'state' => $state]);
    }

    public function connect(int $dealerId, string $code): void
    {
        $token = $this->token(['grant_type' => 'authorization_code', 'code' => $code]);
        $info = Http::timeout(20)->withToken($token['access_token'])->get($this->authBase().'/oauth/userinfo')->throw()->json();
        $accounts = $info['accounts'] ?? [];
        $account = collect($accounts)->firstWhere('is_default', true) ?? ($accounts[0] ?? null);
        if (! $account || ! $this->validBase($account['base_uri'] ?? '')) {
            throw ValidationException::withMessages(['docusign' => 'No usable DocuSign account was returned.']);
        }
        DocuSignConnection::updateOrCreate(['dealer_id' => $dealerId], ['account_id' => $account['account_id'], 'account_name' => $account['account_name'] ?? null, 'base_uri' => $account['base_uri'], 'access_token' => $token['access_token'], 'refresh_token' => $token['refresh_token'], 'expires_at' => now()->addSeconds((int) $token['expires_in'])]);
    }

    private function token(array $data): array
    {
        return Http::timeout(20)->asForm()->withBasicAuth(config('services.docusign.client_id'), config('services.docusign.client_secret'))->post($this->authBase().'/oauth/token', $data)->throw()->json();
    }

    private function validBase(string $base): bool
    {
        $host = parse_url($base, PHP_URL_HOST);

        return parse_url($base, PHP_URL_SCHEME) === 'https' && is_string($host) && ($host === 'docusign.net' || str_ends_with($host, '.docusign.net')) && ! parse_url($base, PHP_URL_USER) && ! parse_url($base, PHP_URL_PORT);
    }

    public function request(DocuSignConnection $connection, string $method, string $path, array $data = []): Response
    {
        abort_unless($this->validBase($connection->base_uri), 422);

        return Cache::lock('docusign-token-'.$connection->dealer_id, 60)->block(5, function () use ($connection, $method, $path, $data) {
            $connection->refresh();
            if ($connection->expires_at->lte(now()->addMinute())) {
                $token = $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $connection->refresh_token]);
                $connection->update(['access_token' => $token['access_token'], 'refresh_token' => $token['refresh_token'] ?? $connection->refresh_token, 'expires_at' => now()->addSeconds((int) $token['expires_in'])]);
            }
            $url = rtrim($connection->base_uri, '/').'/restapi/v2.1/accounts/'.rawurlencode($connection->account_id).'/'.$path;
            $request = Http::timeout(30)->withToken($connection->access_token);

            return ($method === 'GET' ? $request->get($url, $data) : $request->post($url, $data))->throw();
        });
    }
}
