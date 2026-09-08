<?php

namespace App\Costs;

use App\Models\Cost;

final class CostData
{
    public static function forIndex(Cost $cost): array
    {
        return [
            'id' => (int) $cost->getKey(),
            'name' => $cost->name,
            'description' => $cost->description,
            'category' => $cost->category_key->value,
            'category_label' => $cost->category_key->label(),
            'default_amount' => $cost->default_amount,
            'is_internal_warranty' => $cost->is_internal_warranty,
            'vat_rate' => $cost->vat_rate,
            'purchase_vat' => self::vatSummary($cost->purchaseVatType),
            'sales_vat' => self::vatSummary($cost->salesVatType),
            'overhead_vat' => self::vatSummary($cost->overheadVatType),
            'xero_code' => $cost->xero_code,
            'status' => $cost->status,
            'usage_count' => (int) ($cost->applied_costs_count ?? 0),
            'edit_url' => route('app.costs.edit', $cost),
        ];
    }

    public static function forForm(Cost $cost): array
    {
        return [
            'id' => (int) $cost->getKey(),
            'name' => $cost->name,
            'description' => $cost->description,
            'category' => $cost->category_key->value,
            'default_amount' => $cost->default_amount,
            'is_internal_warranty' => $cost->is_internal_warranty,
            'vat_rate' => $cost->vat_rate,
            'purchase_vat_type_id' => $cost->purchase_vat_type_id
                ? (int) $cost->purchase_vat_type_id
                : null,
            'sales_vat_type_id' => $cost->sales_vat_type_id
                ? (int) $cost->sales_vat_type_id
                : null,
            'overhead_vat_type_id' => $cost->overhead_vat_type_id
                ? (int) $cost->overhead_vat_type_id
                : null,
            'xero_code' => $cost->xero_code,
            'status' => $cost->status,
        ];
    }

    /** @return array{id:int,name:string,rate:string,status:string}|null */
    private static function vatSummary(mixed $vatType): ?array
    {
        if ($vatType === null) {
            return null;
        }

        return [
            'id' => (int) $vatType->getKey(),
            'name' => (string) $vatType->name,
            'rate' => (string) $vatType->rate,
            'status' => (string) $vatType->status,
        ];
    }
}
