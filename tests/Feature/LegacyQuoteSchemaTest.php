<?php

namespace Tests\Feature;

use App\Console\Commands\ImportLegacyDatabase;
use App\Models\Quote;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use ReflectionProperty;
use Tests\TestCase;

class LegacyQuoteSchemaTest extends TestCase
{
    public function test_existing_quotes_default_to_sales_and_round_trip_legacy_metadata(): void
    {
        Schema::create('quotes', function (Blueprint $table): void {
            $table->id();
        });
        DB::table('quotes')->insert(['id' => 1]);

        $migration = require database_path('migrations/2026_10_05_000000_prepare_legacy_quote_types_and_conversions.php');
        $migration->up();

        $quote = Quote::query()->findOrFail(1);
        self::assertSame('sales', $quote->type);
        self::assertNull($quote->converted_type);
        self::assertNull($quote->converted_id);
        self::assertNull($quote->trade_in);

        $tradeIn = ['reg' => '161D1234', 'make' => 'Toyota', 'mileage' => 123000];
        DB::table('quotes')->where('id', 1)->update([
            'type' => 'service',
            'converted_type' => 'job',
            'converted_id' => 123,
            'trade_in' => json_encode($tradeIn),
        ]);

        // Source-based imports already have the columns when migrations run.
        $migration->up();
        $quote->refresh();
        self::assertSame('service', $quote->type);
        self::assertSame('job', $quote->converted_type);
        self::assertSame(123, $quote->converted_id);
        self::assertSame($tradeIn, $quote->trade_in);
        $quote->timestamps = false;
        $quote->trade_in = [...$tradeIn, 'colour' => 'Blue'];
        $quote->save();
        self::assertSame('Blue', $quote->refresh()->trade_in['colour']);

        $migration->down();
        self::assertSame(['id'], Schema::getColumnListing('quotes'));
        self::assertSame(1, DB::table('quotes')->count());
    }

    public function test_legacy_quote_fields_are_mapped_and_prepared_before_importing_rows(): void
    {
        $command = new ImportLegacyDatabase;
        $mappings = (new ReflectionProperty($command, 'legacyColumnOverrides'))->getValue($command);
        $report = json_decode(file_get_contents(database_path('schema/legacy_schema_map.json')), true);
        $quoteMap = collect($report['tables'])->firstWhere('source_table', 'sys_dealer_quotes');

        foreach ([
            'quoteType' => 'type',
            'quoteConvertType' => 'converted_type',
            'quoteConvertId' => 'converted_id',
            'quoteTradeIn' => 'trade_in',
        ] as $source => $target) {
            self::assertSame($target, $mappings['sys_dealer_quotes.'.$source]);
            self::assertSame($target, $quoteMap['columns'][$source]);
        }

        $paths = (new ReflectionMethod($command, 'preImportMigrationPaths'))->invoke($command);
        self::assertContains(
            database_path('migrations/2026_10_05_000000_prepare_legacy_quote_types_and_conversions.php'),
            $paths,
        );
    }
}
