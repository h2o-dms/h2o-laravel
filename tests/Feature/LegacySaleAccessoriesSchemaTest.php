<?php

namespace Tests\Feature;

use App\Console\Commands\ImportLegacyDatabase;
use App\Models\SaleExtra;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

class LegacySaleAccessoriesSchemaTest extends TestCase
{
    public function test_accessories_preserve_nulls_and_round_trip_large_legacy_payloads(): void
    {
        Schema::create('sales_extras', function (Blueprint $table): void {
            $table->id();
            $table->text('sale_costs')->nullable();
        });
        DB::table('sales_extras')->insert(['id' => 1, 'sale_costs' => '[{"name":"Delivery","amount":50}]']);
        $migration = require database_path('migrations/2026_10_09_000000_add_sale_accessories_to_sales_extras_table.php');
        $migration->up();
        $extra = SaleExtra::query()->findOrFail(1);
        self::assertNull($extra->sale_accessories);
        $accessories = array_map(fn (int $id): array => [
            'lineId' => $id, 'partId' => 20 + $id, 'name' => 'Vehicle accessory '.$id,
            'qty' => 2, 'amount' => 100.25, 'vatRate' => 23,
        ], range(1, 100));
        $extra->sale_accessories = $accessories;
        $extra->save();
        $migration->up(); // Source-built imports already include the new column.
        self::assertSame($accessories, $extra->refresh()->sale_accessories);
        self::assertGreaterThan(1000, strlen(DB::table('sales_extras')->value('sale_accessories')));
        self::assertSame([['name' => 'Delivery', 'amount' => 50]], $extra->sale_costs);
        $extra->sale_accessories = [];
        $extra->save();
        self::assertSame([], $extra->refresh()->sale_accessories);
        $migration->down();
        self::assertSame(['id', 'sale_costs'], Schema::getColumnListing('sales_extras'));
        self::assertSame(1, DB::table('sales_extras')->count());
    }

    public function test_legacy_accessories_are_mapped_and_prepared_before_importing_rows(): void
    {
        $command = new ImportLegacyDatabase;
        $target = (new ReflectionMethod($command, 'columnName'))->invoke(
            $command, 'sys_dealer_sales_extras', 'extraSaleAccessories',
            ['data_type' => 'longtext'], 'extraId', 'extra',
        );
        self::assertSame('sale_accessories', $target);
        $paths = (new ReflectionMethod($command, 'preImportMigrationPaths'))->invoke($command);
        self::assertContains(database_path('migrations/2026_10_09_000000_add_sale_accessories_to_sales_extras_table.php'), $paths);
        $report = json_decode(file_get_contents(database_path('schema/legacy_schema_map.json')), true);
        $map = collect($report['tables'])->firstWhere('source_table', 'sys_dealer_sales_extras');
        self::assertSame('sale_accessories', $map['columns']['extraSaleAccessories']);
    }
}
