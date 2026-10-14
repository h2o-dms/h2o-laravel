<?php

namespace App\Parts\Queries;

use App\ListViews\ListSorting;
use App\Models\Part;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class PartIndexQuery
{
    /**
     * @param  array{search?:string|null,status?:string|null,stock?:string|null,sort?:string|null,per_page?:int|null}  $filters
     */
    public function get(array $filters): LengthAwarePaginator
    {
        return $this->query($filters)->paginate((int) ($filters['per_page'] ?? 25))->withQueryString();
    }

    public function query(array $filters): Builder
    {
        $query = Part::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->with(['extra', 'lastSupplier'])
            ->withCount('inventoryMovements')
            ->withSum([
                'jobCardLines as booked_stock' => fn (Builder $query) => $query
                    ->whereHas('jobCard', fn (Builder $query) => $query
                        ->whereIn('status', ['active', 'awaiting approval'])),
            ], 'qty')
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $term = '%'.trim($search).'%';

                $query->where(function (Builder $query) use ($term): void {
                    $query
                        ->where('code', 'like', $term)
                        ->orWhere('name', 'like', $term)
                        ->orWhereHas('extra', fn (Builder $query) => $query
                            ->where('replacement_code', 'like', $term)
                            ->orWhere('bin_number', 'like', $term));
                });
            })
            ->when(
                $filters['status'] ?? 'active',
                fn (Builder $query, string $status): Builder => $query->where('status', $status),
            );

        match ($filters['stock'] ?? '') {
            'in_stock' => $query->where('stock', '>', 0),
            'out_of_stock' => $query->where('stock', '=', 0),
            'negative' => $query->where('stock', '<', 0),
            default => null,
        };

        if (! app(ListSorting::class)->apply($query, 'parts', $filters['sort'] ?? null)) {
            match ($filters['sort'] ?? 'code') {
                'description' => $query->orderBy('name')->orderBy('code'),
                'stock_high' => $query->orderByDesc('stock')->orderBy('code'),
                'stock_low' => $query->orderBy('stock')->orderBy('code'),
                'recently_bought' => $query->orderByDesc('last_bought')->orderBy('code'),
                default => $query->orderBy('code')->orderBy('id'),
            };
        }

        return $query;
    }
}
