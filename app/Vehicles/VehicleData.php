<?php

namespace App\Vehicles;

use App\Costs\AppliedCostData;
use App\Models\Contact;
use App\Models\Vehicle;

class VehicleData
{
    /** @param array<string, string|null> $customFields */
    public static function forIndex(Vehicle $vehicle, array $customFields, bool $canViewPurchaseAccounting): array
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
            'image' => VehiclePhotos::url($vehicle, $vehicle->extra?->image),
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
            ...($canViewPurchaseAccounting ? [
                'purchase_price' => (float) $vehicle->purchase_price,
                'vat' => (float) $vehicle->vat,
                'total_cost' => (float) $vehicle->total_cost,
                'supplier' => $vehicle->supplier ? self::contactName($vehicle->supplier) : $vehicle->supplier_name,
                'supplier_reference' => $vehicle->supplier_reference,
            ] : []),
            'salesperson' => $vehicle->salesperson?->name,
            'days_in_stock' => $vehicle->date_bought
                ? (int) $vehicle->date_bought->copy()->startOfDay()->diffInDays(now()->startOfDay())
                : null,
            'key_location' => $vehicle->extra?->key_location_text ?: $vehicle->extra?->key_location,
            'price_checker' => $vehicle->extra?->price_check,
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
            'model_id' => $vehicle->model_id ?: null,
            'make_name' => $vehicle->make_name ?? '',
            'model_name' => $vehicle->model_name ?? '',
            'trim' => $vehicle->trim ?? '',
            'reg_book' => $vehicle->reg_book ?? '',
            'date_bought' => $vehicle->date_bought?->format('Y-m-d') ?? now()->format('Y-m-d'),
            'price_check' => $extra?->price_check ?? 'orange',
            'supplier_id' => $vehicle->supplier_id,
            'supplier_reference' => $vehicle->supplier_reference,
            'supplier_name' => $vehicle->supplier ? self::contactName($vehicle->supplier) : $vehicle->supplier_name,
            'vat_type_id' => $vehicle->vat_type_id,
            'vehicle_type_id' => $vehicle->type_id,
            'category_id' => $vehicle->category_id ?: null,
            'salesperson_id' => $vehicle->salesperson_id,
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

