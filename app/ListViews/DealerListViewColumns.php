<?php

namespace App\ListViews;

use App\Models\CustomField;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class DealerListViewColumns
{
    /** @var array<string, Collection<int, CustomField>> */
    private array $customFields = [];

    public function __construct(private readonly ListViewRegistry $registry) {}

    /** @return array<int, array{key:string, label:string, group:string}> */
    public function available(int $dealerId, string $listingKey): array
    {
        return [
            ...$this->registry->columns($listingKey),
            ...$this->customFields($dealerId, $listingKey)
                ->map(fn (CustomField $field): array => [
                    'key' => $this->customFieldKey($field),
                    'label' => $field->name,
                    'group' => 'Custom fields',
                ])
                ->all(),
        ];
    }

    /**
     * @param  array<int, mixed>  $columns
     * @return array<int, string>
     */
    public function normalize(int $dealerId, string $listingKey, array $columns): array
    {
        $customAliases = [];

        foreach ($this->customFields($dealerId, $listingKey) as $field) {
            $key = $this->customFieldKey($field);
            $customAliases[$this->normalizeLabel($key)] = $key;
            $customAliases[$this->normalizeLabel($field->name)] ??= $key;
        }

        return collect($columns)
            ->filter(fn (mixed $column): bool => is_string($column))
            ->map(function (string $column) use ($customAliases, $listingKey): ?string {
                $staticColumn = $this->registry->normalizeColumns($listingKey, [$column]);

                return $staticColumn[0] ?? $customAliases[$this->normalizeLabel($column)] ?? null;
            })
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>|null  $legacyValues
     * @return array<string, string|null>
     */
    public function values(int $dealerId, string $listingKey, ?array $legacyValues): array
    {
        $legacyValues ??= [];
        $normalizedValues = collect($legacyValues)
            ->mapWithKeys(fn (mixed $value, mixed $key): array => [
                $this->normalizeLabel((string) $key) => $value,
            ]);

        return $this->customFields($dealerId, $listingKey)
            ->mapWithKeys(function (CustomField $field) use ($legacyValues, $normalizedValues): array {
                $value = array_key_exists($field->name, $legacyValues)
                    ? $legacyValues[$field->name]
                    : $normalizedValues->get($this->normalizeLabel($field->name));

                return [$this->customFieldKey($field) => $this->displayValue($value)];
            })
            ->all();
    }

    /** @return Collection<int, CustomField> */
    private function customFields(int $dealerId, string $listingKey): Collection
    {
        $cacheKey = "{$dealerId}:{$listingKey}";

        return $this->customFields[$cacheKey] ??= CustomField::query()
            ->where('dealer_id', $dealerId)
            ->where('status', 'active')
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'section'])
            ->filter(fn (CustomField $field): bool => $this->registry->canonicalKey($field->section) === $listingKey)
            ->values();
    }

    private function customFieldKey(CustomField $field): string
    {
        return "custom_field_{$field->getKey()}";
    }

    private function normalizeLabel(string $value): string
    {
        return (string) Str::of($value)
            ->ascii()
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/', ' ')
            ->squish();
    }

    private function displayValue(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $encoded === false ? null : $encoded;
    }
}
