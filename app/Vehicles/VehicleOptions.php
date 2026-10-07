<?php

namespace App\Vehicles;

use App\Models\Category;
use App\Models\Keyboard;
use App\Models\Option;
use App\Models\User;
use App\Models\VatType;
use App\Models\VehicleModel;
use App\Models\VehicleType;
use Illuminate\Database\Eloquent\Builder;

class VehicleOptions
{
    /** @return array<string, mixed> */
    public function forDealer(int $dealerId): array
    {
        return [
            'models' => VehicleModel::query()
                ->selectable()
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
                ->get(['id', 'name', 'rate', 'scheme'])
                ->map(fn (VatType $type): array => [
                    'id' => (int) $type->getKey(),
                    'name' => $type->name,
                    'rate' => (float) $type->rate,
                    'scheme' => $type->scheme,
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
            'salespeople' => User::query()
                ->forDealer($dealerId)
                ->where('status', 'active')
                ->where(function (Builder $query): void {
                    $query->whereRaw("LOWER(TRIM(COALESCE(permissions, ''))) IN (?, ?, ?, ?, ?)", [
                        'sales executive', 'sales manager', 'salesperson', 'administrator', 'super admin',
                    ])->orWhereRaw("LOWER(TRIM(COALESCE(type, ''))) IN (?, ?, ?)", [
                        'sales executive', 'sales manager', 'salesperson',
                    ]);
                })
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (User $user): array => [
                    'id' => (int) $user->getKey(),
                    'name' => $user->name,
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
            ->filter(fn (mixed $row): bool => is_array($row) && ($row['status'] ?? 'active') === 'active')
            ->pluck('name')
            ->filter(fn (mixed $name): bool => is_string($name) && trim($name) !== '')
            ->map(fn (string $name): string => trim($name))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }
}
