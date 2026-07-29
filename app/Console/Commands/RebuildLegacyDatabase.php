<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RebuildLegacyDatabase extends Command
{
    protected $signature = 'legacy:rebuild
        {--source= : Override the legacy database name}
        {--target= : Override the target database name}
        {--map=database/schema/legacy_schema_map.json : Path for the generated mapping report}
        {--foreign-keys-report=database/schema/legacy_foreign_keys_report.json : Path for the foreign-key compatibility report}
        {--cleanup-report=database/schema/legacy_import_cleanup_report.json : Path for the cleanup summary}
        {--skip-generate-migrations : Reuse the existing generated migrations and reports}
        {--generate-models : Refresh the generated Eloquent models after a successful rebuild}';

    protected $description = 'Refresh the legacy mapping, regenerate strict-schema artifacts, and rebuild the Laravel target database.';

    public function handle(): int
    {
        $map = (string) $this->option('map');
        $foreignKeysReport = (string) $this->option('foreign-keys-report');
        $cleanupReport = (string) $this->option('cleanup-report');

        if (! $this->option('skip-generate-migrations')) {
            $this->info('Refreshing the legacy mapping from the source database.');

            $exitCode = $this->call('legacy:import', $this->importOptions(
                map: $map,
                foreignKeysReport: $foreignKeysReport,
                cleanupReport: $cleanupReport,
                extra: ['--dry-run' => true],
            ));

            if ($exitCode !== self::SUCCESS) {
                return $exitCode;
            }

            $this->info('Bootstrapping the transformed schema from the refreshed legacy map.');

            $exitCode = $this->call('legacy:import', $this->importOptions(
                map: $map,
                foreignKeysReport: $foreignKeysReport,
                cleanupReport: $cleanupReport,
                extra: [
                    '--fresh' => true,
                    '--schema-only' => true,
                    '--schema-source' => 'legacy',
                ],
            ));

            if ($exitCode !== self::SUCCESS) {
                return $exitCode;
            }

            $this->info('Generating migrations and strict foreign-key reports from the refreshed mapping.');
            $this->configureGenerationConnections();

            $exitCode = $this->call('legacy:generate-migrations', [
                '--map' => $map,
                '--report' => $foreignKeysReport,
            ]);

            if ($exitCode !== self::SUCCESS) {
                return $exitCode;
            }
        }

        $this->info('Rebuilding the target database from the generated migrations and the legacy source data.');

        $exitCode = $this->call('legacy:import', $this->importOptions(
            map: $map,
            foreignKeysReport: $foreignKeysReport,
            cleanupReport: $cleanupReport,
            extra: ['--fresh' => true],
        ));

        if ($exitCode !== self::SUCCESS) {
            return $exitCode;
        }

        if ($this->option('generate-models')) {
            $this->info('Refreshing generated Eloquent models.');

            $exitCode = $this->call('legacy:generate-models', [
                '--force' => true,
                '--map' => $map,
            ]);

            if ($exitCode !== self::SUCCESS) {
                return $exitCode;
            }
        }

        $this->info('Legacy rebuild completed successfully.');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, bool|string>  $extra
     * @return array<string, bool|string>
     */
    private function importOptions(string $map, string $foreignKeysReport, string $cleanupReport, array $extra = []): array
    {
        $options = [
            '--map' => $map,
            '--foreign-keys-report' => $foreignKeysReport,
            '--cleanup-report' => $cleanupReport,
        ];

        $source = (string) $this->option('source');
        $target = (string) $this->option('target');

        if ($source !== '') {
            $options['--source'] = $source;
        }

        if ($target !== '') {
            $options['--target'] = $target;
        }

        return array_merge($options, $extra);
    }

    private function configureGenerationConnections(): void
    {
        $source = (string) $this->option('source');
        $target = (string) $this->option('target');

        if ($source !== '') {
            config(['database.connections.legacy_mysql.database' => $source]);
            DB::purge('legacy_mysql');
        }

        if ($target !== '') {
            config(['database.connections.mysql.database' => $target]);
            DB::purge('mysql');
        }
    }
}
