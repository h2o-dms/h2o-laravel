<?php

namespace App\VatRates;

use App\Models\VatType;

final class VatRateData
{
    /** @return array<string, mixed> */
    public static function forIndex(VatType $vatRate): array
    {
        $usageCount = $vatRate->loadedUsageCount();

        return [
            'id' => (int) $vatRate->getKey(),
            'vat_rate' => $vatRate->name,
            'name' => $vatRate->name,
            'type' => $vatRate->type,
            'type_label' => VatRateType::tryFrom($vatRate->type)?->label() ?? ucfirst($vatRate->type),
            'scheme' => $vatRate->scheme,
            'scheme_label' => VatRateScheme::tryFrom($vatRate->scheme)?->label() ?? ucfirst($vatRate->scheme),
            'rate' => $vatRate->rate,
            'parts' => (bool) $vatRate->parts,
            'parts_type' => $vatRate->parts_type,
            'cost_categories' => $vatRate->cost_categories ?? [],
            'applies_to_vehicles' => (bool) $vatRate->applies_to_vehicles,
            'parts_label' => $vatRate->parts
                ? match ($vatRate->parts_type) {
                    'service' => 'Job Cards',
                    'retail' => 'Retail',
                    default => 'Parts',
                }
                : 'No',
            'include_in_tax_report' => (bool) $vatRate->include_in_tax_report,
            'status' => $vatRate->status === 'active' ? 'active' : 'archived',
            'usage_count' => $usageCount,
            'locked' => $usageCount > 0,
            'custom_fields' => [],
            'url' => route('app.vat-rates.edit', $vatRate),
        ];
    }

    /** @return array<string, mixed> */
    public static function forForm(VatType $vatRate): array
    {
        $usageCount = $vatRate->usageCount();

        return [
            'id' => (int) $vatRate->getKey(),
            'name' => $vatRate->name,
            'type' => $vatRate->type,
            'scheme' => $vatRate->scheme,
            'rate' => $vatRate->rate,
            'parts' => (bool) $vatRate->parts,
            'parts_type' => $vatRate->parts_type,
            'cost_categories' => $vatRate->cost_categories ?? [],
            'applies_to_vehicles' => (bool) $vatRate->applies_to_vehicles,
            'include_in_tax_report' => (bool) $vatRate->include_in_tax_report,
            'status' => $vatRate->status === 'active' ? 'active' : 'archived',
            'usage_count' => $usageCount,
            'locked' => $usageCount > 0,
        ];
    }
}
