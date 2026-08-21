<?php

namespace App\PaymentPartners;

use App\Models\PaymentPartner;

final class PaymentPartnerData
{
    /** @return array<string, mixed> */
    public static function forIndex(PaymentPartner $partner): array
    {
        return [
            'id' => (int) $partner->getKey(),
            'payment_partner' => $partner->name,
            'name' => $partner->name,
            'email' => $partner->email,
            'phone_number' => $partner->phone_number,
            'capability' => self::capability($partner),
            'supports_sales_finance' => (bool) $partner->supports_sales_finance,
            'supports_warranty_claims' => (bool) $partner->supports_warranty_claims,
            'xero_status' => $partner->xero_contact_id ? 'linked' : 'not_linked',
            'status' => $partner->status === 'active' ? 'active' : 'archived',
            'warranty_job_cards' => (int) ($partner->job_cards_as_warranty_provider_count ?? 0),
            'custom_fields' => [],
            'url' => route('app.payment-partners.edit', $partner),
        ];
    }

    /** @return array<string, mixed> */
    public static function forForm(PaymentPartner $partner): array
    {
        return [
            ...self::forIndex($partner),
            'address' => self::address($partner->address),
            'xero_contact_id' => $partner->xero_contact_id,
        ];
    }

    private static function capability(PaymentPartner $partner): string
    {
        return match (true) {
            $partner->supports_sales_finance && $partner->supports_warranty_claims => 'Sales finance & warranty',
            $partner->supports_sales_finance => 'Sales finance',
            $partner->supports_warranty_claims => 'Warranty claims',
            default => 'Standard payment method',
        };
    }

    /** @return array{line_1:string,line_2:string,town:string,county:string,postcode:string,country:string} */
    private static function address(mixed $value): array
    {
        $address = is_array($value) ? $value : [];

        return [
            'line_1' => (string) ($address['line_1'] ?? $address['address line 1'] ?? ''),
            'line_2' => (string) ($address['line_2'] ?? $address['address line 2'] ?? ''),
            'town' => (string) ($address['town'] ?? ''),
            'county' => (string) ($address['county'] ?? ''),
            'postcode' => (string) ($address['postcode'] ?? ''),
            'country' => (string) ($address['country'] ?? ''),
        ];
    }
}
