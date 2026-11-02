<?php

namespace App\Targets;

use App\Models\JobCardWorkCategory;
use App\Models\User;
use App\Models\VehicleType;
use App\Users\DealerUserRole;
use Illuminate\Support\Facades\DB;

final class TargetDimensionCatalog
{
    /**
     * @return array{
     *     split_label:string,
     *     user_label:string,
     *     splits:array<int, array{id:int,label:string}>,
     *     users:array<int, array{id:int,label:string}>
     * }
     */
    public function for(TargetMetric $metric, int $dealerId): array
    {
        if (in_array($metric->type(), ['sales', 'stock'], true)) {
            return [
                'split_label' => 'Vehicle Category',
                'user_label' => 'Salesperson',
                'splits' => $metric->hasScope('category') ? VehicleType::query()
                    ->where('dealer_id', $dealerId)
                    ->where('status', 'active')
                    ->when($metric->type() === 'stock', fn ($query) => $query->where('include_current_stock_calc', true))
                    ->orderBy('name')
                    ->orderBy('type')
                    ->get()
                    ->map(fn (VehicleType $category): array => [
                        'id' => (int) $category->getKey(),
                        'label' => $category->name ?: ucfirst((string) $category->type),
                    ])->all() : [],
                'users' => $metric->hasScope('salesperson') ? $this->usersForRoles($dealerId, [
                    DealerUserRole::SalesExecutive,
                    DealerUserRole::SalesManager,
                ]) : [],
            ];
        }

        $categoryOrder = array_flip(JobCardWorkCategory::CANONICAL_NAMES);
        $workCategories = JobCardWorkCategory::query()
            ->canonical()
            ->where('status', 'active')
            ->get()
            ->sortBy(fn (JobCardWorkCategory $category): int => $categoryOrder[$category->name] ?? 999)
            ->values();

        return [
            'split_label' => 'Job Card Category',
            'user_label' => 'Technician',
            'splits' => $metric->hasScope('pipeline') ? $workCategories->map(fn (JobCardWorkCategory $category): array => [
                'id' => (int) $category->getKey(),
                'label' => $category->name,
            ])->all() : [],
            'users' => $metric->hasScope('technician')
                ? $this->usersForRoles($dealerId, [DealerUserRole::Technician])
                : [],
        ];
    }

    private function usersForRoles(int $dealerId, array $roles): array
    {
        $roleValues = array_map(static fn (DealerUserRole $role): string => $role->value, $roles);

        return User::query()
            ->where('dealer_id', $dealerId)
            ->where('status', 'active')
            ->whereIn(
                DB::raw("LOWER(TRIM(COALESCE(NULLIF(type, ''), permissions)))"),
                $roleValues,
            )
            ->orderBy('name')
            ->get()
            ->map(fn (User $user): array => [
                'id' => (int) $user->getKey(),
                'label' => $user->name,
            ])->all();
    }
}
