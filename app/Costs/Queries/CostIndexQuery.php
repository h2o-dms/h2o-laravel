<?php

namespace App\Costs\Queries;

use App\ListViews\ListSorting;
use App\Models\Cost;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class CostIndexQuery
{
    /**
     * @param  array{search?:string|null,category?:string|null,status?:string|null,sort?:string|null,per_page?:int|null}  $filters
     */
    public function get(array $filters): LengthAwarePaginator
    {
        return $this->query($filters)->paginate((int) ($filters['per_page'] ?? 25))->withQueryString();
    }

    public function query(array $filters): Builder
    {
        $query = Cost::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->with(['purchaseVatType', 'salesVatType', 'overheadVatType'])
            ->withCount('appliedCosts')
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $term = '%'.trim($search).'%';

                $query->where(function (Builder $query) use ($term): void {
                    $query
                        ->where('name', 'like', $term)
                        ->orWhere('description', 'like', $term)
                        ->orWhere('xero_code', 'like', $term);
                });
            })
            ->when(
                $filters['category'] ?? null,
                fn (Builder $query, string $category): Builder => $query->where('category_key', $category),
            )
            ->when(
                $filters['status'] ?? 'active',
                fn (Builder $query, string $status): Builder => $query->where('status', $status),
            );

        if (! app(ListSorting::class)->apply($query, 'costs', $filters['sort'] ?? null)) {
            match ($filters['sort'] ?? 'name') {
                'newest' => $query->orderByDesc('id'),
                'amount_high' => $query->orderByDesc('default_amount')->orderBy('name'),
                'amount_low' => $query->orderBy('default_amount')->orderBy('name'),
                default => $query->orderBy('name')->orderBy('id'),
            };
        }

        return $query;
    }
}
