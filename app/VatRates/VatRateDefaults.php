<?php

namespace App\VatRates;

use App\Models\VatType;

final class VatRateDefaults
{
    /** @return array<int, array<string, mixed>> */
    public static function definitions(): array
    {
        return [
            self::rate('Margin Vehicle Sales', 0, 'margin', 'sales'),
            self::rate('Margin Vehicle Purchases', 0, 'margin', 'purchases'),
            self::rate('VAT Qualifying Vehicle Sales', 23, 'qualifying', 'sales'),
            self::rate('VAT Qualifying Vehicle Purchases', 23, 'qualifying', 'purchases'),
            self::rate('UK zero rated vehicle', 23, 'qualifying', 'purchases'),
            self::rate('Purchasing Parts VAT Rate - 23%', 23, 'qualifying', 'purchases', true, 'retail'),
            self::rate('VAT Rate Parts - Services 13.5%', 13.5, 'qualifying', 'sales', true, 'service'),
            self::rate('VAT Rate Parts - Retail 23%', 23, 'qualifying', 'sales', true, 'retail'),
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
    ): array {
        return [
            'name' => $name,
            'rate' => $rate,
            'scheme' => $scheme,
            'type' => $type,
            'parts' => $parts,
            'parts_type' => $partsType,
            'include_in_tax_report' => true,
        ];
    }
}
