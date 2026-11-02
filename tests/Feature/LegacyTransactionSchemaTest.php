<?php

namespace Tests\Feature;

use App\Console\Commands\ImportLegacyDatabase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

class LegacyTransactionSchemaTest extends TestCase
{
    public function test_new_columns_have_safe_defaults_and_preserve_imported_values_on_rerun(): void
    {
        foreach (['dealers', 'applied_costs', 'vehicle_types', 'overheads_transactions'] as $name) {
            Schema::create($name, fn (Blueprint $table) => $table->id());
            DB::table($name)->insert(['id' => 1]);
        }
        $migration = require database_path('migrations/2026_11_02_120000_prepare_legacy_transaction_fields.php');
        $migration->up();
        self::assertEquals(0, DB::table('dealers')->value('monthly_value'));
        $cost = DB::table('applied_costs')->first();
        self::assertEquals(0, $cost->is_supplier_invoice);
        self::assertSame('manual', $cost->source_type);
        self::assertEquals(0, $cost->source_id);
        self::assertSame('purchase', DB::table('overheads_transactions')->value('transaction_type'));
        self::assertNull(DB::table('vehicle_types')->value('xero_purchase_margin_code'));
        DB::table('dealers')->update(['monthly_value' => '123.45']);
        DB::table('applied_costs')->update(['is_supplier_invoice' => 1, 'source_type' => 'overhead', 'source_id' => 42]);
        DB::table('vehicle_types')->update(['xero_purchase_margin_code' => '310', 'xero_sales_qualifying_code' => '210']);
        $migration->up();
        self::assertEquals(123.45, DB::table('dealers')->value('monthly_value'));
        self::assertSame('overhead', DB::table('applied_costs')->value('source_type'));
        self::assertEquals(42, DB::table('applied_costs')->value('source_id'));
        self::assertSame('310', DB::table('vehicle_types')->value('xero_purchase_margin_code'));
        $migration->down();
        self::assertSame(['id'], Schema::getColumnListing('applied_costs'));
        self::assertSame(1, DB::table('dealers')->count());
    }

    public function test_all_new_legacy_fields_are_mapped_before_import(): void
    {
        $command = new ImportLegacyDatabase;
        $method = new ReflectionMethod($command, 'columnName');
        $map = collect(json_decode(file_get_contents(database_path('schema/legacy_schema_map.json')), true)['tables'])->keyBy('source_table');
        foreach ([
            ['sys_dealer', 'dealerMonthlyValue', 'monthly_value'],
            ['sys_dealer_applied_costs', 'appSupplierInvoice', 'is_supplier_invoice'],
            ['sys_dealer_applied_costs', 'appSourceType', 'source_type'],
            ['sys_dealer_applied_costs', 'appSourceId', 'source_id'],
            ['sys_dealer_vehicle_type', 'typeXeroPMarginCode', 'xero_purchase_margin_code'],
            ['sys_dealer_vehicle_type', 'typeXeroSMarginCode', 'xero_sales_margin_code'],
            ['sys_dealer_vehicle_type', 'typeXeroPQualifyingCode', 'xero_purchase_qualifying_code'],
            ['sys_dealer_vehicle_type', 'typeXeroSQualifyingCode', 'xero_sales_qualifying_code'],
            ['sys_dealer_overheads_transactions', 'transactType', 'transaction_type'],
        ] as [$table, $source, $target]) {
            self::assertSame($target, $method->invoke($command, $table, $source, ['data_type' => 'varchar'], null, null));
            self::assertSame($target, $map[$table]['columns'][$source]);
        }
        $paths = (new ReflectionMethod($command, 'preImportMigrationPaths'))->invoke($command);
        self::assertContains(str_replace('\\', '/', database_path('migrations/2026_11_02_120000_prepare_legacy_transaction_fields.php')), array_map(fn ($path) => str_replace('\\', '/', $path), $paths));
    }

    public function test_transaction_conversion_is_scoped_and_keeps_unrelated_rules_and_categories(): void
    {
        Schema::create('costs', function (Blueprint $table): void {
            $table->id();
            $table->integer('dealer_id');
            $table->string('category');
            $table->string('category_key');
        });
        Schema::create('vat_types', function (Blueprint $table): void {
            $table->id();
            $table->integer('dealer_id');
            $table->string('type');
            $table->text('cost_categories');
        });
        Schema::create('reports', function (Blueprint $table): void {
            $table->id();
            $table->integer('dealer_id');
            $table->text('rules');
        });
        $rules = [
            ['title' => 'Department', 'value' => 'overheads'],
            ['field' => 'Department', 'value' => ['overheads', 'Service Department']],
            ['title' => 'Description', 'value' => 'overheads'],
        ];
        foreach ([11, 12] as $dealerId) {
            DB::table('costs')->insert(['id' => $dealerId, 'dealer_id' => $dealerId, 'category' => 'Overheads', 'category_key' => 'overhead']);
            DB::table('vat_types')->insert(['id' => $dealerId, 'dealer_id' => $dealerId, 'type' => 'overheads', 'cost_categories' => '["overhead","reconditioning"]']);
            DB::table('reports')->insert(['id' => $dealerId, 'dealer_id' => $dealerId, 'rules' => json_encode($rules)]);
        }
        DB::table('costs')->insert(['id' => 13, 'dealer_id' => 11, 'category' => 'Transactions', 'category_key' => 'other']);
        DB::table('vat_types')->insert(['id' => 13, 'dealer_id' => 11, 'type' => 'purchases', 'cost_categories' => '["Transactions","transactions"]']);
        $migration = require database_path('migrations/2026_11_02_121000_normalize_legacy_transactions.php');
        $migration->up();
        $migration->up();
        self::assertSame('transactions', DB::table('costs')->where('id', 11)->value('category_key'));
        self::assertSame('transactions', DB::table('costs')->where('id', 13)->value('category_key'));
        self::assertSame('overhead', DB::table('costs')->where('id', 12)->value('category_key'));
        self::assertSame('transactions', DB::table('vat_types')->where('id', 11)->value('type'));
        self::assertSame('overheads', DB::table('vat_types')->where('id', 12)->value('type'));
        self::assertSame(['transactions', 'reconditioning'], json_decode(DB::table('vat_types')->where('id', 11)->value('cost_categories'), true));
        self::assertSame(['transactions'], json_decode(DB::table('vat_types')->where('id', 13)->value('cost_categories'), true));
        $converted = json_decode(DB::table('reports')->where('id', 11)->value('rules'), true);
        self::assertSame('transactions', $converted[0]['value']);
        self::assertSame(['transactions', 'Service Department'], $converted[1]['value']);
        self::assertSame('overheads', $converted[2]['value']);
        self::assertSame($rules, json_decode(DB::table('reports')->where('id', 12)->value('rules'), true));
    }
}
