<?php

namespace App\Reports;

use Illuminate\Support\Carbon;
use RuntimeException;

final class ReportCsv
{
    /** @param resource $stream Returns the number of data rows written. */
    public function write($stream, array $result, ?callable $progress = null): int
    {
        if (fwrite($stream, "\xEF\xBB\xBF") === false) {
            throw new RuntimeException('Unable to write CSV.');
        }
        $this->line($stream, array_map(fn ($label) => $this->value($label), array_column($result['columns'], 'label')));
        $count = 0;
        foreach ($result['rows'] as $row) {
            $this->line($stream, array_map(fn ($column) => $this->value($row[$column['key']] ?? null, $column['type'] ?? null), $result['columns']));
            $count++;
            if ($progress && $count % 1000 === 0) {
                $progress($count);
            }
        }
        if ($result['summary'] !== []) {
            $this->line($stream, []);
            $this->line($stream, ['Summary', 'Value']);
            foreach ($result['summary'] as $item) {
                $this->line($stream, [$this->value($item['label']), $this->value($item['value'])]);
            }
        }
        if ($result['truncated']) {
            $this->line($stream, []);
            $this->line($stream, ['Warning', 'Export limited to the first '.number_format($result['row_limit']).' rows.']);
        }

        return $count;
    }

    private function line($stream, array $cells): void
    {
        if (fputcsv($stream, $cells, ',', '"', '', "\r\n") === false) {
            throw new RuntimeException('Unable to write CSV.');
        }
    }

    private function value(mixed $value, ?string $type = null): mixed
    {
        if ($type === 'date' && is_scalar($value) && trim((string) $value) !== '') {
            try {
                $value = Carbon::parse((string) $value)->format('d/m/Y');
            } catch (\Throwable) {
                // Keep malformed imported dates visible.
            }
        }
        if (is_string($value) && preg_match('/^[\x00-\x20]*[=+\-@]/', $value)) {
            return "'{$value}";
        }

        return $value;
    }
}
