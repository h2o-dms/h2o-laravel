<?php

namespace App\VatRates;

use App\Costs\CostCategory;
use App\Models\VatType;

final class VatRateDefaults
{
    /** @return array<int, array<string, mixed>> */
    public static function definitions(): array
    {
        return [
            self::rate('Margin Vehicle Sales', 0, 'margin', 'sales', vehicles: true),
            self::rate('Margin Vehicle Purchases', 0, 'margin', 'purchases', vehicles: true),
            self::rate('VAT Qualifying Vehicle Sales', 23, 'qualifying', 'sales', vehicles: true),
            self::rate('VAT Qualifying Vehicle Purchases', 23, 'qualifying', 'purchases', vehicles: true),
            self::rate('UK zero rated vehicle', 23, 'qualifying', 'purchases', vehicles: true, includeInTaxReport: false),
            self::rate('Purchasing Parts VAT Rate - 23%', 23, 'qualifying', 'purchases', true, 'retail'),
            self::rate('VAT Rate Parts - Services 13.5%', 13.5, 'qualifying', 'sales', true, 'service'),
            self::rate('VAT Rate Parts - Retail 23%', 23, 'qualifying', 'sales', true, 'retail'),
            self::rate('VAT Rate Service 23%', 23, 'qualifying', 'sales', true, 'service', costCategories: [
                CostCategory::Reconditioning,
                CostCategory::Administration,
                CostCategory::TaxesAndCharges,
                CostCategory::Warranty,
                CostCategory::ServiceAftersales,
                CostCategory::Overhead,
                CostCategory::QuoteAddOn,
            ]),
            self::rate('VAT Overheads 13.5%', 13.5, 'qualifying', 'overheads', costCategories: [CostCategory::Overhead]),
            self::rate('New Labour VAT', 13.5, 'margin', 'sales', costCategories: [
                CostCategory::Reconditioning,
                CostCategory::ServiceAftersales,
            ]),
        ];
    }

    /** @return array<int, VatType> */
    public static function createForDealer(int $dealerId, ?int $createdByUserId = null): array
    {
        return collect(self::definitions())
            ->map(fn (array $definition): VatType => VatType::query()->create([
                ...$definition,
                'dealer_id' => $dealerId,
                'status' => 'active',
                'created_by_user_id' => $createdByUserId,
                'updated_by_user_id' => $createdByUserId,
            ]))
            ->all();
    }

    /** @return array<string, mixed> */
    private static function rate(
        string $name,
        float $rate,
        string $scheme,
        string $type,
        bool $parts = false,
        ?string $partsType = null,
        bool $vehicles = false,
        array $costCategories = [],
        bool $includeInTaxReport = true,
    ): array {
        return [
            'name' => $name,
            'rate' => $rate,
            'scheme' => $scheme,
            'type' => $type,
            'parts' => $parts,
            'parts_type' => $partsType,
            'cost_categories' => array_map(static fn (CostCategory $category): string => $category->value, $costCategories),
            'applies_to_vehicles' => $vehicles,
            'include_in_tax_report' => $includeInTaxReport,
        ];
    }
}
