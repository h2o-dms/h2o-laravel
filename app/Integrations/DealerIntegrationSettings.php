<?php

namespace App\Integrations;

use App\Leads\InboundEmail\ImapAccount;
use App\Models\Dealer;
use App\Models\Integration;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
        'organisation' => 'intXeroOrganisationName',
        'refresh_token' => 'intXeroRefreshToken',
    ];

    private const IMAP_KEYS = [
        'status' => 'intImapStatus',
        'host' => 'intImapHost',
        'port' => 'intImapPort',
        'mailbox' => 'intImapMailbox',
        'username' => 'intImapUsername',
        'password' => 'intImapPassword',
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
        $xeroHasToken = filled($this->decryptXeroToken((string) $values->get(self::XERO_KEYS['refresh_token'])));
        $imapHasUsername = filled($values->get(self::IMAP_KEYS['username']));
        $imapHasPassword = filled($values->get(self::IMAP_KEYS['password']));
        $imapEnabled = $values->get(self::IMAP_KEYS['status']) === 'active';
        $accountCodes = collect(XeroAccountCodes::DEFINITIONS)
            ->map(fn (array $definition, string $key): array => [
                'key' => $key,
                'label' => $definition['label'],
                'optional' => $definition['optional'] ?? false,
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
                'state' => $xeroEnabled && $xeroHasTenant && $xeroHasToken
                    ? 'connected'
                    : ($xeroEnabled || $values->get(self::XERO_KEYS['status']) === 'reconnect_required' ? 'attention' : 'inactive'),
                'enabled' => $xeroEnabled,
                'connected' => $xeroEnabled && $xeroHasTenant && $xeroHasToken,
                'tenant_reference' => $xeroHasTenant
                    ? '****'.substr((string) $values->get(self::XERO_KEYS['tenant']), -6)
                    : null,
                'organisation_name' => $values->get(self::XERO_KEYS['organisation']),
                'account_mappings' => $accountCodes
                    ->filter(fn (array $accountCode): bool => filled($accountCode['value']))
                    ->count(),
                'account_codes' => $accountCodes,
                'connect_url' => route('app.integrations.xero.connect'),
                'disconnect_url' => route('app.integrations.xero.disconnect'),
                'update_url' => route('app.integrations.xero.update'),
            ],
            'imap' => [
                'state' => $imapEnabled
                    ? ($imapHasUsername && $imapHasPassword && filled($values->get(self::IMAP_KEYS['host'])) ? 'connected' : 'attention')
                    : 'inactive',
                'enabled' => $imapEnabled,
                'host' => (string) ($values->get(self::IMAP_KEYS['host']) ?? ''),
                'port' => (int) ($values->get(self::IMAP_KEYS['port']) ?: 993),
                'mailbox' => (string) ($values->get(self::IMAP_KEYS['mailbox']) ?: 'INBOX'),
                'username' => (string) ($values->get(self::IMAP_KEYS['username']) ?? ''),
                'has_password' => $imapHasPassword,
                'update_url' => route('app.integrations.imap.update'),
                'test_url' => route('app.integrations.imap.test'),
            ],
        ];
    }

    /**
     * @param  array{status:string,host:string,port:int|string,mailbox:string,username:string,password?:string|null}  $settings
     */
    public function updateImap(int $dealerId, array $settings): void
    {
        DB::transaction(function () use ($dealerId, $settings): void {
            foreach (['status', 'host', 'port', 'mailbox', 'username'] as $key) {
                $this->set($dealerId, self::IMAP_KEYS[$key], trim((string) $settings[$key]));
            }

            if (filled($settings['password'] ?? null)) {
                $this->set($dealerId, self::IMAP_KEYS['password'], $this->encryptSecret((string) $settings['password']));
            }
        });
    }

    public function hasImapPassword(int $dealerId): bool
    {
        return Integration::query()
            ->forDealer($dealerId)
            ->where('name', self::IMAP_KEYS['password'])
            ->whereNotNull('value')
            ->where('value', '<>', '')
            ->exists();
    }

    public function imapAccount(int $dealerId): ?ImapAccount
    {
        $values = Integration::query()
            ->forDealer($dealerId)
            ->whereIn('name', array_values(self::IMAP_KEYS))
            ->pluck('value', 'name');

        if ($values->get(self::IMAP_KEYS['status']) !== 'active') {
            return null;
        }

        $host = trim((string) $values->get(self::IMAP_KEYS['host']));
        $username = trim((string) $values->get(self::IMAP_KEYS['username']));
        $password = $this->decryptSecret((string) $values->get(self::IMAP_KEYS['password']));

        if ($host === '' || $username === '' || $password === null || $password === '') {
            return null;
        }

        return new ImapAccount(
            dealerId: $dealerId,
            host: $host,
            port: (int) ($values->get(self::IMAP_KEYS['port']) ?: 993),
            mailbox: trim((string) ($values->get(self::IMAP_KEYS['mailbox']) ?: 'INBOX')),
            username: $username,
            password: $password,
        );
    }

    /** @return array<int, int> */
    public function configuredImapDealerIds(): array
    {
        return Integration::query()
            ->where('name', self::IMAP_KEYS['status'])
            ->where('value', 'active')
            ->distinct()
            ->orderBy('dealer_id')
            ->pluck('dealer_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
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
                    $this->encryptSecret((string) $settings['password']),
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

        $password = $this->decryptSecret($password);

        if ($password === null) {
            return null;
        }

        return compact('username', 'password');
    }

    public function disconnectXero(int $dealerId): void
    {
        DB::transaction(function () use ($dealerId): void {
            Dealer::query()->whereKey($dealerId)->lockForUpdate()->firstOrFail();
            $this->set($dealerId, self::XERO_KEYS['status'], 'inactive');
            $this->set($dealerId, self::XERO_KEYS['tenant'], null);
            $this->set($dealerId, self::XERO_KEYS['organisation'], null);
            $this->set($dealerId, self::XERO_KEYS['refresh_token'], null);
        });
    }

    public function requireXeroReconnect(int $dealerId): void
    {
        DB::transaction(function () use ($dealerId): void {
            $this->set($dealerId, self::XERO_KEYS['status'], 'reconnect_required');
            $this->set($dealerId, self::XERO_KEYS['refresh_token'], null);
        });
    }

    public function sendmodeKey(int $dealerId): ?string
    {
        return $this->decryptSecret((string) Integration::query()->forDealer($dealerId)->where('name', 'intSendmodeAPIKey')->value('value'));
    }

    public function updateSendmodeKey(int $dealerId, string $key): void
    {
        $this->set($dealerId, 'intSendmodeAPIKey', $this->encryptSecret($key));
    }

    public function updateXeroOrganisationName(int $dealerId, string $name): void
    {
        $this->set($dealerId, self::XERO_KEYS['organisation'], $name);
    }

    /**
     * @param  array<string, string>  $accountCodes
     */
    public function updateXeroAccountCodes(int $dealerId, array $accountCodes): void
    {
        DB::transaction(function () use ($accountCodes, $dealerId): void {
            foreach (XeroAccountCodes::DEFINITIONS as $key => $definition) {
                if (! array_key_exists($key, $accountCodes)) {
                    continue;
                }
                $this->set(
                    $dealerId,
                    $definition['legacy_name'],
                    trim((string) ($accountCodes[$key] ?? '')),
                );
            }
        });
    }

    public function xeroAccountCode(int $dealerId, string $key): ?string
    {
        $definition = XeroAccountCodes::DEFINITIONS[$key] ?? null;

        if ($definition === null) {
            return null;
        }

        $value = Integration::query()
            ->forDealer($dealerId)
            ->where('name', $definition['legacy_name'])
            ->value('value');

        return filled($value) ? trim((string) $value) : null;
    }

    public function connectXero(int $dealerId, string $tenantId, string $refreshToken, ?string $organisationName = null): void
    {
        DB::transaction(function () use ($dealerId, $refreshToken, $tenantId, $organisationName): void {
            Dealer::query()->whereKey($dealerId)->lockForUpdate()->firstOrFail();
            $this->set($dealerId, self::XERO_KEYS['tenant'], $tenantId);
            $this->set($dealerId, self::XERO_KEYS['organisation'], $organisationName);
            $this->set(
                $dealerId,
                self::XERO_KEYS['refresh_token'],
                $this->encryptSecret($refreshToken),
            );
            $this->set($dealerId, self::XERO_KEYS['status'], 'active');
        });
    }

    public function xeroConnection(int $dealerId): ?array
    {
        $values = Integration::query()->forDealer($dealerId)->pluck('value', 'name');
        $token = $this->decryptXeroToken((string) $values->get(self::XERO_KEYS['refresh_token']));
        if ($values->get(self::XERO_KEYS['status']) !== 'active' || ! filled($values->get(self::XERO_KEYS['tenant'])) || ! filled($token)) {
            return null;
        }

        return ['tenant_id' => (string) $values->get(self::XERO_KEYS['tenant']), 'refresh_token' => $token];
    }

    public function rotateXeroToken(int $dealerId, string $tenantId, string $previous, string $next): void
    {
        DB::transaction(function () use ($dealerId, $tenantId, $previous, $next): void {
            Dealer::query()->whereKey($dealerId)->lockForUpdate()->firstOrFail();
            $connection = $this->xeroConnection($dealerId);
            if (! $connection || $connection['tenant_id'] !== $tenantId || ! hash_equals($connection['refresh_token'], $previous)) {
                throw ValidationException::withMessages(['xero' => 'The Xero connection changed during authentication. Try again.']);
            }
            $this->set($dealerId, self::XERO_KEYS['refresh_token'], $this->encryptSecret($next));
        });
    }

    public function syncContactsOnSave(int $dealerId): bool
    {
        return Integration::query()->forDealer($dealerId)->where('name', 'intXeroContactsOnSave')->value('value') !== 'no';
    }

    public function updateContactSync(int $dealerId, bool $enabled): void
    {
        $this->set($dealerId, 'intXeroContactsOnSave', $enabled ? 'yes' : 'no');
    }

    private function set(int $dealerId, string $name, ?string $value): void
    {
        Integration::query()->updateOrCreate(
            ['dealer_id' => $dealerId, 'name' => $name],
            ['value' => $value],
        );
    }

    private function encryptSecret(string $value): string
    {
        return 'encrypted:'.Crypt::encryptString($value);
    }

    private function decryptSecret(string $value): ?string
    {
        if (! str_starts_with($value, 'encrypted:')) {
            return $value;
        }

        try {
            return Crypt::decryptString(substr($value, 10));
        } catch (DecryptException) {
            return null;
        }
    }

    private function decryptXeroToken(string $value): ?string
    {
        if (! str_starts_with($value, 'enc:v1:')) {
            return $this->decryptSecret($value);
        }

        $key = base64_decode((string) config('services.xero.legacy_token_encryption_key'), true);
        $data = base64_decode(substr($value, 7), true);
        if ($key === false || strlen($key) !== 32 || $data === false || strlen($data) <= 28) {
            return null;
        }

        $token = openssl_decrypt(substr($data, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($data, 0, 12), substr($data, 12, 16));

        return $token === false ? null : $token;
    }
}
