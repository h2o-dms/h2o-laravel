<?php

namespace App\Parts\Purchases;

use App\Models\PartPurchase;
use App\Models\PartPurchaseLine;

final class PartPurchaseData
{
    /** @return array<string, mixed> */
    public static function forIndex(PartPurchase $purchase): array
    {
        $type = self::type($purchase);

        return [
            'id' => (int) $purchase->getKey(),
            'document' => self::documentLabel($purchase),
            'type' => $type->value,
            'type_label' => $type->label(),
            'supplier' => $purchase->supplier_name_snapshot,
            'supplier_reference' => $purchase->supplier_reference,
            'document_date' => $purchase->document_date?->toDateString(),
            'net_total' => $purchase->net_total,
            'vat_total' => $purchase->vat_total,
            'gross_total' => $purchase->gross_total,
            'line_count' => (int) ($purchase->lines_count ?? 0),
            'xero_status' => $purchase->xero_id ? 'synced' : 'not_synced',
            'xero_id' => $purchase->xero_id,
            'status' => $purchase->status,
            'custom_fields' => [],
            'url' => route('app.part-purchases.show', $purchase),
        ];
    }

    /** @return array<string, mixed> */
    public static function forShow(PartPurchase $purchase): array
    {
        return [
            ...self::forIndex($purchase),
            'supplier_id' => $purchase->supplier_id ? (int) $purchase->supplier_id : null,
            'supplier_address' => self::address($purchase->supplier_address_snapshot),
            'supplier_email' => $purchase->supplier_email_snapshot,
            'supplier_phone' => $purchase->supplier_phone_snapshot,
            'xero_tracking' => $purchase->xero_tracking ?? [],
            'credited_purchase' => $purchase->creditedPurchase ? [
                'id' => (int) $purchase->creditedPurchase->getKey(),
                'document' => self::documentLabel($purchase->creditedPurchase),
                'url' => route('app.part-purchases.show', $purchase->creditedPurchase),
            ] : null,
            'posted_at' => $purchase->posted_at?->toIso8601String(),
            'posted_by' => $purchase->postedBy?->name ?: $purchase->added_by,
            'legacy_xero_reference' => $purchase->legacy_xero_reference,
            'lines' => $purchase->lines
                ->map(fn (PartPurchaseLine $line): array => self::line($line))
                ->values()
                ->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function line(PartPurchaseLine $line): array
    {
        return [
            'id' => (int) $line->getKey(),
            'part_id' => $line->part_id ? (int) $line->part_id : null,
            'part_url' => $line->part_id ? route('app.parts.show', $line->part_id) : null,
            'part_code' => $line->part_code_snapshot,
            'description' => $line->description_snapshot,
            'additional_description' => $line->additional_description_snapshot,
            'bin_number' => $line->bin_number_snapshot,
            'qty' => $line->qty,
            'unit_cost_net' => $line->unit_cost_net,
            'vat_rate' => $line->vat_rate,
            'vat_amount' => $line->vat_amount,
            'net_amount' => $line->net_amount,
            'gross_amount' => $line->gross_amount,
            'xero_code' => $line->xero_code_snapshot,
        ];
    }

    private static function type(PartPurchase $purchase): PartPurchaseType
    {
        return $purchase->type instanceof PartPurchaseType
            ? $purchase->type
            : (PartPurchaseType::tryFrom((string) $purchase->type) ?? PartPurchaseType::Invoice);
    }

    private static function documentLabel(PartPurchase $purchase): string
    {
        $prefix = self::type($purchase) === PartPurchaseType::CreditNote ? 'SCN' : 'BILL';

        return sprintf('%s-%06d', $prefix, $purchase->number ?: $purchase->getKey());
    }

    /** @return array{line_1:string,line_2:string,town:string,county:string,postcode:string,country:string} */
    private static function address(mixed $value): array
    {
        $address = is_array($value) ? $value : [];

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
