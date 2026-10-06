<?php

namespace App\Leads;

use App\Models\Contact;
use App\Models\Lead;
use App\Models\LeadVehicle;
use App\Models\Note;
use App\Vehicles\VehiclePhotos;

class LeadData
{
    /** @param array<string, string|null> $customFields */
    public static function forIndex(Lead $lead, array $customFields = []): array
    {
        $contact = $lead->customer;

        return [
            'id' => (int) $lead->getKey(),
            'display_name' => self::displayName($lead, $contact),
            'first_name' => self::value($lead, $contact, 'first_name'),
            'last_name' => self::value($lead, $contact, 'last_name'),
            'email' => self::value($lead, $contact, 'email'),
            'mobile' => $contact?->mobile ?: $lead->mobile_number,
            'phone' => self::value($lead, $contact, 'phone_number'),
            'address_text' => implode(', ', array_filter(self::address($lead, $contact))),
            'status' => $lead->status,
            'status_label' => LeadStatus::tryFrom((string) $lead->status)?->label() ?? ucfirst((string) $lead->status),
            'source' => $lead->source,
            'source_label' => LeadSource::tryFrom((string) $lead->source)?->label(),
            'salesperson' => $lead->salesperson ? [
                'id' => (int) $lead->salesperson->getKey(),
                'name' => $lead->salesperson->name,
            ] : null,
            'contact_id' => $contact?->getKey(),
            'contact_name' => $contact ? self::contactName($contact) : null,
            'viewed_vehicles_count' => (int) ($lead->lead_vehicles_count ?? 0),
            'notes_count' => (int) ($lead->notes_count ?? 0),
            'created_at' => $lead->created_date?->toIso8601String(),
            'custom_fields' => $customFields,
            'url' => route('app.leads.show', $lead),
        ];
    }

    public static function forForm(Lead $lead): array
    {
        $contact = $lead->customer;

        return [
            'id' => (int) $lead->getKey(),
            'contact_id' => $contact?->getKey(),
            'contact_name' => $contact ? self::contactName($contact) : null,
            'first_name' => self::value($lead, $contact, 'first_name'),
            'last_name' => self::value($lead, $contact, 'last_name'),
            'email' => self::value($lead, $contact, 'email'),
            'mobile_number' => $contact?->mobile ?: $lead->mobile_number,
            'phone_number' => self::value($lead, $contact, 'phone_number'),
            'salesperson_id' => $lead->salesperson_id,
            'source' => $lead->source,
            'address' => self::address($lead, $contact),
        ];
    }

    public static function forShow(Lead $lead): array
    {
        $contact = $lead->customer;

        return [
            ...self::forIndex($lead, $lead->custom ?? []),
            'first_name' => self::value($lead, $contact, 'first_name'),
            'last_name' => self::value($lead, $contact, 'last_name'),
            'phone_number' => self::value($lead, $contact, 'phone_number'),
            'address' => self::address($lead, $contact),
            'contact' => $contact ? [
                'id' => (int) $contact->getKey(),
                'name' => self::contactName($contact),
                'url' => route('app.contacts.show', $contact),
            ] : null,
            'closed_at' => $lead->closed_at?->toIso8601String(),
            'converted_at' => $lead->converted_at?->toIso8601String(),
            'viewed_vehicles' => $lead->leadVehicles
                ->map(fn (LeadVehicle $leadVehicle): array => [
                    'id' => (int) $leadVehicle->getKey(),
                    'vehicle_id' => $leadVehicle->vehicle_id,
                    'registration' => $leadVehicle->registration,
                    'make' => $leadVehicle->make,
                    'model' => $leadVehicle->model,
                    'trim' => $leadVehicle->trim,
                    'image' => $leadVehicle->vehicle
                        ? VehiclePhotos::url($leadVehicle->vehicle, $leadVehicle->vehicle->extra?->image ?: $leadVehicle->image)
                        : $leadVehicle->image,
                    'viewed_at' => $leadVehicle->saved?->toIso8601String(),
                ])
                ->values(),
            'notes' => $lead->notes
                ->map(fn (Note $note): array => [
                    'id' => (int) $note->getKey(),
                    'content' => $note->content,
                    'author' => $note->author?->name ?: $note->author_name,
                    'created_at' => $note->created_at?->toIso8601String(),
                ])
                ->values(),
            'counts' => [
                'quotes' => (int) ($lead->quotes_count ?? 0),
                'reminders' => (int) ($lead->reminders_count ?? 0),
            ],
        ];
    }

    private static function displayName(Lead $lead, ?Contact $contact): string
    {
        if ($contact) {
            return self::contactName($contact);
        }

        $name = trim(implode(' ', array_filter([$lead->first_name, $lead->last_name])));

        return $name !== '' ? $name : "Lead #{$lead->getKey()}";
    }

    private static function contactName(Contact $contact): string
    {
        $companyName = trim((string) $contact->name);

        if ($contact->kind === 'company' && $companyName !== '') {
            return $companyName;
        }

        $name = trim(implode(' ', array_filter([$contact->first_name, $contact->last_name])));

        return $name !== '' ? $name : ($companyName ?: "Contact #{$contact->getKey()}");
    }

    private static function value(Lead $lead, ?Contact $contact, string $attribute): string
    {
        return (string) ($contact?->getAttribute($attribute) ?? $lead->getAttribute($attribute) ?? '');
    }

    /** @return array{line_1:string, line_2:string, town:string, county:string, postcode:string, country:string} */
    private static function address(Lead $lead, ?Contact $contact): array
    {
        $address = $contact?->address ?? $lead->address ?? [];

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
