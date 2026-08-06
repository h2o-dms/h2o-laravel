<?php

namespace App\Integrations;

use App\Models\Integration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class DealerIntegrationSettings
{
    private const MOTORCHECK_KEYS = [
        'status' => 'intMCStatus',
        'username' => 'intMCUsername',
        'password' => 'intMCPassword',
    ];

    private const XERO_KEYS = [
        'status' => 'intXeroStatus',
        'tenant' => 'intXeroTenant',
        'refresh_token' => 'intXeroRefreshToken',
    ];

    /**
     * @return array<string, mixed>
     */
    public function forDealer(int $dealerId): array
    {
        $values = Integration::query()
            ->forDealer($dealerId)
            ->pluck('value', 'name');

        $motorcheckEnabled = $values->get(self::MOTORCHECK_KEYS['status']) === 'active';
        $motorcheckHasUsername = filled($values->get(self::MOTORCHECK_KEYS['username']));
        $motorcheckHasPassword = filled($values->get(self::MOTORCHECK_KEYS['password']));
        $xeroEnabled = $values->get(self::XERO_KEYS['status']) === 'active';
        $xeroHasTenant = filled($values->get(self::XERO_KEYS['tenant']));
        $xeroHasToken = filled($values->get(self::XERO_KEYS['refresh_token']));
        $mailDriver = (string) config('mail.default', 'log');
        $mailFrom = (string) config('mail.from.address', '');
        $partsEndpoint = trim((string) config('services.parts_catalogue.endpoint', ''));

        return [
            'motorcheck' => [
                'state' => $motorcheckEnabled
                    ? ($motorcheckHasUsername && $motorcheckHasPassword ? 'connected' : 'attention')
                    : 'inactive',
                'enabled' => $motorcheckEnabled,
                'username' => (string) ($values->get(self::MOTORCHECK_KEYS['username']) ?? ''),
                'has_password' => $motorcheckHasPassword,
                'update_url' => route('app.integrations.motorcheck.update'),
            ],
            'xero' => [
                'state' => $xeroEnabled
                    ? ($xeroHasTenant && $xeroHasToken ? 'connected' : 'attention')
                    : 'inactive',
                'enabled' => $xeroEnabled,
                'connected' => $xeroEnabled && $xeroHasTenant && $xeroHasToken,
                'tenant_reference' => $xeroHasTenant
                    ? '****'.substr((string) $values->get(self::XERO_KEYS['tenant']), -6)
                    : null,
                'account_mappings' => $values->keys()
                    ->filter(fn (string $name): bool => str_starts_with($name, 'intXero')
                        && str_ends_with($name, 'Code')
                        && filled($values->get($name)))
                    ->count(),
                'disconnect_url' => route('app.integrations.xero.disconnect'),
            ],
            'email' => [
                'state' => in_array($mailDriver, ['array', 'log'], true) ? 'development' : 'connected',
                'driver' => $mailDriver,
                'from_address' => $mailFrom,
            ],
            'parts' => [
                'state' => $partsEndpoint === '' ? 'pending' : 'connected',
                'endpoint_host' => $partsEndpoint === ''
                    ? null
                    : (parse_url($partsEndpoint, PHP_URL_HOST) ?: $partsEndpoint),
            ],
        ];
    }

    /**
     * @param  array{status: string, username: string, password?: string|null}  $settings
     */
    public function updateMotorcheck(int $dealerId, array $settings): void
    {
        DB::transaction(function () use ($dealerId, $settings): void {
            $this->set($dealerId, self::MOTORCHECK_KEYS['status'], $settings['status']);
            $this->set($dealerId, self::MOTORCHECK_KEYS['username'], trim((string) ($settings['username'] ?? '')));

            if (filled($settings['password'] ?? null)) {
                $this->set(
                    $dealerId,
                    self::MOTORCHECK_KEYS['password'],
                    'encrypted:'.Crypt::encryptString((string) $settings['password']),
                );
            }
        });
    }

    public function hasMotorcheckPassword(int $dealerId): bool
    {
        return Integration::query()
            ->forDealer($dealerId)
            ->where('name', self::MOTORCHECK_KEYS['password'])
            ->whereNotNull('value')
            ->where('value', '<>', '')
            ->exists();
    }

    public function disconnectXero(int $dealerId): void
    {
        DB::transaction(function () use ($dealerId): void {
            $this->set($dealerId, self::XERO_KEYS['status'], 'inactive');
            $this->set($dealerId, self::XERO_KEYS['tenant'], null);
            $this->set($dealerId, self::XERO_KEYS['refresh_token'], null);
        });
    }

    private function set(int $dealerId, string $name, ?string $value): void
    {
        Integration::query()->updateOrCreate(
            ['dealer_id' => $dealerId, 'name' => $name],
            ['value' => $value],
        );
    }
}
