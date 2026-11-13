<?php

namespace App\Integrations;

use App\Contacts\ContactData;
use App\Models\Contact;
use App\Models\Dealer;
use App\Models\XeroSync;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class SyncXeroContact
{
    public function __construct(private XeroAccountingClient $client) {}

    public function send(Contact $contact, int $actorId, ?string $expectedTenant = null): XeroSync
    {
        return Cache::lock('xero-contact:'.$contact->dealer_id.':'.$contact->id, 180)->block(5, function () use ($contact, $actorId, $expectedTenant): XeroSync {
            $contact = Contact::query()->forDealer($contact->dealer_id)->whereIn('status', ['active', 'contact'])->findOrFail($contact->id);
            $tenant = $this->client->connection($contact->dealer_id)['tenant_id'];
            if ($expectedTenant !== null && $tenant !== $expectedTenant) {
                throw ValidationException::withMessages(['xero' => 'The dealer’s Xero connection changed. Reconnect the original organisation before sending.']);
            }
            $sync = XeroSync::query()->forDealer($contact->dealer_id)->where('entity_type', 'contact')->where('entity_id', $contact->id)->first();
            if ($sync && $sync->tenant_id !== $tenant) {
                throw ValidationException::withMessages(['xero' => 'Reconnect the original Xero organisation before synchronising this contact.']);
            }
            if ($sync?->status === 'unknown' && $sync->first_sent_at?->lte(now()->subMinutes(5))) {
                throw ValidationException::withMessages(['xero' => 'Verify and link the uncertain contact in Xero before sending again.']);
            }
            if (! $sync || in_array($sync->status, ['failed', 'synced'], true)) {
                $payload = self::payload($contact);
                if ($sync?->status === 'synced' && $sync->remote_id === $contact->xero_id
                    && array_diff_key($sync->payload['Contacts'][0], array_flip(['ContactID', 'ContactNumber']))
                        === array_diff_key($payload['Contacts'][0], array_flip(['ContactID', 'ContactNumber']))) {
                    return $sync;
                }
                $sync = XeroSync::query()->updateOrCreate(['dealer_id' => $contact->dealer_id, 'entity_type' => 'contact', 'entity_id' => $contact->id],
                    ['tenant_id' => $tenant, 'endpoint' => 'Contacts', 'payload' => $payload, 'request_key' => (string) Str::uuid(),
                        'status' => 'prepared', 'first_sent_at' => null, 'error' => null]);
            }
            $token = $this->client->authenticate($contact->dealer_id, $tenant);
            $attempt = $sync->attempts()->create(['user_id' => $actorId, 'status' => 'unknown']);
            $sync->update(['status' => 'unknown', 'first_sent_at' => $sync->first_sent_at ?? now('UTC')]);
            try {
                $response = $this->client->send($contact->dealer_id, $tenant, 'POST', 'Contacts', $sync->payload, $sync->request_key, $token);
                $remote = $response->json('Contacts.0');
                $errors = $remote['ValidationErrors'] ?? $response->json('Elements.0.ValidationErrors') ?? [];
                if ($response->status() === 400 || ($response->successful() && (($remote['HasErrors'] ?? false) || $errors))) {
                    $message = mb_substr(collect($errors)->pluck('Message')->implode(' ') ?: 'Xero rejected this contact.', 0, 1500);
                    $sync->update(['status' => 'failed', 'error' => $message]);
                    $attempt->update(['status' => 'failed', 'http_status' => $response->status(), 'message' => $message]);

                    return $sync->refresh();
                }
                $expected = $sync->payload['Contacts'][0];
                if (! $response->successful() || ! Str::isUuid($remote['ContactID'] ?? '') || ($remote['Name'] ?? '') !== $expected['Name']
                    || (isset($expected['ContactID']) && $expected['ContactID'] !== $remote['ContactID'])
                    || (isset($expected['ContactNumber']) && ($remote['ContactNumber'] ?? '') !== $expected['ContactNumber'])) {
                    throw new \RuntimeException('The returned Xero contact does not match the saved request.');
                }
                DB::transaction(function () use ($contact, $sync, $remote): void {
                    Dealer::query()->whereKey($contact->dealer_id)->lockForUpdate()->firstOrFail();
                    if ($this->client->connection($contact->dealer_id)['tenant_id'] !== $sync->tenant_id) {
                        throw new \RuntimeException('Xero organisation changed.');
                    }
                    $current = Contact::query()->forDealer($contact->dealer_id)->lockForUpdate()->findOrFail($contact->id);
                    if (! in_array($current->status, ['active', 'contact'], true) || ($current->xero_id !== $contact->xero_id)) {
                        throw new \RuntimeException('The local contact changed during synchronisation.');
                    }
                    $current->update(['xero_id' => $remote['ContactID']]);
                    $sync->update(['status' => 'synced', 'remote_id' => $remote['ContactID'], 'remote_number' => $remote['Name'], 'error' => null, 'checked_at' => now('UTC')]);
                });
                $attempt->update(['status' => 'synced', 'http_status' => $response->status()]);
            } catch (Throwable $exception) {
                $message = 'Xero did not confirm this contact. Retry within five minutes with the saved request, or find and link it in Xero.';
                $sync->update(['error' => $message]);
                $attempt->update(['status' => 'unknown', 'message' => $message]);
            }

            return $sync->refresh();
        });
    }

    public static function payload(Contact $contact): array
    {
        $data = ContactData::forShow($contact);
        $record = ['Name' => mb_substr($data['display_name'], 0, 255), 'FirstName' => $contact->first_name ?? '',
            'LastName' => $contact->last_name ?? '', 'EmailAddress' => $contact->email ?? '',
            'Addresses' => [['AddressType' => 'POBOX', 'AddressLine1' => $data['address']['line_1'], 'AddressLine2' => $data['address']['line_2'],
                'City' => $data['address']['town'], 'Region' => $data['address']['county'], 'PostalCode' => $data['address']['postcode'], 'Country' => $data['address']['country']]],
            'Phones' => [['PhoneType' => 'DEFAULT', 'PhoneNumber' => $contact->phone_number ?? ''], ['PhoneType' => 'MOBILE', 'PhoneNumber' => $contact->mobile ?? '']]];
        if (Str::isUuid($contact->xero_id ?? '') && $contact->xero_id !== '00000000-0000-0000-0000-000000000000') {
            $record['ContactID'] = $contact->xero_id;
        } else {
            $record['ContactNumber'] = 'H2O-'.$contact->dealer_id.'-'.$contact->id;
        }

        return ['Contacts' => [$record]];
    }

    public function afterSave(Contact $contact, int $actorId): ?string
    {
        $settings = app(DealerIntegrationSettings::class);
        if (! $settings->xeroConnection($contact->dealer_id) || ! $settings->syncContactsOnSave($contact->dealer_id)) {
            return null;
        }
        try {
            $sync = $this->send($contact, $actorId);

            return $sync->status === 'synced' ? null : $sync->error;
        } catch (Throwable $exception) {
            return $exception instanceof ValidationException ? collect($exception->errors())->flatten()->implode(' ') : 'Contact saved; Xero synchronisation is pending. Open Xero export history to retry.';
        }
    }
}
