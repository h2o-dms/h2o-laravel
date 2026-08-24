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
            'xero_code' => $cost->xero_code,
            'status' => $cost->status,
        ];
    }
}
