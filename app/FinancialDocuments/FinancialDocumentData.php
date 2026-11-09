<?php

namespace App\FinancialDocuments;

use App\Models\FinancialDocument;
use App\Models\FinancialDocumentLine;
use App\Models\JobCardCreditNote;
use App\Models\VehiclePurchaseBill;
use App\Models\VehicleSaleCreditNote;
use App\Models\VehicleSupplierCreditNote;

final class FinancialDocumentData
{
    /** @return array<string, mixed> */
    public static function forIndex(FinancialDocument $document): array
    {
        $direction = self::direction($document);
        $type = self::type($document);

        return [
            'id' => (int) $document->getKey(),
            'document' => $document->label(),
            'direction' => $direction->value,
            'direction_label' => $direction->label(),
            'type' => $type->value,
            'type_label' => $type->label(),
            'source_type' => $document->source_type,
            'source_label' => self::sourceLabel($document->source_type),
            'counterparty' => $document->counterparty_name_snapshot,
            'reference' => $document->reference,
            'document_date' => $document->document_date?->toDateString(),
            'currency' => $document->currency,
            'net_total' => $document->net_total,
            'vat_total' => $document->vat_total,
            'gross_total' => $document->gross_total,
            'line_count' => (int) ($document->lines_count ?? 0),
            'xero_status' => $document->xero_sync_status,
            'status' => $document->status,
            'url' => route('app.financial-documents.show', $document),
            'source_url' => self::sourceUrl($document),
        ];
    }

    /** @return array<string, mixed> */
    public static function forShow(FinancialDocument $document): array
    {
        return [
            ...self::forIndex($document),
            'counterparty_address' => $document->counterparty_address_snapshot ?? [],
            'counterparty_email' => $document->counterparty_email_snapshot,
            'counterparty_phone' => $document->counterparty_phone_snapshot,
            'xero_id' => $document->xero_id,
            'xero_error' => $document->xero_sync_error,
            'posted_at' => $document->posted_at?->toIso8601String(),
            'posted_by' => $document->postedBy?->name,
            'credited_document' => $document->creditedDocument ? [
                'document' => $document->creditedDocument->label(),
                'url' => route('app.financial-documents.show', $document->creditedDocument),
            ] : null,
            'lines' => $document->lines->map(fn (FinancialDocumentLine $line): array => [
                'id' => (int) $line->getKey(),
                'code' => $line->code_snapshot,
                'description' => $line->description_snapshot,
                'quantity' => $line->quantity,
                'unit_amount_net' => $line->unit_amount_net,
                'discount_amount' => $line->discount_amount,
                'vat_rate' => $line->vat_rate,
                'net_amount' => $line->net_amount,
                'vat_amount' => $line->vat_amount,
                'gross_amount' => $line->gross_amount,
                'xero_code' => $line->xero_code_snapshot,
            ])->all(),
        ];
    }

    private static function direction(FinancialDocument $document): FinancialDocumentDirection
    {
        return $document->direction instanceof FinancialDocumentDirection
            ? $document->direction
            : FinancialDocumentDirection::from((string) $document->direction);
    }

    private static function type(FinancialDocument $document): FinancialDocumentType
    {
        return $document->document_type instanceof FinancialDocumentType
            ? $document->document_type
            : FinancialDocumentType::from((string) $document->document_type);
    }

    private static function sourceLabel(string $source): string
    {
        return match ($source) {
            'part_sale' => 'Parts sale',
            'part_purchase' => 'Parts purchase',
            'overhead' => 'Transaction',
            'job_card' => 'Job card',
            'job_card_credit_note' => 'Job card',
            'vehicle_sale' => 'Vehicle sale',
            'vehicle_sale_credit_note' => 'Vehicle sale',
            'vehicle_supplier_credit_note' => 'Vehicle supplier return',
            default => ucfirst(str_replace('_', ' ', $source)),
        };
    }

    private static function sourceUrl(FinancialDocument $document): ?string
    {
        return match ($document->source_type) {
            'part_sale' => route('app.part-sales.show', $document->source_id),
            'vehicle_purchase' => route('app.vehicles.show', VehiclePurchaseBill::query()->forDealer($document->dealer_id)->whereKey($document->source_id)->value('vehicle_id')),
            'part_purchase' => route('app.part-purchases.show', $document->source_id),
            'overhead' => route('app.overheads.show', $document->source_id),
            'job_card' => route('app.job-cards.show', $document->source_id),
            'job_card_credit_note' => route(
                'app.job-cards.show',
                JobCardCreditNote::query()->whereKey($document->source_id)->value('job_card_id'),
            ),
            'vehicle_sale' => route('app.vehicle-sales.show', $document->source_id),
            'vehicle_sale_credit_note' => route(
                'app.vehicle-sales.show',
                VehicleSaleCreditNote::query()->whereKey($document->source_id)->value('sale_id'),
            ),
            'vehicle_supplier_credit_note' => route(
                'app.vehicles.show',
                VehicleSupplierCreditNote::query()->whereKey($document->source_id)->value('vehicle_id'),
            ),
            default => null,
        };
    }
}
