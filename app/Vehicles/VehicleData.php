<?php

namespace App\Vehicles;

use App\Costs\AppliedCostData;
use App\Models\Contact;
use App\Models\Vehicle;

class VehicleData
{
    /** @param array<string, string|null> $customFields */
    public static function forIndex(Vehicle $vehicle, array $customFields = []): array
    {
        return [
            'id' => (int) $vehicle->getKey(),
            'stock_number' => (int) $vehicle->stock_number,
            'registration' => $vehicle->registration,
            'display_name' => self::displayName($vehicle),
            'make' => $vehicle->make_name,
            'model' => $vehicle->model_name,
            'trim' => $vehicle->trim,
            'status' => $vehicle->status,
            'status_label' => self::statusLabel($vehicle->status),
            'year' => $vehicle->extra?->year,
            'image' => $vehicle->extra?->image,
            'odometer' => $vehicle->extra?->odometer,
            'odometer_type' => $vehicle->extra?->odometer_type,
            'ready_for_sale' => $vehicle->ready_for_sale === 'yes',
            'advertise' => $vehicle->extra?->advertise === 'yes',
            'retail_price' => (float) $vehicle->sticker_price,
            'date_bought' => $vehicle->date_bought?->toIso8601String(),
            'vehicle_category' => $vehicle->vehicleType?->name ?: $vehicle->vehicleType?->type,
            'stock_list' => $vehicle->category?->name,
            'chassis' => $vehicle->chassis,
            'colour' => $vehicle->extra?->colour,
            'fuel' => $vehicle->extra?->fuel,
            'purchase_price' => (float) $vehicle->purchase_price,
            'vat' => (float) $vehicle->vat,
            'total_cost' => (float) $vehicle->total_cost,
            'supplier' => $vehicle->supplier ? self::contactName($vehicle->supplier) : $vehicle->supplier_name,
            'days_in_stock' => $vehicle->date_bought
                ? (int) $vehicle->date_bought->copy()->startOfDay()->diffInDays(now()->startOfDay())
                : null,
            'key_location' => $vehicle->extra?->key_location_text ?: $vehicle->extra?->key_location,
            'custom_fields' => $customFields,
            'url' => route('app.vehicles.show', $vehicle),
        ];
    }

    public static function forForm(Vehicle $vehicle): array
    {
        $extra = $vehicle->extra;

        return [
            'id' => $vehicle->exists ? (int) $vehicle->getKey() : null,
            'stock_number' => $vehicle->stock_number,
            'registration' => $vehicle->registration ?? '',
            'chassis' => $vehicle->chassis ?? '',
            'model_id' => $vehicle->model_id,
            'make_name' => $vehicle->make_name ?? '',
            'model_name' => $vehicle->model_name ?? '',
            'trim' => $vehicle->trim ?? '',
            'reg_book' => $vehicle->reg_book ?? '',
            'date_bought' => $vehicle->date_bought?->format('Y-m-d') ?? now()->format('Y-m-d'),
            'supplier_id' => $vehicle->supplier_id,
            'supplier_name' => $vehicle->supplier ? self::contactName($vehicle->supplier) : $vehicle->supplier_name,
            'vat_type_id' => $vehicle->vat_type_id,
            'vehicle_type_id' => $vehicle->type_id,
            'category_id' => $vehicle->category_id,
            'purchase_price' => (float) ($vehicle->purchase_price ?? 0),
            'sticker_price' => (float) ($vehicle->sticker_price ?? 0),
            'ready_for_sale' => ($vehicle->ready_for_sale ?? 'no') === 'yes',
            'colour' => $extra?->colour ?? '',
            'engine' => $extra?->engine ?? '',
            'emissions' => $extra?->emissions ?? '',
            'body' => $extra?->body ?? '',
            'year' => $extra?->year,
            'first_reg' => $extra?->first_reg?->format('Y-m-d'),
            'nct_expiry' => $extra?->nct_expiry?->format('Y-m-d'),
            'fuel' => $extra?->fuel ?? '',
            'odometer' => $extra?->odometer ?? 0,
            'odometer_type' => $extra?->odometer_type ?? 'km',
            'key_location' => $extra?->key_location ?: null,
            'key_position' => $extra?->key_position ?: null,
            'advertise' => ($extra?->advertise ?? 'no') === 'yes',
            'imported' => ($extra?->imported ?? 'no') === 'yes',
            'import_data' => $extra?->import_data ?? [],
            'owners' => $extra?->owners,
            'doors' => $extra?->doors,
            'bhp' => $extra?->bhp,
            'mpg' => $extra?->mpg,
            'seats' => $extra?->seats,
            'transmission' => $extra?->transmission,
        ];
    }

