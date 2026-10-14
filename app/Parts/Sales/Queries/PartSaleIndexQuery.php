<?php

namespace App\Parts\Sales\Queries;

use App\ListViews\ListSorting;
use App\Models\PartSale;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class PartSaleIndexQuery
{
    /** @param array<string, mixed> $filters */
    public function get(array $filters): LengthAwarePaginator
    {
        $query = PartSale::query()
            ->forCurrentDealer()
            ->withCount('lines')
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $search = trim($search);
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('customer_name_snapshot', 'like', "%{$search}%")
                        ->orWhere('reference', 'like', "%{$search}%")
                        ->orWhere('legacy_document_number', 'like', "%{$search}%")
                        ->orWhere('xero_id', 'like', "%{$search}%")
                        ->orWhereHas('lines', fn (Builder $query): Builder => $query
                            ->where('part_code_snapshot', 'like', "%{$search}%")
                            ->orWhere('description_snapshot', 'like', "%{$search}%"));
                });
            })
            ->when(
                $filters['type'] ?? null,
                fn (Builder $query, string $type): Builder => $query->where('document_type', $type),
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

        if (! app(ListSorting::class)->apply($query, 'part_sales', $filters['sort'] ?? null)) {
            match ($filters['sort'] ?? 'newest') {
                'oldest' => $query->orderBy('document_date')->orderBy('id'),
                'customer' => $query->orderBy('customer_name_snapshot')->orderByDesc('document_date'),
                'gross_high' => $query->orderByDesc('gross_total')->orderByDesc('document_date'),
                'gross_low' => $query->orderBy('gross_total')->orderByDesc('document_date'),
                default => $query->orderByDesc('document_date')->orderByDesc('id'),
            };
        }

        return $query
            ->paginate((int) ($filters['per_page'] ?? 25))
            ->withQueryString();
    }

    /** @return array{invoices:int,credit_notes:int,quotes:int,gross_after_credits:string,not_synced:int} */
    public function summary(): array
    {
        $query = PartSale::query()->forCurrentDealer();

        $invoiceGross = (float) (clone $query)
            ->where('document_type', 'invoice')
            ->where('status', 'posted')
            ->sum('gross_total');
        $creditGross = (float) (clone $query)
            ->where('document_type', 'credit_note')
            ->where('status', 'posted')
            ->sum('gross_total');

        return [
            'invoices' => (clone $query)->where('document_type', 'invoice')->count(),
            'credit_notes' => (clone $query)->where('document_type', 'credit_note')->count(),
            'quotes' => (clone $query)->where('document_type', 'quote')->count(),
            'gross_after_credits' => number_format($invoiceGross - $creditGross, 2, '.', ''),
            'not_synced' => (clone $query)
                ->whereIn('document_type', ['invoice', 'credit_note'])
                ->whereNull('xero_id')
                ->count(),
        ];
    }
}
