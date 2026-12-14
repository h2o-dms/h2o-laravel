<?php

namespace App\Analytics;

use App\Models\JobCardPipeline;
use App\Models\JobCardWorkCategory;
use App\Models\User;
use App\Models\VehicleType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class DashboardOptions
{
    /** @return array<string, mixed> */
    public function for(int $dealerId): array
    {
        return [
            'salespeople' => $this->users($dealerId, ['sales executive', 'sales manager']),
            'technicians' => $this->users($dealerId, ['technician']),
            'vehicle_types' => VehicleType::query()->where('dealer_id', $dealerId)->where('status', 'active')
                ->orderBy('name')->get()->map(fn (VehicleType $type): array => [
                    'id' => (int) $type->getKey(),
                    'label' => $type->name ?: ucfirst((string) $type->type),
                ]),
            'fuel_types' => DB::table('vehicle_extras as ve')->join('vehicles as v', 'v.id', '=', 've.id')
                ->where('v.dealer_id', $dealerId)->whereNotNull('ve.fuel')->where('ve.fuel', '!=', '')
                ->distinct()->orderBy('ve.fuel')->pluck('ve.fuel')->values(),
            'work_categories' => JobCardWorkCategory::query()->availableToDealer($dealerId)->where('status', 'active')->where(fn ($query) => $query->whereNull('job_status')->orWhere('job_status', 'active'))
                ->get()->map(fn (JobCardWorkCategory $category): array => [
                    'id' => (int) $category->getKey(),
                    'label' => $category->name,
                ]),
            'closed_pipelines' => JobCardWorkCategory::query()->closedPipelines()->orderBy('name')
                ->get(['id', 'name'])->map(fn ($category) => ['id' => (int) $category->id, 'label' => $category->name]),
            'pipelines' => JobCardPipeline::query()->where('dealer_id', $dealerId)->where('status', 'active')
                ->orderByDesc('is_default')->orderBy('id')->orderBy('name')->get()->map(fn (JobCardPipeline $pipeline): array => [
                    'id' => (int) $pipeline->getKey(),
                    'label' => $pipeline->name,
                ]),
        ];
    }

    private function users(int $dealerId, array $roles): mixed
    {
        return User::query()->where('dealer_id', $dealerId)->where('status', 'active')
            ->where(function (Builder $query) use ($roles): void {
                $query->whereIn(DB::raw("LOWER(TRIM(COALESCE(type, '')))"), $roles)
                    ->orWhereIn(DB::raw("LOWER(TRIM(COALESCE(permissions, '')))"), $roles);
            })->orderBy('name')->get()->map(fn (User $user): array => [
                'id' => (int) $user->getKey(),
                'label' => $user->name,
            ]);
    }
}
