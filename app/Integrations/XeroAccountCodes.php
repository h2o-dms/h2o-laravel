<?php

namespace App\Integrations;

final class XeroAccountCodes
{
    /**
     * @var array<string, array{legacy_name: string, label: string}>
     */
    public const DEFINITIONS = [
        'used_vehicle_sales' => [
            'legacy_name' => 'intXeroUsedSalesCode',
            'label' => 'Used Car Sales',
        ],
        'new_vehicle_sales' => [
            'legacy_name' => 'intXeroNewSalesCode',
            'label' => 'New Car Sales',
        ],
        'used_vehicle_purchases' => [
            'legacy_name' => 'intXeroUsedPurchaseCode',
            'label' => 'Used Car Purchase',
        ],
        'new_vehicle_purchases' => [
            'legacy_name' => 'intXeroNewPurchaseCode',
            'label' => 'New Car Purchase',
        ],
        'trade_ins' => [
            'legacy_name' => 'intXeroTradeInCode',
            'label' => 'Trade In Code',
        ],
        'vrt' => [
            'legacy_name' => 'intXeroVRTCode',
            'label' => 'VRT Code',
        ],
        'profit' => [
            'legacy_name' => 'intXeroProfitCode',
            'label' => 'Profit Code',
        ],
        'taxes_and_charges' => [
            'legacy_name' => 'intXeroTaxesAndChargesCode',
            'label' => 'Taxes & Charges Code',
        ],
        'warranty' => [
            'legacy_name' => 'intXeroWarrantyCode',
            'label' => 'Warranty Code',
        ],
        'parts_purchases' => [
            'legacy_name' => 'intXeroPartPurchaseCode',
            'label' => 'Parts Purchases',
        ],
        'job_card_parts_sales' => [
            'legacy_name' => 'intXeroPartSaleCode',
            'label' => 'Job Card Parts Sales',
        ],
        'counter_parts_sales' => [
            'legacy_name' => 'intXeroPartSaleCounterCode',
            'label' => 'Counter Parts Sales',
        ],
        'job_card_costs' => ['legacy_name' => 'intXeroJobCardCostCode', 'label' => 'Job Card Labour and Costs', 'optional' => true],
        'overhead_purchases' => ['legacy_name' => 'intXeroOverheadPurchaseCode', 'label' => 'Overhead Purchases', 'optional' => true],
        'overhead_sales' => ['legacy_name' => 'intXeroOverheadSalesCode', 'label' => 'Overhead Sales', 'optional' => true],
        'contact_deposits' => [
            'legacy_name' => 'intXeroContactDepositsCode',
            'label' => 'Contact Deposits',
        ],
    ];

    public static function choices(array $accounts): array
    {
        $sales = ['REVENUE', 'SALES', 'OTHERINCOME'];
        $purchases = ['DIRECTCOSTS', 'EXPENSE', 'OVERHEADS', 'INVENTORY', 'CURRENT'];
        $liabilities = [...$sales, 'CURRLIAB', 'LIABILITY'];

        $choices = [];
        foreach (array_keys(self::DEFINITIONS) as $key) {
            $types = match ($key) {
                'used_vehicle_purchases', 'new_vehicle_purchases', 'parts_purchases', 'overhead_purchases' => $purchases,
                'vrt' => [...$purchases, 'CURRLIAB'],
                'trade_ins' => [...$purchases, ...$sales],
                'taxes_and_charges', 'warranty' => $liabilities,
                default => $sales,
            };
            $choices[$key] = collect($accounts)
                ->filter(fn (array $account): bool => filled($account['Code'] ?? null)
                    && ($account['Status'] ?? null) === 'ACTIVE'
                    && ($key === 'contact_deposits'
                        ? ($account['SystemAccount'] ?? null) === 'DEBTORS'
                        : blank($account['SystemAccount'] ?? null) && in_array($account['Type'] ?? null, $types, true)))
                ->sortBy('Name', SORT_NATURAL | SORT_FLAG_CASE)
                ->map(fn (array $account): array => ['code' => (string) $account['Code'], 'name' => $account['Name'] ?? ''])
                ->values()->all();
        }

        return $choices;
    }
}
