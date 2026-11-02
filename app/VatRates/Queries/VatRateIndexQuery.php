<?php

namespace App\VatRates\Queries;

use App\ListViews\ListSorting;
use App\Models\VatType;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class VatRateIndexQuery
{
    /**
     * @param  array{search?:string|null,type?:string|null,scheme?:string|null,parts?:string|null,status?:string|null,sort?:string|null,per_page?:int|null}  $filters
     */
    public function get(array $filters): LengthAwarePaginator
    {
        return $this->query($filters)->paginate((int) ($filters['per_page'] ?? 25))->withQueryString();
    }

    public function query(array $filters): Builder
    {
        $query = VatType::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->withCount([
                'vehicles',
                'purchaseCosts',
                'salesCosts',
                'overheadCosts',
                'appliedCosts',
                'partRetailExtras',
                'partServiceExtras',
                'partPurchaseLines',
                'partSaleLines',
                'jobCardLines',
                'quoteLines',
                'saleExtras',
                'saleCharges',
                'saleFinancials',
                'overheadTransactionLines',
            ])
            ->when($filters['search'] ?? null, fn (Builder $query, string $search): Builder => $query
                ->where('name', 'like', '%'.trim($search).'%'))
            ->when(
                $filters['type'] ?? null,
                fn (Builder $query, string $type): Builder => $query->where('type', $type),
            )
            ->when(
                $filters['scheme'] ?? null,
                fn (Builder $query, string $scheme): Builder => $query->where('scheme', $scheme),
            )
            ->when($filters['parts'] ?? null, function (Builder $query, string $parts): void {
                match ($parts) {
                    'retail' => $query->where('parts', true)->where('parts_type', 'retail'),
                    'service' => $query->where('parts', true)->where('parts_type', 'service'),
                    'not_parts' => $query->where('parts', false),
                    default => null,
                };
            });

        if (($filters['status'] ?? 'active') === 'archived') {
            $query->whereIn('status', ['archived', 'inactive']);
        } else {
            $query->where('status', 'active');
        }

        if (! app(ListSorting::class)->apply($query, 'vat_rates', $filters['sort'] ?? null)) {
            match ($filters['sort'] ?? 'name') {
                'rate_high' => $query->orderByDesc('rate')->orderBy('name'),
                'rate_low' => $query->orderBy('rate')->orderBy('name'),
                'type' => $query->orderBy('type')->orderBy('scheme')->orderBy('name'),
                'newest' => $query->orderByDesc('id'),
                default => $query->orderBy('name')->orderBy('id'),
            };
        }

        return $query;
    }

    /** @return array{active:int,margin:int,parts:int,archived:int} */
    public function summary(): array
    {
        $query = VatType::query()->forCurrentDealer()->where('status', '!=', 'deleted');

        return [
            'active' => (clone $query)->where('status', 'active')->count(),
            'margin' => (clone $query)->where('status', 'active')->where('scheme', 'margin')->count(),
            'parts' => (clone $query)->where('status', 'active')->where('parts', true)->count(),
            'archived' => (clone $query)->whereIn('status', ['archived', 'inactive'])->count(),
        ];
    }
}
