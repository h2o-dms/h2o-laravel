<?php

namespace App\Overheads\Queries;

use App\ListViews\ListSorting;
use App\Models\OverheadTransaction;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class OverheadTransactionIndexQuery
{
    /** @param array<string, mixed> $filters */
    public function get(array $filters): LengthAwarePaginator
    {
        $query = OverheadTransaction::query()
            ->forCurrentDealer()
            ->withCount('lines')
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('contact_name', 'like', "%{$search}%")
                        ->orWhere('reference', 'like', "%{$search}%")
                        ->orWhere('xero_id', 'like', "%{$search}%")
                        ->orWhereHas('lines', fn (Builder $query): Builder => $query
                            ->where('overhead_name', 'like', "%{$search}%")
                            ->orWhere('description', 'like', "%{$search}%"));
                });
            })
            ->when($filters['transaction_type'] ?? null, fn ($query, $type) => $query->where('transaction_type', $type))
            ->when($filters['type'] ?? null, fn (Builder $query, string $type): Builder => $query->where('document_type', $type))
            ->when($filters['xero'] ?? null, fn (Builder $query, string $status): Builder => $query->where('xero_sync_status', $status))
            ->when($filters['date_from'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('date', '>=', $date))
            ->when($filters['date_to'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('date', '<=', $date));

        if (! app(ListSorting::class)->apply($query, 'overheads', $filters['sort'] ?? null)) {
            match ($filters['sort'] ?? 'newest') {
                'oldest' => $query->orderBy('date')->orderBy('id'),
                'supplier' => $query->orderBy('contact_name')->orderByDesc('date'),
                'gross_high' => $query->orderByDesc('gross_total')->orderByDesc('date'),
                'gross_low' => $query->orderBy('gross_total')->orderByDesc('date'),
                default => $query->orderByDesc('date')->orderByDesc('id'),
            };
        }

        return $query->paginate((int) ($filters['per_page'] ?? 25))->withQueryString();
    }

    /** @return array{invoices:int,credit_notes:int,invoice_gross:string,credit_gross:string,not_synced:int} */
    public function summary(): array
    {
        $query = OverheadTransaction::query()->forCurrentDealer()->where('status', 'posted');

        return [
            'invoices' => (clone $query)->where('document_type', 'invoice')->count(),
            'credit_notes' => (clone $query)->where('document_type', 'credit_note')->count(),
            'invoice_gross' => number_format((float) (clone $query)->where('document_type', 'invoice')->sum('gross_total'), 2, '.', ''),
            'credit_gross' => number_format((float) (clone $query)->where('document_type', 'credit_note')->sum('gross_total'), 2, '.', ''),
            'not_synced' => (clone $query)->where('xero_sync_status', '!=', 'synced')->count(),
        ];
    }
}
