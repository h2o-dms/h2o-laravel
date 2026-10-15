<?php

namespace App\Parts\Sales;

use App\Models\PartSale;
use App\Models\PartSaleLine;

final class PartSaleData
{
    /** @return array<string, mixed> */
    public static function forIndex(PartSale $sale): array
    {
        $type = self::type($sale);

        return [
            'id' => (int) $sale->getKey(),
            'document' => self::documentLabel($sale),
            'type' => $type->value,
            'type_label' => $type->label(),
            'status' => $sale->status,
            'customer' => $sale->customer_name_snapshot,
            'reference' => $sale->reference,
            'document_date' => $sale->document_date?->toDateString(),
            'net_total' => $sale->net_total,
            'vat_total' => $sale->vat_total,
            'gross_total' => $sale->gross_total,
            'line_count' => (int) ($sale->lines_count ?? 0),
            'xero_status' => $sale->xero_id ? 'synced' : 'not_synced',
            'xero_id' => $sale->xero_id,
            'custom_fields' => [],
            'url' => route('app.part-sales.show', $sale),
        ];
    }

    /** @return array<string, mixed> */
    public static function forShow(PartSale $sale): array
    {
        return [
            ...self::forIndex($sale),
            'customer_id' => $sale->customer_id ? (int) $sale->customer_id : null,
            'customer_address' => self::address($sale->customer_address_snapshot),
            'customer_email' => $sale->customer_email_snapshot,
            'customer_phone' => $sale->customer_phone_snapshot,
            'credited_sale' => $sale->creditedSale ? [
                'id' => (int) $sale->creditedSale->getKey(),
                'document' => self::documentLabel($sale->creditedSale),
                'url' => route('app.part-sales.show', $sale->creditedSale),
            ] : null,
            'credit_notes' => $sale->creditNotes->map(fn ($credit) => [
                'id' => $credit->id, 'document' => self::documentLabel($credit), 'gross_total' => $credit->gross_total,
                'url' => route('app.part-sales.show', $credit),
            ])->values()->all(),
            'posted_at' => $sale->posted_at?->toIso8601String(),
            'posted_by' => $sale->postedBy?->name ?: $sale->added_by,
            'legacy_document_number' => $sale->legacy_document_number,
            'legacy_xero_reference' => $sale->legacy_xero_reference,
            'lines' => $sale->lines
                ->map(fn (PartSaleLine $line): array => self::line($line))
                ->values()
                ->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function line(PartSaleLine $line): array
    {
        return [
            'id' => (int) $line->getKey(),
            'part_id' => (int) $line->part_id,
            'part_url' => route('app.parts.show', $line->part_id),
            'part_code' => $line->part_code_snapshot,
            'description' => $line->description_snapshot,
            'additional_description' => $line->additional_description_snapshot,
            'quantity' => $line->quantity,
            'unit_price_net' => $line->unit_price_net,
            'unit_price_after_discount_net' => $line->unit_price_after_discount_net,
            'discount_rate' => $line->discount_rate,
            'discount_amount' => $line->discount_amount,
            'vat_rate' => $line->vat_rate,
            'net_amount' => $line->net_amount,
            'vat_amount' => $line->vat_amount,
            'gross_amount' => $line->gross_amount,
            'unit_cost_net' => $line->unit_cost_net_snapshot,
            'xero_code' => $line->xero_code_snapshot,
        ];
    }

    public static function documentLabel(PartSale $sale): string
    {
        if (filled($sale->legacy_document_number)) {
            return (string) $sale->legacy_document_number;
        }

        if ($sale->number !== null) {
            return self::type($sale)->documentPrefix().'-'.str_pad((string) $sale->number, 4, '0', STR_PAD_LEFT);
        }

        return self::type($sale)->documentPrefix().'-LEGACY-'.$sale->getKey();
    }

    private static function type(PartSale $sale): PartSaleDocumentType
    {
        return $sale->document_type instanceof PartSaleDocumentType
            ? $sale->document_type
            : (PartSaleDocumentType::tryFrom((string) $sale->document_type) ?? PartSaleDocumentType::Invoice);
    }

    /** @return array{line_1:string,line_2:string,town:string,county:string,postcode:string,country:string} */
    private static function address(mixed $value): array
    {
        $address = is_array($value) ? $value : [];

        return [
            'line_1' => (string) ($address['address line 1'] ?? $address['line_1'] ?? ''),
            'line_2' => (string) ($address['address line 2'] ?? $address['line_2'] ?? ''),
            'town' => (string) ($address['town'] ?? ''),
            'county' => (string) ($address['county'] ?? ''),
            'postcode' => (string) ($address['postcode'] ?? ''),
            'country' => (string) ($address['country'] ?? ''),
        ];
    }
}
