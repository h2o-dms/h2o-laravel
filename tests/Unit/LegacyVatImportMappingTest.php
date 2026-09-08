<?php

namespace Tests\Unit;

use App\Console\Commands\ImportLegacyDatabase;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

class LegacyVatImportMappingTest extends TestCase
{
    public function test_new_legacy_vat_and_vehicle_columns_have_explicit_import_targets(): void
    {
        $property = new ReflectionProperty(ImportLegacyDatabase::class, 'legacyColumnOverrides');
        $mappings = $property->getValue(new ImportLegacyDatabase);

        $expected = [
            'sys_dealer_vehicle_extras.extraImages' => 'images',
            'sys_dealer_vat_types.vatReplacedBy' => 'legacy_replaced_by_id',
            'sys_dealer_vat_types.vatCostCategories' => 'cost_categories',
            'sys_dealer_vat_types.vatVehicles' => 'applies_to_vehicles',
            'sys_dealer_costs.costVatId' => 'legacy_vat_type_id',
            'sys_dealer_parts_extras.extraRetailVatId' => 'legacy_retail_vat_type_id',
            'sys_dealer_parts_extras.extraServiceVatId' => 'legacy_service_vat_type_id',
            'sys_dealer_parts_purchases_lines.lineVatId' => 'legacy_vat_type_id',
            'sys_dealer_parts_purchases_lines.lineVatRatePercent' => 'legacy_vat_rate_percent',
            'sys_dealer_parts_sales_lines.lineVatId' => 'legacy_vat_type_id',
            'sys_dealer_parts_sales_lines.lineVatRatePercent' => 'legacy_vat_rate_percent',
            'sys_dealer_job_cards_lines.lineVatId' => 'legacy_vat_type_id',
            'sys_dealer_overheads_transactions_lines.lineVatId' => 'legacy_vat_type_id',
            'sys_dealer_quotes_lines.lineVatId' => 'legacy_vat_type_id',
        ];

        foreach ($expected as $source => $target) {
            self::assertSame($target, $mappings[$source] ?? null, $source);
        }
    }
}
