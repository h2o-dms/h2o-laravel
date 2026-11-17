<?php

namespace Tests\Feature;

use App\Console\Commands\ImportLegacyDatabase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

final class LegacyPipelineSchemaTest extends TestCase
{
    public function test_pipeline_fields_preserve_imported_values_and_backfill_missing_order(): void
    {
        Schema::create('job_card_pipelines', fn (Blueprint $table) => $table->id());
        Schema::create('leads', fn (Blueprint $table) => $table->id());
        DB::table('job_card_pipelines')->insert(['id' => 12]);
        DB::table('leads')->insert(['id' => 10]);

        $schema = require database_path('migrations/2026_11_17_120000_add_pipeline_fields_to_pipelines_and_leads.php');
        $schema->up();
        $this->assertDatabaseHas('job_card_pipelines', ['id' => 12, 'entity' => 'jobcard', 'board' => null, 'colour' => null, 'display_order' => 0]);
        $this->assertDatabaseHas('leads', ['id' => 10, 'pipeline_id' => null, 'pipeline_order' => 0]);
        DB::table('job_card_pipelines')->insert(['id' => 13, 'entity' => 'lead', 'board' => 'sales', 'colour' => '#006170', 'display_order' => 2]);
        DB::table('leads')->insert(['id' => 11, 'pipeline_id' => 13, 'pipeline_order' => 4]);

        $schema->up();
        $backfill = require database_path('migrations/2026_11_17_120100_backfill_pipeline_display_order.php');
        $backfill->up();
        $this->assertDatabaseHas('job_card_pipelines', ['id' => 12, 'display_order' => 12]);
        $this->assertDatabaseHas('job_card_pipelines', ['id' => 13, 'entity' => 'lead', 'board' => 'sales', 'colour' => '#006170', 'display_order' => 2]);
        $this->assertDatabaseHas('leads', ['id' => 11, 'pipeline_id' => 13, 'pipeline_order' => 4]);

        $schema->down();
        self::assertSame(['id'], Schema::getColumnListing('job_card_pipelines'));
        self::assertSame(['id'], Schema::getColumnListing('leads'));
        $this->assertDatabaseCount('job_card_pipelines', 2);
        $this->assertDatabaseCount('leads', 2);
    }

    public function test_legacy_pipeline_fields_are_mapped_before_import(): void
    {
        $command = new ImportLegacyDatabase;
        $columnName = new ReflectionMethod($command, 'columnName');
        $report = collect(json_decode(file_get_contents(database_path('schema/legacy_schema_map.json')), true)['tables'])->keyBy('source_table');
        $mappings = [
            'sys_dealer_job_cards_pipelines' => ['pipelineEntity' => 'entity', 'pipelineBoard' => 'board', 'pipelineColour' => 'colour', 'pipelineOrder' => 'display_order'],
            'sys_dealer_leads' => ['leadPipeline' => 'pipeline_id', 'leadPipelineOrder' => 'pipeline_order'],
        ];

        foreach ($mappings as $table => $columns) {
            foreach ($columns as $source => $target) {
                self::assertSame($target, $columnName->invoke($command, $table, $source, [], null, null));
                self::assertSame($target, $report[$table]['columns'][$source]);
            }
        }

        $paths = (new ReflectionMethod($command, 'preImportMigrationPaths'))->invoke($command);
        self::assertContains(database_path('migrations/2026_11_17_120000_add_pipeline_fields_to_pipelines_and_leads.php'), $paths);
        self::assertNotContains(database_path('migrations/2026_11_17_120100_backfill_pipeline_display_order.php'), $paths);
    }
}
