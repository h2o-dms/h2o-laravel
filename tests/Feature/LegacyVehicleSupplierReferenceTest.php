<?php

namespace Tests\Feature;

use App\Console\Commands\ImportLegacyDatabase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

class LegacyVehicleSupplierReferenceTest extends TestCase
{
    public function test_migration_preserves_existing_vehicles_and_can_be_reversed(): void
    {
        Schema::create('vehicles', function (Blueprint $table): void {
            $table->id();
            $table->string('supplier_name');
        });
        DB::table('vehicles')->insert(['id' => 1, 'supplier_name' => 'Supplier']);
        $migration = require database_path('migrations/2026_10_27_120000_add_supplier_reference_to_vehicles_table.php');
        $migration->up();
        self::assertNull(DB::table('vehicles')->value('supplier_reference'));
        DB::table('vehicles')->update(['supplier_reference' => 'SUP-123']);
        $migration->up();
        self::assertSame('SUP-123', DB::table('vehicles')->value('supplier_reference'));
        $migration->down();
        self::assertSame(['id', 'supplier_name'], Schema::getColumnListing('vehicles'));
        self::assertSame('Supplier', DB::table('vehicles')->value('supplier_name'));
    }

    public function test_legacy_reference_is_mapped_and_schema_prepared_before_import(): void
    {
        $command = new ImportLegacyDatabase;
        $target = (new ReflectionMethod($command, 'columnName'))->invoke(
            $command, 'sys_dealer_vehicles', 'vehicleSupplierReference',
            ['data_type' => 'varchar'], 'vehicleId', 'vehicle',
        );
        self::assertSame('supplier_reference', $target);
        $paths = (new ReflectionMethod($command, 'preImportMigrationPaths'))->invoke($command);
        self::assertContains(database_path('migrations/2026_10_27_120000_add_supplier_reference_to_vehicles_table.php'), $paths);
        $report = json_decode(file_get_contents(database_path('schema/legacy_schema_map.json')), true);
        $map = collect($report['tables'])->firstWhere('source_table', 'sys_dealer_vehicles');
        self::assertSame('supplier_reference', $map['columns']['vehicleSupplierReference']);
    }
}
