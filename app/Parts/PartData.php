<?php

namespace App\Parts;

use App\Models\Part;

final class PartData
{
    /** @param array<string, string|null> $customFields */
    public static function forIndex(Part $part, array $customFields = []): array
    {
        $extra = $part->extra;

        return [
            'id' => (int) $part->getKey(),
            'code' => $part->code,
            'description' => $part->name,
            'status' => $part->status,
            'stock' => $part->stock,
            'booked_stock' => (string) ($part->booked_stock ?? '0.000'),
            'bin' => $extra?->bin_number,
            'cost_price' => $extra?->cost_price ?? '0.00',
            'retail_price' => $extra?->price ?? '0.00',
            'retail_price_gross' => $extra?->retail_price ?? '0.00',
            'retail_vat' => $extra?->retail_vat ?? '0.00',
            'service_vat' => $extra?->service_vat ?? '0.00',
            'last_supplier' => $part->lastSupplier?->name,
            'last_order' => $part->last_bought?->toIso8601String(),
            'last_sale' => $part->last_sold?->toIso8601String(),
            'rep_code' => $extra?->replacement_code,
            'stock_value' => number_format(
                (float) $part->stock * (float) ($extra?->cost_price ?? 0),
                2,
                '.',
                '',
            ),
            'movement_count' => (int) ($part->inventory_movements_count ?? 0),
            'custom_fields' => $customFields,
            'url' => route('app.parts.show', $part),
        ];
    }

    public static function forForm(Part $part): array
    {
        $extra = $part->extra;

        return [
            'id' => (int) $part->getKey(),
            'code' => $part->code,
            'name' => $part->name,
            'status' => $part->status,
            'replacement_code' => $extra?->replacement_code ?? '',
            'bin_number' => $extra?->bin_number ?? '',
            'cost_price' => $extra?->cost_price ?? '0.00',
            'price' => $extra?->price ?? '0.00',
            'retail_vat' => $extra?->retail_vat ?? '0.00',
            'service_vat' => $extra?->service_vat ?? '0.00',
            'xero_purchase_code' => $extra?->xero_p_code ?? '',
            'xero_job_card_sales_code' => $extra?->xero_s_code ?? '',
            'xero_counter_sales_code' => $extra?->xero_c_code ?? '',
        ];
    }

    public static function forShow(Part $part): array
    {
        return [
            ...self::forIndex($part, $part->extra?->custom ?? []),
            'form' => self::forForm($part),
            'last_supplier' => $part->lastSupplier ? [
                'id' => (int) $part->lastSupplier->getKey(),
                'name' => $part->lastSupplier->name,
                'url' => route('app.contacts.show', $part->lastSupplier),
            ] : null,
            'counts' => [
                'purchases' => (int) ($part->part_purchase_lines_count ?? 0),
                'counter_sales' => (int) ($part->part_sale_lines_count ?? 0),
                'movements' => (int) ($part->inventory_movements_count ?? 0),
            ],
        ];
    }
}