    public static function forShow(Vehicle $vehicle): array
    {
        $extra = $vehicle->extra;

        return [
            ...self::forIndex($vehicle),
            'chassis' => $vehicle->chassis,
            'reg_book' => $vehicle->reg_book,
            'colour' => $extra?->colour,
            'engine' => $extra?->engine,
            'emissions' => $extra?->emissions,
            'body' => $extra?->body,
            'fuel' => $extra?->fuel,
            'first_reg' => $extra?->first_reg?->toIso8601String(),
            'nct_expiry' => $extra?->nct_expiry?->toIso8601String(),
            'owners' => $extra?->owners,
            'doors' => $extra?->doors,
            'bhp' => $extra?->bhp,
            'mpg' => $extra?->mpg,
            'seats' => $extra?->seats,
            'transmission' => $extra?->transmission,
            'key_location' => $vehicle->relationLoaded('extra') ? $extra?->key_location : null,
            'key_location_text' => $extra?->key_location_text,
            'imported' => $extra?->imported === 'yes',
            'import_data' => $extra?->import_data ?? [],
            'archive' => [
                'reason' => $vehicle->archive_reason,
                'by' => $vehicle->archive_by,
            ],
            'purchase' => [
                'price_including_vat' => (float) $vehicle->purchase_price,
                'vat' => (float) $vehicle->vat,
                'total_cost' => (float) $vehicle->total_cost,
                'total_cost_including_vat' => (float) ($vehicle->total_cost_inc_vat ?? 0),
                'supplier' => $vehicle->supplier ? [
                    'id' => (int) $vehicle->supplier->getKey(),
                    'name' => self::contactName($vehicle->supplier),
                    'url' => route('app.contacts.show', $vehicle->supplier),
                ] : ($vehicle->supplier_name ? ['id' => null, 'name' => $vehicle->supplier_name, 'url' => null] : null),
                'vat_type' => $vehicle->vatType?->name,
            ],
            'applied_costs' => $vehicle->relationLoaded('appliedCosts')
                ? $vehicle->appliedCosts
                    ->map(fn ($appliedCost): array => AppliedCostData::forVehicle($appliedCost))
                    ->values()
                    ->all()
                : [],
            'counts' => [
                'job_cards' => (int) ($vehicle->job_cards_count ?? 0),
                'costs' => (int) ($vehicle->applied_costs_count ?? 0),
                'documents' => (int) ($vehicle->vehicle_documents_count ?? 0),
                'leads' => (int) ($vehicle->lead_vehicles_count ?? 0),
                'notes' => (int) ($vehicle->notes_count ?? 0),
            ],
        ];
    }

    public static function statusLabel(?string $status): string
    {
        return VehicleStatus::tryFrom((string) $status)?->label() ?? ucfirst((string) $status);
    }

    private static function displayName(Vehicle $vehicle): string
    {
        $name = trim(implode(' ', array_filter([
            $vehicle->make_name,
            $vehicle->model_name,
            $vehicle->trim,
        ])));

        return $name !== '' ? $name : "Vehicle #{$vehicle->getKey()}";
    }

    private static function contactName(Contact $contact): string
    {
        $companyName = trim((string) $contact->name);

        if ($contact->kind === 'company' && $companyName !== '') {
            return $companyName;
        }

        return trim(implode(' ', array_filter([$contact->first_name, $contact->last_name]))) ?: $companyName;
    }
}
