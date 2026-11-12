<?php

namespace App\Vehicles;

use App\Models\Option;
use Illuminate\Support\Collection;

final class VehicleCatalogueTypes
{
    public const TITLES = ['fuels' => 'fuel types', 'bodies' => 'body types'];

    public function active(string $kind, array $dealerTypes): Collection
    {
        $global = json_decode((string) Option::query()->where('title', self::TITLES[$kind])->value('value'), true);

        return collect($dealerTypes[$kind] ?? [])->concat(is_array($global) ? $global : [])
            ->filter(fn ($row) => is_array($row) && is_string($row['name'] ?? null)
                && trim($row['name']) !== '' && ($row['status'] ?? 'active') === 'active')
            ->map(fn (array $row) => ['name' => trim($row['name']), 'motorcheck' => is_scalar($row['motorcheck'] ?? null) ? (string) $row['motorcheck'] : '']);
    }

    public function names(string $kind, array $dealerTypes): array
    {
        return $this->active($kind, $dealerTypes)->pluck('name')->unique(fn (string $name) => mb_strtolower($name))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }

    public function match(string $kind, string $value, array $dealerTypes): string
    {
        if ($value === '') {
            return '';
        }

        $normalized = mb_strtolower(trim($value));
        $match = $this->active($kind, $dealerTypes)->first(fn (array $row) => in_array($normalized, self::aliases($row), true));

        return $match['name'] ?? $value;
    }

    public static function aliases(array $row): array
    {
        return array_unique(array_filter([
            ...array_map('trim', explode(',', mb_strtolower($row['motorcheck'] ?? ''))),
            mb_strtolower(trim($row['name'])),
        ], fn (string $value) => $value !== ''));
    }
}
