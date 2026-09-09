<?php

namespace App\Reports;

use App\Analytics\DateRange;
use App\Models\Report;

final class ReportRules
{
    /** @var array<int, array<string, mixed>> */
    private array $rules;

    public function __construct(Report|array $source)
    {
        $raw = $source instanceof Report ? $source->rules : $source;
        $this->rules = collect($this->arrayValue($raw))
            ->filter(fn (mixed $rule): bool => is_array($rule))
            ->map(fn (array $rule): array => $rule)
            ->values()
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    public function all(): array
    {
        return $this->rules;
    }

    /** @param string|array<int, string> $names */
    public function has(string|array $names): bool
    {
        return $this->matching($names) !== [];
    }

    /** @param string|array<int, string> $names @return array<int, mixed> */
    public function values(string|array $names): array
    {
        $values = [];

        foreach ($this->matching($names) as $rule) {
            $raw = $rule['value'] ?? null;
            $items = is_array($raw) ? $raw : [$raw];
            array_walk_recursive($items, function (mixed $value) use (&$values): void {
                if ($value !== null && $value !== '') {
                    $values[] = $value;
                }
            });
        }

        return array_values(array_unique($values, SORT_REGULAR));
    }

    /** @param string|array<int, string> $names */
    public function first(string|array $names, mixed $default = null): mixed
    {
        return $this->values($names)[0] ?? $default;
    }

    /**
     * Read legacy paired date rules such as >= / <= and the newer between shape.
     * Explicit screen filters take precedence over the saved definition.
     *
     * @param  string|array<int, string>  $names
     */
    public function dateRange(
        string|array $names,
        ?string $from = null,
        ?string $to = null,
        ?DateRange $fallback = null,
    ): DateRange {
        foreach ($this->matching($names) as $rule) {
            $operator = strtolower(trim((string) ($rule['operator'] ?? $rule['option'] ?? '=')));
            $value = $rule['value'] ?? null;

            if ($operator === 'between') {
                $from ??= $this->scalarDate($rule['value_from'] ?? (is_array($value) ? ($value[0] ?? null) : null));
                $to ??= $this->scalarDate($rule['value_to'] ?? (is_array($value) ? ($value[1] ?? null) : null));
            } elseif (in_array($operator, ['>=', '>'], true)) {
                $from ??= $this->scalarDate($value);
            } elseif (in_array($operator, ['<=', '<'], true)) {
                $to ??= $this->scalarDate($value);
            } elseif ($operator === '=') {
                $date = $this->scalarDate($value);
                $from ??= $date;
                $to ??= $date;
            }
        }

        if ($from === null && $to === null && $fallback) {
            return $fallback;
        }

        return DateRange::make(
            $from ?? $to ?? $fallback?->from->toDateString(),
            $to ?? $from ?? $fallback?->to->toDateString(),
        );
    }

    /** @param string|array<int, string> $names @return array<int, array<string, mixed>> */
    private function matching(string|array $names): array
    {
        $normalized = collect((array) $names)->map(fn (string $name): string => $this->normalize($name));

        return collect($this->rules)->filter(function (array $rule) use ($normalized): bool {
            $identifier = (string) ($rule['field'] ?? $rule['title'] ?? '');

            return $normalized->contains($this->normalize($identifier));
        })->values()->all();
    }

    private function normalize(string $value): string
    {
        $decoded = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower(trim($decoded))));
    }

    private function scalarDate(mixed $value): ?string
    {
        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }

    /** @return array<int, mixed> */
    private function arrayValue(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (! is_string($value) || trim($value) === '') {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }
}
