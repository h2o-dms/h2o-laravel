<?php

namespace App\Integrations;

use App\Models\Integration;
use Illuminate\Contracts\Encryption\DecryptException;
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
        $accountCodes = collect(XeroAccountCodes::DEFINITIONS)
            ->map(fn (array $definition, string $key): array => [
                'key' => $key,
                'label' => $definition['label'],
                'value' => (string) ($values->get($definition['legacy_name']) ?? ''),
            ])
            ->values();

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
                'account_mappings' => $accountCodes
                    ->filter(fn (array $accountCode): bool => filled($accountCode['value']))
                    ->count(),
                'account_codes' => $accountCodes,
                'connect_url' => route('app.integrations.xero.connect'),
                'disconnect_url' => route('app.integrations.xero.disconnect'),
                'update_url' => route('app.integrations.xero.update'),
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

    public function motorcheckAvailable(int $dealerId): bool
    {
        $values = Integration::query()
            ->forDealer($dealerId)
            ->whereIn('name', array_values(self::MOTORCHECK_KEYS))
            ->pluck('value', 'name');

        return $values->get(self::MOTORCHECK_KEYS['status']) === 'active'
            && filled($values->get(self::MOTORCHECK_KEYS['username']))
            && filled($values->get(self::MOTORCHECK_KEYS['password']));
    }

    /** @return array{username:string,password:string}|null */
    public function motorcheckCredentials(int $dealerId): ?array
    {
        $values = Integration::query()
            ->forDealer($dealerId)
            ->whereIn('name', array_values(self::MOTORCHECK_KEYS))
            ->pluck('value', 'name');

        if ($values->get(self::MOTORCHECK_KEYS['status']) !== 'active') {
            return null;
        }

        $username = trim((string) $values->get(self::MOTORCHECK_KEYS['username']));
        $password = (string) $values->get(self::MOTORCHECK_KEYS['password']);

        if ($username === '' || $password === '') {
            return null;
        }

        if (str_starts_with($password, 'encrypted:')) {
            try {
                $password = Crypt::decryptString(substr($password, 10));
            } catch (DecryptException) {
                return null;
            }
        }

        return compact('username', 'password');
    }

    public function disconnectXero(int $dealerId): void
    {
        DB::transaction(function () use ($dealerId): void {
            $this->set($dealerId, self::XERO_KEYS['status'], 'inactive');
            $this->set($dealerId, self::XERO_KEYS['tenant'], null);
            $this->set($dealerId, self::XERO_KEYS['refresh_token'], null);
        });
    }

    /**
     * @param  array<string, string>  $accountCodes
     */
    public function updateXeroAccountCodes(int $dealerId, array $accountCodes): void
    {
        DB::transaction(function () use ($accountCodes, $dealerId): void {
            foreach (XeroAccountCodes::DEFINITIONS as $key => $definition) {
                $this->set(
                    $dealerId,
                    $definition['legacy_name'],
                    trim((string) ($accountCodes[$key] ?? '')),
                );
            }
        });
    }

    public function connectXero(int $dealerId, string $tenantId, string $refreshToken): void
    {
        DB::transaction(function () use ($dealerId, $refreshToken, $tenantId): void {
            $this->set($dealerId, self::XERO_KEYS['tenant'], $tenantId);
            $this->set(
                $dealerId,
                self::XERO_KEYS['refresh_token'],
                'encrypted:'.Crypt::encryptString($refreshToken),
            );
            $this->set($dealerId, self::XERO_KEYS['status'], 'active');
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
