<?php

namespace App\Analytics;

use App\Models\Dealer;
use App\Models\VehicleType;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class RetailSalesSettings
{
    public readonly array $categoryIds;

    public readonly bool $includeSubsidy;

    public readonly array $reconditioningCategoryIds;

    private readonly array $costIds;

    public function __construct(private readonly int $dealerId, bool $useSelectedCategories = true)
    {
        $settings = Dealer::query()->find($dealerId)?->dashboard_settings ?? [];
        $this->categoryIds = ($useSelectedCategories ? array_map('intval', $settings['retailCategories'] ?? []) : []) ?: VehicleType::query()->forDealer($dealerId)
            ->where('status', '!=', 'deleted')->get(['id', 'type'])
            ->filter(fn (VehicleType $category) => (bool) ($settings['vehicleTypes'][strtolower(trim((string) $category->type))]['include_retail_average'] ?? true))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->includeSubsidy = ! array_key_exists('retailFinanceSubsidy', $settings) || (bool) $settings['retailFinanceSubsidy'];
        $this->reconditioningCategoryIds = array_map('intval', $settings['reconditioningCategories'] ?? []);
        $this->costIds = array_filter(array_map('intval', $settings['retailCostIds'] ?? []));
    }

    public function excludedCosts(): Builder
    {
        return DB::table('applied_costs')->where('dealer_id', $this->dealerId)->where('status', 'active')
            ->whereIn('cost_id', $this->costIds)->groupBy('vehicle_id')->selectRaw('vehicle_id, SUM(amount) amount');
    }
}