    public static function forShow(
        Vehicle $vehicle,
        bool $canViewPurchaseAccounting,
        bool $canViewInvoice,
    ): array {
        $extra = $vehicle->extra;
        $summary = self::forIndex($vehicle, $extra?->custom ?? [], $canViewPurchaseAccounting);
        $importData = is_array($extra?->import_data) ? $extra->import_data : [];
        $jobCards = self::jobCards($vehicle);
        $documents = self::documents($vehicle);
        $viewedByLeads = self::viewedByLeads($vehicle);
        $notes = self::notes($vehicle);

        return [
            ...$summary,
            'chassis' => $vehicle->chassis,
            'reg_book' => $vehicle->reg_book,
            'created_date' => $vehicle->created_date?->toIso8601String(),
            'added_by' => $vehicle->added_by,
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
            'road_tax' => $extra?->road_tax,
            'tax_class' => $extra?->tax_class,
            'transmission' => $extra?->transmission,
            'key_location' => $vehicle->relationLoaded('extra') ? $extra?->key_location : null,
            'key_position' => $extra?->key_position,
            'key_location_text' => self::keyLocation($vehicle),
            'original_registration' => $importData['original registration']
                ?? $importData['original_registration']
                ?? null,
            'imported' => $extra?->imported === 'yes',
            'import_data' => $extra?->import_data ?? [],
            'trade_in' => $extra?->trade_in === 'yes',
            'price_check' => $extra?->price_check,
            'last_price_check' => $extra?->last_check?->toDateString(),
            'vehicle_description' => $extra?->vehicle_description,
            'website' => VehicleWebsiteData::forShow($vehicle),
            'demo_source_url' => $extra?->demo_source_id && Vehicle::query()->forDealer($vehicle->dealer_id)->whereKey($extra->demo_source_id)->exists() ? route('app.vehicles.show', $extra->demo_source_id) : null,
            'demo_vehicles' => Vehicle::query()->forDealer($vehicle->dealer_id)->whereHas('extra', fn ($query) => $query->where('demo_source_id', $vehicle->id))->get(['id', 'stock_number'])->map(fn ($demo) => ['id' => $demo->id, 'stock_number' => $demo->stock_number, 'url' => route('app.vehicles.show', $demo)])->all(),
            'archive' => [
                'reason' => $vehicle->archive_reason,
                'by' => $vehicle->archive_by,
            ],
            'supplier_credit_note' => $canViewPurchaseAccounting && $vehicle->supplierCreditNote ? [
                'document' => $vehicle->supplierCreditNote->financialDocument?->label(),
                'document_date' => $vehicle->supplierCreditNote->document_date?->toDateString(),
                'supplier_reference' => $vehicle->supplierCreditNote->supplier_reference,
                'reason' => $vehicle->supplierCreditNote->reason,
                'gross_total' => (float) $vehicle->supplierCreditNote->gross_total,
                'url' => $vehicle->supplierCreditNote->financial_document_id
                    ? route('app.financial-documents.show', $vehicle->supplierCreditNote->financial_document_id)
                    : null,
            ] : null,
            'purchase' => $canViewPurchaseAccounting
                ? VehicleFinancialData::purchase($vehicle)
                : null,
            'accounting' => $canViewPurchaseAccounting
                ? VehicleFinancialData::accounting($vehicle)
                : null,
            'invoice' => $canViewInvoice
                ? VehicleFinancialData::invoice($vehicle)
                : null,
            'permissions' => [
                'can_view_purchase_accounting' => $canViewPurchaseAccounting,
                'can_view_invoice' => $canViewInvoice,
            ],
            'applied_costs' => $canViewPurchaseAccounting && $vehicle->relationLoaded('appliedCosts')
                ? $vehicle->appliedCosts
                    ->map(fn ($appliedCost): array => AppliedCostData::forVehicle($appliedCost))
                    ->values()
                    ->all()
                : [],
            'job_cards' => $jobCards,
            'documents' => $documents,
            'viewed_by_leads' => $viewedByLeads,
            'notes' => $notes,
            'counts' => [
                'job_cards' => count($jobCards),
                'costs' => (int) ($vehicle->applied_costs_count ?? 0),
                'documents' => count($documents),
                'leads' => count($viewedByLeads),
                'notes' => count($notes),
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

    private static function keyLocation(Vehicle $vehicle): ?string
    {
        $extra = $vehicle->extra;
        $location = trim((string) $extra?->key_location_text);

        if ($extra?->keyboard) {
            $location = $extra->keyboard->name;
        }

        if ($location === '') {
            return null;
        }

        return $extra?->key_position
            ? "{$location}, position {$extra->key_position}"
            : $location;
    }

    private static function jobCards(Vehicle $vehicle): array
    {
        if (! $vehicle->relationLoaded('jobCards')) {
            return [];
        }

        return $vehicle->jobCards->map(fn ($jobCard): array => [
            'id' => (int) $jobCard->getKey(),
            'number' => (int) $jobCard->number,
            'date' => $jobCard->date?->toIso8601String(),
            'status' => $jobCard->status,
            'status_label' => ucfirst(str_replace('_', ' ', (string) $jobCard->status)),
            'priority' => $jobCard->priority,
            'total' => (float) $jobCard->total,
        ])->values()->all();
    }

    private static function documents(Vehicle $vehicle): array
    {
        if (! $vehicle->relationLoaded('vehicleDocuments')) {
            return [];
        }

        return $vehicle->vehicleDocuments->map(fn ($document): array => [
            'id' => (int) $document->getKey(),
            'name' => $document->name,
            'mime' => $document->mime,
            'size' => $document->size,
            'created_at' => $document->created?->toIso8601String(),
            'created_by' => (int) $document->createdBy?->dealer_id === (int) $vehicle->dealer_id
                ? $document->createdBy?->name
                : null,
            'download_url' => route('app.vehicles.documents.download', [$vehicle, $document]),
        ])->values()->all();
    }

    private static function viewedByLeads(Vehicle $vehicle): array
    {
        if (! $vehicle->relationLoaded('leadVehicles')) {
            return [];
        }

        return $vehicle->leadVehicles
            ->filter(fn ($leadVehicle): bool => $leadVehicle->lead !== null)
            ->map(function ($leadVehicle): array {
                $lead = $leadVehicle->lead;
                $name = trim(implode(' ', array_filter([$lead->first_name, $lead->last_name])));

                return [
                    'id' => (int) $leadVehicle->getKey(),
                    'lead_id' => (int) $lead->getKey(),
                    'name' => $name !== '' ? $name : "Lead #{$lead->getKey()}",
                    'status' => $lead->status,
                    'status_label' => ucfirst((string) $lead->status),
                    'saved_at' => $leadVehicle->saved?->toIso8601String(),
                    'url' => route('app.leads.show', $lead),
                ];
            })
            ->values()
            ->all();
    }

    private static function notes(Vehicle $vehicle): array
    {
        if (! $vehicle->relationLoaded('notes')) {
            return [];
        }

        return $vehicle->notes
            ->filter(fn ($note): bool => self::noteContent($note->content) !== '')
            ->map(function ($note) use ($vehicle): array {
                $author = (int) $note->author?->dealer_id === (int) $vehicle->dealer_id
                    ? $note->author?->name
                    : null;

                return [
                    'id' => (int) $note->getKey(),
                    'content' => self::noteContent($note->content),
                    'author' => $note->author_name ?: $author ?: 'Unknown user',
                    'created_at' => $note->created_at?->toIso8601String(),
                ];
            })
            ->values()
            ->all();
    }

    private static function noteContent(mixed $content): string
    {
        $content = preg_replace('/<br\s*\/?>/i', "\n", (string) $content) ?? '';
        $content = preg_replace('/<li\b[^>]*>/i', '- ', $content) ?? '';
        $content = preg_replace('/<\/(?:p|div|li|tr|h[1-6])>/i', "\n", $content) ?? '';
        $content = html_entity_decode(strip_tags($content), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $content = preg_replace("/\r\n?|\n{3,}/", "\n", $content) ?? '';

        return trim($content);
    }
}
