<?php

namespace App\Exports;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ListingExcel
{
    public static function checkSize(Builder $query, int $columnCount = 12): void
    {
        $limit = min(50000, intdiv(200000, max(1, $columnCount)));
        if ((clone $query)->reorder()->count() > $limit) {
            throw ValidationException::withMessages(['export' => 'This export exceeds '.number_format($limit).' records for these columns. Narrow the filters and try again.']);
        }
    }

    public static function query(Builder $query, callable $format, array $view): StreamedResponse
    {
        self::checkSize($query, count($view['selected_columns']));

        return self::rows($query->lazy(500)->map($format), $view['selected_columns'], $view['listing_label']);
    }

    /** @param iterable<array> $records */
    public static function rows(iterable $records, array $columns, string $title): StreamedResponse
    {
        $rows = (function () use ($records, $columns) {
            yield array_column($columns, 'label');
            foreach ($records as $record) {
                yield array_map(fn (array $column) => self::value($record, $column['key']), $columns);
            }
        })();

        return ExcelDownload::response(str($title)->slug().'-'.now()->format('Y-m-d').'.xlsx', [$title => $rows]);
    }

    private static function value(array $record, string $key): mixed
    {
        $source = match ($key) {
            'vehicle', 'contact' => array_key_exists($key, $record) ? $key : 'display_name',
            'role' => 'type', 'address' => 'address_text',
            'category' => array_key_exists('category', $record) ? 'category' : 'vehicle_category',
            'mileage' => 'odometer', 'purchased' => 'date_bought',
            default => $key,
        };
        $value = $record['custom_fields'][$key] ?? $record[$source] ?? null;
        if ($key === 'role') {
            $value = ['customer' => 'Customer', 'supplier' => 'Supplier', 'both' => 'Customer & supplier'][$value] ?? $value;
        }
        if ($key === 'mileage' && $value !== null) {
            $value .= ' '.($record['odometer_type'] ?? '');
        }
        if (is_array($value) && isset($value['label'])) {
            return $value['label'];
        }
        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }
        if (is_array($value)) {
            return implode(', ', array_map(fn ($item) => is_array($item) ? ($item['label'] ?? '') : (string) $item, $value));
        }
        if ($value === null || $value === '') {
            return '';
        }
        if (in_array($key, ['date', 'date_sold', 'purchased', 'created_at', 'document_date', 'date_bought', 'sale_date', 'last_order', 'last_sale', 'completed_date'], true)) {
            return CarbonImmutable::parse($value)->timezone(config('h2o.display_timezone'))->format('d/m/Y');
        }
        if (preg_match('/(?:price|cost|total|amount|^balance_due$|^stock$|^line_count$|^days_in_stock$|^vat$|^discount$|profit$)/', $key) && is_numeric($value)) {
            return (float) $value;
        }

        return $value;
    }
}
