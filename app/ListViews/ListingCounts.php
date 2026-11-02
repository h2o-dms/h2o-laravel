<?php

namespace App\ListViews;

use Illuminate\Database\Eloquent\Builder;

final class ListingCounts
{
    public static function group(Builder $query, string $column): array
    {
        $counts = $query->toBase()->reorder()->select($column)->selectRaw('COUNT(*) total')->groupBy($column)->pluck('total', $column)->map(fn ($count) => (int) $count)->all();

        return ['all' => array_sum($counts)] + $counts;
    }
}
