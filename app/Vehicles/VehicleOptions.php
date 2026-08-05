<?php

namespace App\Vehicles;

use App\Models\Category;
use App\Models\Keyboard;
use App\Models\Option;
use App\Models\VatType;
use App\Models\VehicleModel;
use App\Models\VehicleType;

class VehicleOptions
{
    /** @return array<string, mixed> */
    public function forDealer(int $dealerId): array
    {
        return [
            'models' => VehicleModel::query()
                ->orderBy('make')
                ->orderBy('name')
                ->get(['id', 'make', 'name'])
                ->map(fn (VehicleModel $model): array => [
                    'id' => (int) $model->getKey(),
                    'make' => $model->make,
                    'name' => $model->name,
                ]),
            'vehicle_types' => VehicleType::query()
                ->where('dealer_id', $dealerId)
                ->where('status', 'active')
                ->orderBy('name')
                ->orderBy('type')
                ->get(['id', 'type', 'name'])
                ->map(fn (VehicleType $type): array => [
                    'id' => (int) $type->getKey(),
                    'name' => $type->name ?: ucfirst($type->type),
                    'type' => $type->type,
                ]),
            'stock_lists' => Category::query()
                ->where('dealer_id', $dealerId)
                ->orderBy('order')
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (Category $category): array => [
                    'id' => (int) $category->getKey(),
                    'name' => $category->name,
                ]),
            'vat_types' => VatType::query()
                ->where('dealer_id', $dealerId)
                ->where('status', 'active')
                ->where('type', 'purchases')
                ->where('parts', 0)
                ->orderBy('name')
                ->get(['id', 'name', 'rate'])
                ->map(fn (VatType $type): array => [
                    'id' => (int) $type->getKey(),
                    'name' => $type->name,
                    'rate' => (float) $type->rate,
                ]),
            'keyboards' => Keyboard::query()
                ->where('dealer_id', $dealerId)
                ->where('status', 'active')
                ->orderBy('name')
                ->get(['id', 'name', 'positions'])
                ->map(fn (Keyboard $keyboard): array => [
                    'id' => (int) $keyboard->getKey(),
                    'name' => $keyboard->name,
                    'positions' => (int) $keyboard->positions,
                ]),
            'fuel_types' => $this->namedOptionValues('fuel types'),
            'body_types' => $this->namedOptionValues('body types'),
        ];
    }

    /** @return array<int, string> */
    private function namedOptionValues(string $title): array
    {
        $value = Option::query()->where('title', $title)->value('value');
        $decoded = json_decode((string) $value, true);

        if (! is_array($decoded)) {
            return [];
        }

        return collect($decoded)
            ->pluck('name')
            ->filter(fn (mixed $name): bool => is_string($name) && trim($name) !== '')
            ->map(fn (string $name): string => trim($name))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }
}
