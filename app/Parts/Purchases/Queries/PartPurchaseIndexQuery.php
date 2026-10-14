<?php

namespace App\Parts\Purchases\Queries;

use App\ListViews\ListSorting;
use App\Models\PartPurchase;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class PartPurchaseIndexQuery
{
    /** @param array<string, mixed> $filters */
    public function get(array $filters): LengthAwarePaginator
    {
        $query = PartPurchase::query()
            ->forCurrentDealer()
            ->withCount('lines')
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $search = trim($search);
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('supplier_name_snapshot', 'like', "%{$search}%")
                        ->orWhere('supplier_reference', 'like', "%{$search}%")
                        ->orWhere('xero_id', 'like', "%{$search}%")
                        ->orWhereHas('lines', fn (Builder $query): Builder => $query
                            ->where('part_code_snapshot', 'like', "%{$search}%")
                            ->orWhere('description_snapshot', 'like', "%{$search}%"));
                });
            })
            ->when(
                $filters['type'] ?? null,
                fn (Builder $query, string $type): Builder => $query->where('type', $type),
            )
            ->when(
                $filters['xero'] ?? null,
                fn (Builder $query, string $xero): Builder => $xero === 'synced'
                    ? $query->whereNotNull('xero_id')
                    : $query->whereNull('xero_id'),
            )
            ->when(
                $filters['date_from'] ?? null,
                fn (Builder $query, string $date): Builder => $query->whereDate('document_date', '>=', $date),
            )
            ->when(
                $filters['date_to'] ?? null,
                fn (Builder $query, string $date): Builder => $query->whereDate('document_date', '<=', $date),
            );

        if (! app(ListSorting::class)->apply($query, 'part_purchases', $filters['sort'] ?? null)) {
            match ($filters['sort'] ?? 'newest') {
                'oldest' => $query->orderBy('document_date')->orderBy('id'),
                'supplier' => $query->orderBy('supplier_name_snapshot')->orderByDesc('document_date'),
                'gross_high' => $query->orderByDesc('gross_total')->orderByDesc('document_date'),
                'gross_low' => $query->orderBy('gross_total')->orderByDesc('document_date'),
                default => $query->orderByDesc('document_date')->orderByDesc('id'),
            };
        }

        return $query
            ->paginate((int) ($filters['per_page'] ?? 25))
            ->withQueryString();
    }

    /** @return array{invoices:int,credit_notes:int,invoice_gross:string,credit_gross:string,not_synced:int} */
    public function summary(): array
    {
        $query = PartPurchase::query()->forCurrentDealer()->where('status', 'posted');

        return [
            'invoices' => (clone $query)->where('type', 'invoice')->count(),
            'credit_notes' => (clone $query)->where('type', 'credit_note')->count(),
            'invoice_gross' => number_format((float) (clone $query)->where('type', 'invoice')->sum('gross_total'), 2, '.', ''),
            'credit_gross' => number_format((float) (clone $query)->where('type', 'credit_note')->sum('gross_total'), 2, '.', ''),
            'not_synced' => (clone $query)->whereNull('xero_id')->count(),
        ];
    }
}
