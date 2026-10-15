<?php

namespace App\Integrations;

use App\Models\Contact;
use App\Models\Dealer;
use App\Models\XeroSync;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ImportXeroContacts
{
    public function __construct(private XeroAccountingClient $client) {}

    public function page(int $dealerId, int $page): array
    {
        return Cache::lock('xero-contact-import:'.$dealerId, 180)->block(5, function () use ($dealerId, $page): array {
            $tenant = $this->client->connection($dealerId)['tenant_id'];
            $response = $this->client->send($dealerId, $tenant, 'GET', 'Contacts', [
                'where' => 'ContactStatus=="ACTIVE"', 'order' => 'Name ASC', 'page' => $page, 'pageSize' => 100,
            ]);
            if (! $response->successful() || ! is_array($rows = $response->json('Contacts'))) {
                throw ValidationException::withMessages(['xero' => 'Contacts could not be loaded from Xero. Retry this page.']);
            }

            return DB::transaction(function () use ($dealerId, $tenant, $rows, $page): array {
                Dealer::query()->whereKey($dealerId)->lockForUpdate()->firstOrFail();
                if ($this->client->connection($dealerId)['tenant_id'] !== $tenant) {
                    throw ValidationException::withMessages(['xero' => 'The connected Xero organisation changed.']);
                }
                $contacts = Contact::query()->forDealer($dealerId)->lockForUpdate()->get()->keyBy('id');
                $results = [];
                foreach ($rows as $remote) {
                    $name = $this->text($remote['Name'] ?? '');
                    if (! $name || ! $this->validId($remote['ContactID'] ?? '') || ($remote['ContactStatus'] ?? 'ACTIVE') !== 'ACTIVE') {
                        $results[] = ['name' => $name, 'status' => 'skipped', 'error' => null];

                        continue;
                    }
                    try {
                        $results[] = DB::transaction(function () use ($dealerId, $tenant, $remote, $name, &$contacts): array {
                            $linked = $contacts->filter(fn ($contact) => $this->key($contact->xero_id ?? '') === $this->key($remote['ContactID']));
                            if ($linked->count() > 1) {
                                throw ValidationException::withMessages(['xero' => 'Multiple local contacts have this Xero ID.']);
                            }
                            $contact = $linked->first() ?? $this->match($dealerId, $remote, $contacts);
                            $status = $linked->isNotEmpty() ? 'updated' : ($contact ? 'linked' : 'imported');
                            if ($contact && (! in_array($contact->status, ['active', 'contact'], true) || $contact->merged_into_contact_id)) {
                                throw ValidationException::withMessages(['xero' => 'The matching contact is archived, deleted or merged.']);
                            }
                            $sync = $contact ? XeroSync::query()->forDealer($dealerId)->where('entity_type', 'contact')->where('entity_id', $contact->id)->first() : null;
                            if ($sync && ($sync->tenant_id !== $tenant || in_array($sync->status, ['unknown', 'prepared'], true))) {
                                throw ValidationException::withMessages(['xero' => 'Resolve the existing contact synchronisation before importing.']);
                            }
                            $contact ??= new Contact(['dealer_id' => $dealerId, 'status' => 'active', 'created_date' => now('UTC'), 'gdpr' => [], 'comms' => [], 'custom' => []]);
                            $contact->fill($this->data($remote))->save();
                            // Record the imported version so an unchanged save does not immediately send it back.
                            XeroSync::query()->updateOrCreate(['dealer_id' => $dealerId, 'entity_type' => 'contact', 'entity_id' => $contact->id], [
                                'tenant_id' => $tenant, 'endpoint' => 'Contacts', 'payload' => SyncXeroContact::payload($contact),
                                'request_key' => (string) Str::uuid(), 'status' => 'synced', 'remote_id' => $contact->xero_id,
                                'remote_number' => $name, 'error' => null, 'first_sent_at' => null, 'checked_at' => now('UTC'),
                            ]);

                            $contacts->put($contact->id, $contact);

                            return ['id' => $contact->id, 'name' => $name, 'status' => $status, 'error' => null];
                        }, 3);
                    } catch (ValidationException $exception) {
                        $results[] = ['name' => $name, 'status' => 'failed', 'error' => collect($exception->errors())->flatten()->implode(' ')];
                    }
                }

                return ['results' => $results, 'page' => $page, 'has_more' => count($rows) === 100];
            }, 3);
        });
    }

    private function match(int $dealerId, array $remote, Collection $contacts): ?Contact
    {
        $number = trim((string) ($remote['ContactNumber'] ?? ''));
        $contact = null;
        if (str_starts_with($number, 'H2O-CONTACT-') || str_starts_with($number, 'CINCH-')) {
            if (! preg_match('/^(?:H2O-CONTACT-(\d+)|CINCH-'.preg_quote((string) $dealerId, '/').'-(\d+))$/', $number, $match)) {
                throw ValidationException::withMessages(['xero' => 'The contact number belongs to another dealer or is invalid.']);
            }
            $contact = $contacts->firstWhere('id', (int) ($match[2] ?? $match[1]));
            if (! $contact) {
                throw ValidationException::withMessages(['xero' => 'The contact number points to a missing local contact.']);
            }
        } else {
            $email = $this->key($remote['EmailAddress'] ?? '');
            $name = $this->key($remote['Name']);
            $byEmail = $email ? $contacts->filter(fn ($row) => $this->key($row->email ?? '') === $email) : collect();
            $byName = $contacts->filter(fn ($row) => $this->key(trim((string) $row->name) ?: trim($row->first_name.' '.$row->last_name)) === $name);
            if ($byEmail->isNotEmpty()) {
                if ($byEmail->count() !== 1 || ! $byName->contains('id', $byEmail->first()->id)) {
                    throw ValidationException::withMessages(['xero' => 'The email matches local contacts but the identity is ambiguous.']);
                }
                $contact = $byEmail->first();
            } elseif ($byName->isNotEmpty()) {
                throw ValidationException::withMessages(['xero' => 'A local contact has this name. Review its Xero link first.']);
            }
        }
        if ($contact && $this->validId($contact->xero_id ?? '') && $this->key($contact->xero_id) !== $this->key($remote['ContactID'])) {
            throw ValidationException::withMessages(['xero' => 'The matching contact has a different Xero ID.']);
        }

        return $contact;
    }

    private function data(array $remote): array
    {
        $name = $this->text($remote['Name']);
        $first = $this->text($remote['FirstName'] ?? '');
        $last = $this->text($remote['LastName'] ?? '');
        if ($first === '' && $last === '') {
            [$first, $last] = array_pad(preg_split('/\s+/u', $name, 2), 2, '');
        }
        $address = collect($remote['Addresses'] ?? [])->firstWhere('AddressType', 'STREET') ?? ($remote['Addresses'][0] ?? []);
        $phones = collect($remote['Phones'] ?? []);
        $phone = fn (string $type): string => $this->text(($phones->firstWhere('PhoneType', $type)['PhoneAreaCode'] ?? '').($phones->firstWhere('PhoneType', $type)['PhoneNumber'] ?? ''));

        return [
            'xero_id' => $remote['ContactID'], 'name' => mb_substr($name, 0, 100), 'first_name' => $first, 'last_name' => $last,
            'kind' => $this->key($name) === $this->key($first.' '.$last) ? 'person' : 'company',
            'email' => $this->text($remote['EmailAddress'] ?? ''), 'phone_number' => $phone('DEFAULT'), 'mobile' => $phone('MOBILE'),
            'type' => ($remote['IsSupplier'] ?? false) ? (($remote['IsCustomer'] ?? false) ? 'both' : 'supplier') : 'customer',
            'address' => collect(['address line 1' => 'AddressLine1', 'address line 2' => 'AddressLine2', 'town' => 'City', 'county' => 'Region', 'postcode' => 'PostalCode', 'country' => 'Country'])
                ->map(fn ($key) => $this->text($address[$key] ?? ''))->all(),
        ];
    }

    private function text(mixed $value): string
    {
        return mb_substr(trim(strip_tags((string) $value)), 0, 255);
    }

    private function key(string $value): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($value)) ?? '');
    }

    private function validId(string $value): bool
    {
        return Str::isUuid($value) && $value !== '00000000-0000-0000-0000-000000000000';
    }
}
