<?php

namespace App\Reports;

use Illuminate\Support\Facades\File;
use Illuminate\Support\LazyCollection;
use PDO;

final class ReportRowSort
{
    public static function rows(iterable $rows, array $column, string $direction): LazyCollection
    {
        return LazyCollection::make(function () use ($rows, $column, $direction): \Generator {
            File::ensureDirectoryExists(storage_path('framework/cache'));
            $path = tempnam(storage_path('framework/cache'), 'report-sort-');
            if ($path === false) {
                throw new \RuntimeException('Unable to prepare report sorting.');
            }
            $database = $insert = $result = null;
            try {
                chmod($path, 0600);
                $database = new PDO('sqlite:'.$path, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                $database->exec('PRAGMA journal_mode=OFF; PRAGMA cache_size=-2048; PRAGMA temp_store=FILE; CREATE TABLE rows (id INTEGER PRIMARY KEY, value, payload TEXT NOT NULL)');
                $insert = $database->prepare('INSERT INTO rows (value, payload) VALUES (?, ?)');
                $database->beginTransaction();
                foreach ($rows as $row) {
                    $value = $row[$column['key']] ?? null;
                    $value = $value === '' ? null : $value;
                    if ($value !== null && in_array($column['type'], ['money', 'number', 'hours', 'percentage'], true)) {
                        $value = (float) $value;
                    }
                    if ($value !== null && $column['type'] === 'date') {
                        $date = \DateTimeImmutable::createFromFormat('!d/m/Y', (string) $value);
                        $value = $date ? $date->getTimestamp() : (strtotime((string) $value) ?: null);
                    }
                    $insert->execute([$value, json_encode($row, JSON_THROW_ON_ERROR)]);
                }
                $database->commit();
                $order = $direction === 'desc' ? 'DESC' : 'ASC';
                $numeric = in_array($column['type'], ['money', 'number', 'hours', 'percentage', 'date'], true);
                $expression = $numeric ? 'CAST(value AS REAL)' : 'value COLLATE NOCASE';
                $result = $database->query("SELECT payload FROM rows ORDER BY value IS NULL, {$expression} {$order}, id");
                while ($payload = $result->fetchColumn()) {
                    yield json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
                }
            } finally {
                $result = $insert = $database = null;
                unlink($path);
            }
        });
    }
}
