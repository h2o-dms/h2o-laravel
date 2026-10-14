<?php

namespace App\Quotes\Queries;

use App\ListViews\ListSorting;
use App\Models\Quote;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class QuoteIndexQuery
{
    /** @param array<string, mixed> $filters */
    public function get(array $filters): LengthAwarePaginator
    {
        $query = Quote::query()
            ->forCurrentDealer()
            ->with('createdBy:id,name')
            ->withCount(['documents', 'quoteLines'])
            ->when($filters['type'] ?? null, fn (Builder $query, string $type): Builder => $query->where('type', $type))
            ->when(
                $filters['lead_id'] ?? null,
                fn (Builder $query, int|string $leadId): Builder => $query->where('lead_id', $leadId),
            )
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $search = trim($search);
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('lead_name', 'like', "%{$search}%")
                        ->orWhere('xero_id', 'like', "%{$search}%")
                        ->orWhere('reference', 'like', "%{$search}%")
                        ->orWhereHas('quoteLines', fn (Builder $query): Builder => $query
                            ->where('item_code_snapshot', 'like', "%{$search}%")
                            ->orWhere('item_description_snapshot', 'like', "%{$search}%")
                            ->orWhere('additional_description_snapshot', 'like', "%{$search}%"));
                });
            })
            ->when(
                $filters['status'] ?? null,
                fn (Builder $query, string $status): Builder => $query->where('status', $status),
            )
            ->when(
                $filters['date_from'] ?? null,
                fn (Builder $query, string $date): Builder => $query->whereDate('document_date', '>=', $date),
            )
            ->when(
                $filters['date_to'] ?? null,
                fn (Builder $query, string $date): Builder => $query->whereDate('document_date', '<=', $date),
            );

        if (! app(ListSorting::class)->apply($query, 'quotes', $filters['sort'] ?? null)) {
            match ($filters['sort'] ?? 'newest') {
                'oldest' => $query->orderBy('document_date')->orderBy('id'),
                'lead' => $query->orderBy('lead_name')->orderByDesc('document_date'),
                'gross_high' => $query->orderByDesc('gross_total')->orderByDesc('document_date'),
                'gross_low' => $query->orderBy('gross_total')->orderByDesc('document_date'),
                default => $query->orderByDesc('document_date')->orderByDesc('id'),
            };
        }

        return $query
            ->paginate((int) ($filters['per_page'] ?? 25))
            ->withQueryString();
    }

    /** @return array{total:int,drafts:int,issued:int,gross_total:string} */
    public function summary(): array
    {
        $query = Quote::query()->forCurrentDealer();

        return [
            'total' => (clone $query)->count(),
            'drafts' => (clone $query)->where('status', 'draft')->count(),
            'issued' => (clone $query)->where('status', 'issued')->count(),
            'gross_total' => number_format((float) (clone $query)->sum('gross_total'), 2, '.', ''),
        ];
    }
}
