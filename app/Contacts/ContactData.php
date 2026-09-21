<?php

namespace App\Contacts;

use App\Models\Contact;

class ContactData
{
    /** @param array<string, string|null> $customFields */
    public static function forIndex(Contact $contact, array $customFields = []): array
    {
        return [
            'id' => $contact->getKey(),
            'display_name' => self::displayName($contact),
            'kind' => self::kind($contact),
            'first_name' => $contact->first_name,
            'last_name' => $contact->last_name,
            'type' => $contact->type,
            'status' => $contact->status,
            'email' => $contact->email,
            'alt_email' => $contact->alt_email,
            'phone' => $contact->mobile ?: $contact->phone_number,
            'phone_number' => $contact->phone_number,
            'mobile' => $contact->mobile,
            'address_text' => implode(', ', array_filter(self::address($contact))),
            'location' => self::location($contact),
            'county' => self::address($contact)['county'] ?: null,
            'created_at' => $contact->created_date?->toIso8601String(),
            'custom_fields' => $customFields,
            'url' => route('app.contacts.show', $contact->getKey()),
        ];
    }

    public static function forShow(Contact $contact): array
    {
        return [
            ...self::forIndex($contact, $contact->custom ?? []),
            'first_name' => $contact->first_name,
            'last_name' => $contact->last_name,
            'company_name' => self::companyName($contact),
            'phone_number' => $contact->phone_number,
            'mobile' => $contact->mobile,
            'address' => self::address($contact),
            'gdpr' => $contact->gdpr ?? [],
            'comms' => $contact->comms ?? [],
            'xero_id' => $contact->xero_id,
            'counts' => [
                'leads' => $contact->leads_count ?? 0,
                'sales' => $contact->sales_count ?? 0,
                'job_cards' => $contact->job_cards_count ?? 0,
                'part_purchases' => $contact->part_purchases_count ?? 0,
                'part_sales' => $contact->part_sales_count ?? 0,
            ],
        ];
    }

    public static function forForm(Contact $contact): array
    {
        $gdpr = $contact->gdpr ?? [];

        return [
            'id' => $contact->getKey(),
            'kind' => self::kind($contact),
            'type' => $contact->type,
            'first_name' => $contact->first_name,
            'last_name' => $contact->last_name,
            'company_name' => self::companyName($contact) ?? '',
            'email' => $contact->email,
            'alt_email' => $contact->alt_email,
            'phone_number' => $contact->phone_number,
            'mobile' => $contact->mobile,
            'address' => self::address($contact),
            'gdpr' => collect(['post', 'sms', 'email', 'phone'])
                ->mapWithKeys(fn (string $channel): array => [
                    $channel => in_array(
                        mb_strtolower((string) ($gdpr[$channel] ?? '')),
                        ['yes', '1', 'true', 'on'],
                        true,
                    ),
                ])
                ->all(),
        ];
    }

    private static function displayName(Contact $contact): string
    {
        $name = self::companyName($contact);

        if ($name !== null) {
            return $name;
        }

        $name = trim(implode(' ', array_filter([
            $contact->first_name,
            $contact->last_name,
        ])));

        return $name !== '' ? $name : "Contact #{$contact->getKey()}";
    }

    private static function companyName(Contact $contact): ?string
    {
        $companyName = trim((string) $contact->name);
        $personName = trim(implode(' ', array_filter([
            $contact->first_name,
            $contact->last_name,
        ])));

        if ($companyName === '' || strcasecmp($companyName, $personName) === 0) {
            return null;
        }

        return $companyName;
    }

    private static function kind(Contact $contact): string
    {
        if (in_array($contact->kind, ['person', 'company'], true)) {
            return $contact->kind;
        }

        return self::companyName($contact) === null ? 'person' : 'company';
    }

    private static function location(Contact $contact): ?string
    {
        $address = self::address($contact);
        $location = implode(', ', array_filter([
            $address['town'],
            $address['county'],
        ]));

        return $location !== '' ? $location : null;
    }

    /**
     * @return array{line_1: string, line_2: string, town: string, county: string, postcode: string, country: string}
     */
    private static function address(Contact $contact): array
    {
        $address = is_array($contact->address) ? $contact->address : [];

        return [
            'line_1' => (string) ($address['address line 1'] ?? ''),
            'line_2' => (string) ($address['address line 2'] ?? ''),
            'town' => (string) ($address['town'] ?? ''),
            'county' => (string) ($address['county'] ?? ''),
            'postcode' => (string) ($address['postcode'] ?? ''),
            'country' => (string) ($address['country'] ?? ''),
        ];
    }
}
