<?php

namespace App\Integrations;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class XeroAccountingClient
{
    public function __construct(private DealerIntegrationSettings $settings, private XeroOAuthClient $oauth) {}

    public function connection(int $dealerId): array
    {
        $connection = $this->settings->xeroConnection($dealerId);
        if (! $connection) {
            throw ValidationException::withMessages(['xero' => 'Connect this dealer to Xero in Integrations first.']);
        }

        return $connection;
    }

    public function authenticate(int $dealerId, string $tenant): string
    {
        return Cache::lock('xero-oauth:'.$dealerId, 60)->block(5, function () use ($dealerId, $tenant): string {
            $connection = $this->connection($dealerId);
            if ($connection['tenant_id'] !== $tenant) {
                throw ValidationException::withMessages(['xero' => 'The Xero organisation changed. Verify the original organisation before continuing.']);
            }
            $cacheKey = 'xero-access:'.$dealerId.':'.hash('sha256', $connection['tenant_id'].'|'.$connection['refresh_token']);
            if ($cached = Cache::get($cacheKey)) {
                return $cached;
            }
            if (! $this->oauth->configured()) {
                throw ValidationException::withMessages(['xero' => 'Xero OAuth credentials are not configured.']);
            }
            try {
                $tokens = $this->oauth->refresh($connection['refresh_token']);
            } catch (ConnectionException|RequestException $exception) {
                throw ValidationException::withMessages(['xero' => 'Xero authentication failed. Reconnect or retry before sending.']);
            }
            // Persist the rotated refresh token before any accounting request.
            $this->settings->rotateXeroToken($dealerId, $tenant, $connection['refresh_token'], $tokens['refresh_token']);
            $cacheKey = 'xero-access:'.$dealerId.':'.hash('sha256', $tenant.'|'.$tokens['refresh_token']);
            Cache::put($cacheKey, $tokens['access_token'], now()->addSeconds(max(1, min(1500, (int) ($tokens['expires_in'] ?? 1800) - 60))));

            return $tokens['access_token'];
        });
    }

    public function send(int $dealerId, string $tenant, string $method, string $endpoint, array $data = [], ?string $key = null, ?string $token = null)
    {
        $token ??= $this->authenticate($dealerId, $tenant);
        if ($this->connection($dealerId)['tenant_id'] !== $tenant) {
            throw ValidationException::withMessages(['xero' => 'The Xero organisation changed before this request. Verify the original organisation.']);
        }
        $request = Http::acceptJson()->withToken($token)->withHeaders(['xero-tenant-id' => $tenant])->connectTimeout(10)->timeout(25);
        if ($key) {
            $request = $request->withHeaders(['Idempotency-Key' => $key]);
        }

        return $method === 'GET' ? $request->get('https://api.xero.com/api.xro/2.0/'.$endpoint, $data)
            : $request->post('https://api.xero.com/api.xro/2.0/'.$endpoint, $data);
    }

    public function tracking(int $dealerId): array
    {
        $tenant = $this->connection($dealerId)['tenant_id'];
        try {
            $rows = $this->send($dealerId, $tenant, 'GET', 'TrackingCategories')->throw()->json('TrackingCategories') ?? [];
        } catch (ConnectionException|RequestException $exception) {
            throw ValidationException::withMessages(['xero' => 'Xero tracking categories could not be loaded.']);
        }

        return collect($rows)->where('Status', 'ACTIVE')->map(fn ($row) => [
            'id' => $row['TrackingCategoryID'], 'name' => $row['Name'],
            'options' => collect($row['Options'] ?? [])->where('Status', 'ACTIVE')->map(fn ($option) => [
                'id' => $option['TrackingOptionID'], 'name' => $option['Name'],
            ])->values()->all(),
        ])->filter(fn ($row) => count($row['options']))->values()->all();
    }

    public function pdf(int $dealerId, string $tenant, string $endpoint, string $id): string
    {
        if (! in_array($endpoint, ['Invoices', 'CreditNotes'], true) || ! Str::isUuid($id)) {
            throw ValidationException::withMessages(['xero' => 'This Xero record has no downloadable PDF.']);
        }
        $token = $this->authenticate($dealerId, $tenant);
        if ($this->connection($dealerId)['tenant_id'] !== $tenant) {
            throw ValidationException::withMessages(['xero' => 'Reconnect the original Xero organisation before downloading.']);
        }
        try {
            $response = Http::withToken($token)->withHeaders(['Accept' => 'application/pdf', 'xero-tenant-id' => $tenant])
                ->connectTimeout(10)->timeout(25)->get('https://api.xero.com/api.xro/2.0/'.$endpoint.'/'.$id)->throw();
        } catch (ConnectionException|RequestException $exception) {
            throw ValidationException::withMessages(['xero' => 'The original Xero PDF could not be downloaded.']);
        }
        if (! str_starts_with($response->body(), '%PDF-')) {
            throw ValidationException::withMessages(['xero' => 'Xero did not return a PDF document.']);
        }

        return $response->body();
    }

    public function catalogue(int $dealerId): array
    {
        $tenant = $this->connection($dealerId)['tenant_id'];
        try {
            $accounts = $this->send($dealerId, $tenant, 'GET', 'Accounts')->throw()->json('Accounts') ?? [];
            $rates = $this->send($dealerId, $tenant, 'GET', 'TaxRates')->throw()->json('TaxRates') ?? [];
        } catch (ConnectionException|RequestException $exception) {
            throw ValidationException::withMessages(['xero' => 'Xero accounts and VAT rates could not be loaded. Reconnect or retry.']);
        }

        return ['accounts' => array_values(array_filter($accounts, fn ($row) => ($row['Status'] ?? '') === 'ACTIVE')),
            'rates' => array_values(array_filter($rates, fn ($row) => ($row['Status'] ?? '') === 'ACTIVE'))];
    }
}
