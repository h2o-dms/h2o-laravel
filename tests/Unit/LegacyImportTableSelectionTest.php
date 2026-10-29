<?php

namespace Tests\Unit;

use App\Console\Commands\ImportLegacyDatabase;
use PDO;
use PDOStatement;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class LegacyImportTableSelectionTest extends TestCase
{
    public function test_audit_tables_and_historical_contact_backups_are_not_imported(): void
    {
        $tables = $this->createMock(PDOStatement::class);
        $tables->method('fetchAll')->willReturn(array_map(
            static fn (string $name): array => ['table_name' => $name],
            ['sys_dealer', 'tmp_internal_warranty_applied_costs', 'tmp_internal_warranty_job_parts', 'tmp_internal_warranty_sales_review', 'sys_dealer_contacts_2024-06-19'],
        ));
        $columns = $this->createMock(PDOStatement::class);
        $columns->method('fetchAll')->willReturn([]);
        $count = $this->createMock(PDOStatement::class);
        $count->method('fetch')->willReturn(['aggregate' => 108]);
        $pdo = $this->createMock(PDO::class);
        $pdo->method('prepare')->willReturnCallback(
            static fn (string $sql): PDOStatement => str_contains($sql, 'information_schema.TABLES') ? $tables : $columns,
        );
        $pdo->expects(self::once())->method('query')
            ->with('SELECT COUNT(*) AS aggregate FROM `snapshot`.`sys_dealer`')->willReturn($count);

        $result = (new ReflectionMethod(ImportLegacyDatabase::class, 'legacyTables'))
            ->invoke(new ImportLegacyDatabase, $pdo, 'snapshot');

        self::assertSame([['table' => 'sys_dealer', 'rows' => 108, 'columns' => []]], $result);
    }
}
