<?php

namespace App\Integrations;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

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
        return Cache::lock('xero-oauth:'.$dealerId, 90)->block(5, fn (): string => $this->accessToken($dealerId, $tenant));
    }

    public function verifyConnection(int $dealerId): ?string
    {
        if (! $this->settings->xeroConnection($dealerId) || ! $this->oauth->configured()) {
            return null;
        }

        try {
            return Cache::lock('xero-oauth:'.$dealerId, 90)->block(5, function () use ($dealerId): ?string {
                $tenant = $this->settings->xeroConnection($dealerId)['tenant_id'] ?? null;
                if ($tenant === null) {
                    return null;
                }
                $token = $this->accessToken($dealerId, $tenant);
                $organisation = collect($this->oauth->connections($token))->firstWhere('tenant_id', $tenant);
                if ($organisation === null) {
                    $this->settings->requireXeroReconnect($dealerId);

                    return 'The Xero connection was removed. Reconnect Xero to restore access.';
                }

                $this->settings->updateXeroOrganisationName($dealerId, $organisation['name']);

                return null;
            });
        } catch (ValidationException $exception) {
            return $exception->getMessage();
        } catch (ConnectionException|RequestException|LockTimeoutException|RuntimeException) {
            return 'Could not verify the Xero connection. Try again.';
        }
    }

    public function disconnect(int $dealerId): bool
    {
        return Cache::lock('xero-oauth:'.$dealerId, 90)->block(5, function () use ($dealerId): bool {
            $tenant = $this->settings->xeroConnection($dealerId)['tenant_id'] ?? null;
            if ($tenant === null || ! $this->oauth->configured()) {
                $this->settings->disconnectXero($dealerId);

                return false;
            }

            try {
                $token = $this->accessToken($dealerId, $tenant);
            } catch (ValidationException $exception) {
                if ($this->settings->xeroConnection($dealerId) !== null) {
                    throw $exception;
                }
                $this->settings->disconnectXero($dealerId);

                return false;
            }

            $organisation = collect($this->oauth->connections($token))->firstWhere('tenant_id', $tenant);
            if ($organisation !== null) {
                $this->oauth->deleteConnection($token, $organisation['id']);
            }
            $this->settings->disconnectXero($dealerId);

            return true;
        });
    }

    private function accessToken(int $dealerId, string $tenant): string
    {
        $connection = $this->connection($dealerId);
        if ($connection['tenant_id'] !== $tenant) {
            throw ValidationException::withMessages(['xero' => 'The Xero organisation changed. Verify the original organisation before continuing.']);
        }
        $cacheKey = 'xero-access:'.$dealerId.':'.hash('sha256', $tenant.'|'.$connection['refresh_token']);
        if ($cached = Cache::get($cacheKey)) {
            return $cached;
        }
        if (! $this->oauth->configured()) {
            throw ValidationException::withMessages(['xero' => 'Xero OAuth credentials are not configured.']);
        }
        try {
            $tokens = $this->oauth->refresh($connection['refresh_token']);
        } catch (ConnectionException|RequestException $exception) {
            if ($exception instanceof RequestException && $exception->response->status() === 400 && $exception->response->json('error') === 'invalid_grant') {
                $this->settings->requireXeroReconnect($dealerId);

                throw ValidationException::withMessages(['xero' => 'Xero authorization expired. Reconnect Xero in Integrations.']);
            }
            throw ValidationException::withMessages(['xero' => 'Xero authentication failed. Reconnect or retry before sending.']);
        }

        $this->settings->rotateXeroToken($dealerId, $tenant, $connection['refresh_token'], $tokens['refresh_token']);
        $cacheKey = 'xero-access:'.$dealerId.':'.hash('sha256', $tenant.'|'.$tokens['refresh_token']);
        Cache::put($cacheKey, $tokens['access_token'], now()->addSeconds(max(1, min(1500, (int) ($tokens['expires_in'] ?? 1800) - 60))));

        return $tokens['access_token'];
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

    public function attachSupplierPdf(int $dealerId, string $tenant, string $endpoint, string $remoteId, string $filename, string $pdf, ?string $token = null): void
    {
        if (! in_array($endpoint, ['Invoices', 'CreditNotes', 'BankTransactions'], true) || ! Str::isUuid($remoteId)) {
            throw ValidationException::withMessages(['xero' => 'This Xero record cannot receive a supplier PDF.']);
        }
        $token ??= $this->authenticate($dealerId, $tenant);
        if ($this->connection($dealerId)['tenant_id'] !== $tenant) {
            throw ValidationException::withMessages(['xero' => 'Reconnect the original Xero organisation before uploading the PDF.']);
        }
        Http::acceptJson()->withToken($token)->withHeaders(['xero-tenant-id' => $tenant])
            ->connectTimeout(10)->timeout(30)->withBody($pdf, 'application/pdf')
            ->put("https://api.xero.com/api.xro/2.0/{$endpoint}/{$remoteId}/Attachments/{$filename}")->throw();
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

    public function accounts(int $dealerId, string $tenant): array
    {
        try {
            return $this->send($dealerId, $tenant, 'GET', 'Accounts')->throw()->json('Accounts') ?? [];
        } catch (ConnectionException|RequestException) {
            throw ValidationException::withMessages(['xero' => 'Xero accounts could not be loaded. Reconnect or retry.']);
        }
    }

    public function catalogue(int $dealerId): array
    {
        $tenant = $this->connection($dealerId)['tenant_id'];
        try {
            $accounts = $this->accounts($dealerId, $tenant);
            $rates = $this->send($dealerId, $tenant, 'GET', 'TaxRates')->throw()->json('TaxRates') ?? [];
        } catch (ConnectionException|RequestException $exception) {
            throw ValidationException::withMessages(['xero' => 'Xero accounts and VAT rates could not be loaded. Reconnect or retry.']);
        }

        return ['tenant' => $tenant, 'accounts' => array_values(array_filter($accounts, fn ($row) => ($row['Status'] ?? '') === 'ACTIVE')),
            'rates' => array_values(array_filter($rates, fn ($row) => ($row['Status'] ?? '') === 'ACTIVE'))];
    }
}
