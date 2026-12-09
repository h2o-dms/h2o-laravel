<?php

namespace App\Integrations;

use App\FinancialDocuments\FinancialDocumentDirection;
use App\Models\FinancialDocument;
use App\Models\Integration;
use App\Models\PartPurchaseLine;
use App\Models\Sale;
use App\Models\Vehicle;
use App\Models\XeroSync;
use App\Sales\Financials\DecimalMoney;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class XeroAccountMappings
{
    public const VEHICLE_DEFAULTS = [
        'purchaseMargin' => ['Margin purchases', 'used_vehicle_purchases'],
        'purchaseQualifying' => ['VAT qualifying purchases', 'used_vehicle_purchases'],
        'salesMargin' => ['Margin sales', 'used_vehicle_sales'],
        'salesQualifying' => ['VAT qualifying sales', 'used_vehicle_sales'],
        'profit' => ['Profit', 'profit'],
    ];

    public const PART_DEFAULTS = [
        'intXeroPartPurchaseCode' => ['Parts purchases', 'parts_purchases'],
        'intXeroPartSaleCode' => ['Job card parts sales', 'job_card_parts_sales'],
        'intXeroPartSaleCounterCode' => ['Counter parts sales', 'counter_parts_sales'],
    ];

    public function configuration(int $dealer, string $tenant): array
    {
        if (! Schema::hasTable('xero_account_lists')) {
            return [];
        }

        return DB::table('xero_account_lists')->where('dealer_id', $dealer)->where('tenant_id', $tenant)
            ->pluck('codes', 'scope')->map(fn ($codes) => json_decode($codes, true) ?: [])->all();
    }

    public function save(int $dealer, string $tenant, string $scope, array $codes): void
    {
        $key = ['dealer_id' => $dealer, 'tenant_id' => $tenant, 'scope' => $scope];
        DB::table('xero_account_lists')->upsert([$key + ['codes' => json_encode($codes, JSON_THROW_ON_ERROR)]], array_keys($key), ['codes']);
    }

    public function partsVat(int $dealer, string $tenant, array $configuration): array
    {
        $prefix = hash('sha256', $tenant).':';
        $imported = Integration::query()->forDealer($dealer)->where('name', 'like', 'intXeroPartsVat%')->pluck('value', 'name');
        $rates = [];
        foreach ($imported as $name => $value) {
            if (is_string($value) && str_starts_with($value, $prefix)) {
                $rates[(int) substr($name, strlen('intXeroPartsVat'))] = substr($value, strlen($prefix));
            }
        }

        return array_replace($rates, $configuration['parts-vat'] ?? []);
    }

    public static function purchaseTax(array $rate): bool
    {
        return ($rate['CanApplyToExpenses'] ?? false) || ($rate['CanApplyToAssets'] ?? false);
    }

    public function forDocument(FinancialDocument $document, string $tenant): array
    {
        $configuration = $this->configuration($document->dealer_id, $tenant);
        $payable = $document->direction === FinancialDocumentDirection::Payable;
        $partsTax = $document->source_type === 'part_purchase' ? $this->partsVat($document->dealer_id, $tenant, $configuration) : [];
        $vatIds = $partsTax ? PartPurchaseLine::query()->where('purchase_id', $document->source_id)
            ->whereIn('id', $document->lines->pluck('source_line_id'))->pluck('vat_type_id', 'id') : collect();
        $vehicleLine = $document->lines->firstWhere('catalogue_item_type', 'vehicle');
        $hasVehicleMappings = collect(array_keys($configuration))->contains(fn (string $scope) => str_contains($scope, 'vehicle-'));
        $vehicle = $vehicleLine && $hasVehicleMappings
            ? Vehicle::query()->forDealer($document->dealer_id)->with('vatType')->find($vehicleLine->catalogue_item_id)
            : null;
        $saleId = match ($document->source_type) {
            'vehicle_sale' => $document->source_id,
            'vehicle_sale_credit_note' => $vehicle ? $document->creditedDocument?->source_id : null,
            default => null,
        };
        $financial = $vehicle && $saleId ? Sale::query()->forDealer($document->dealer_id)->with('financial')->find($saleId)?->financial : null;
        $scheme = $payable ? $vehicle?->vatType?->scheme : $financial?->vat_scheme;
        $profitAccount = $scheme === 'margin' ? ($configuration['defaults-vehicle-'.$vehicle->type_id]['profit'] ?? '') : '';
        $profitNet = $profitAccount && $financial
            ? DecimalMoney::cents($financial->taxable_margin ?? '0.00') - DecimalMoney::cents($financial->margin_vat ?? '0.00') : 0;
        if ($document->source_type === 'vehicle_sale_credit_note' && $document->credited_document_id && $vehicleLine?->creditedLine) {
            $sync = XeroSync::query()->forDealer($document->dealer_id)->where('entity_type', 'document')
                ->where('entity_id', $document->credited_document_id)->where('tenant_id', $tenant)->where('status', 'synced')->first(['payload']);
            $originalProfit = collect($sync?->payload['Invoices'][0]['LineItems'] ?? [])
                ->firstWhere('Description', $vehicleLine->creditedLine->description_snapshot.' (Margin profit)');
            $profitAccount = $originalProfit['AccountCode'] ?? '';
            $profitNet = (int) round((float) ($originalProfit['UnitAmount'] ?? 0) * 100);
        }

        $fallbackKey = match ($document->source_type) {
            'part_purchase' => 'parts_purchases',
            'part_sale' => 'counter_parts_sales',
            'overhead' => $payable ? 'overhead_purchases' : 'overhead_sales',
            'job_card', 'job_card_credit_note' => 'job_card_costs',
            default => null,
        };
        $names = array_column(XeroAccountCodes::DEFINITIONS, 'legacy_name');
        $codes = Integration::query()->forDealer($document->dealer_id)->whereIn('name', [...$names, 'intXeroOverheadTransactionCode'])->pluck('value', 'name');
        $code = fn (?string $key): string => trim((string) ($codes[XeroAccountCodes::DEFINITIONS[$key]['legacy_name'] ?? ''] ?? ''));
        $fallback = $code($fallbackKey) ?: ($document->source_type === 'overhead' ? trim((string) ($codes['intXeroOverheadTransactionCode'] ?? '')) : '');

        return $document->lines->mapWithKeys(function ($line) use ($document, $configuration, $vehicle, $scheme, $payable, $fallback, $code, $partsTax, $vatIds, $profitAccount, $profitNet): array {
            $scope = null;
            $default = '';
            $lineFallback = $fallback;
            if ($line->catalogue_item_type === 'part') {
                $scope = 'parts';
                $key = $payable ? 'parts_purchases' : ($document->source_type === 'part_sale' ? 'counter_parts_sales' : 'job_card_parts_sales');
                $default = $configuration['defaults-parts'][XeroAccountCodes::DEFINITIONS[$key]['legacy_name']] ?? '';
                $lineFallback = $code($key);
            } elseif ($line->catalogue_item_type === 'cost' && $line->catalogue_item_id) {
                $scope = 'cost-'.$line->catalogue_item_id;
                $default = $configuration[$scope][0] ?? '';
            } elseif ($vehicle && ($line->catalogue_item_type === 'vehicle' || $line->source_line_type === 'vehicle_sale_charge')) {
                $scope = 'vehicle-'.$vehicle->type_id;
                $key = ($payable ? 'purchase' : 'sales').ucfirst((string) $scheme);
                $default = $configuration['defaults-'.$scope][$key] ?? '';
            }

            $allowed = $configuration[$scope] ?? [];
            $account = $default ?: (trim((string) $line->xero_code_snapshot) ?: $lineFallback);
            if ($allowed && ! in_array($account, $allowed, true)) {
                $account = count($allowed) === 1 ? $allowed[0] : '';
            }

            $margin = 0;
            if ($profitNet > 0 && $line->catalogue_item_type === 'vehicle') {
                $margin = $profitNet;
                if ($document->source_type === 'vehicle_sale_credit_note') {
                    $original = DecimalMoney::cents($line->creditedLine?->gross_amount ?? '0.00');
                    $margin = $original > 0 ? (int) round($profitNet * DecimalMoney::cents($line->gross_amount) / $original) : 0;
                }
            }

            return [$line->id => [
                'account' => $account, 'allowed' => $allowed,
                'tax_type' => $partsTax[$vatIds[$line->source_line_id] ?? 0] ?? '',
                'purchase_tax' => $document->source_type === 'part_purchase',
                'profit_account' => $profitAccount, 'profit_net_cents' => $margin,
            ]];
        })->all();
    }
}
