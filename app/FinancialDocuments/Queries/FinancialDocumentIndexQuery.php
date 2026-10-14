<?php

namespace App\FinancialDocuments\Queries;

use App\ListViews\ListSorting;
use App\Models\FinancialDocument;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class FinancialDocumentIndexQuery
{
    /** @param array<string, mixed> $filters */
    public function get(array $filters): LengthAwarePaginator
    {
        return $this->query($filters)->paginate((int) ($filters['per_page'] ?? 25))->withQueryString();
    }

    public function query(array $filters): Builder
    {
        $query = FinancialDocument::query()
            ->forCurrentDealer()
            ->withCount('lines')
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('counterparty_name_snapshot', 'like', "%{$search}%")
                        ->orWhere('reference', 'like', "%{$search}%")
                        ->orWhere('xero_id', 'like', "%{$search}%")
                        ->orWhereHas('lines', fn (Builder $query): Builder => $query
                            ->where('code_snapshot', 'like', "%{$search}%")
                            ->orWhere('description_snapshot', 'like', "%{$search}%"));
                });
            })
            ->when($filters['direction'] ?? null, fn (Builder $query, string $value): Builder => $query->where('direction', $value))
            ->when($filters['type'] ?? null, fn (Builder $query, string $value): Builder => $query->where('document_type', $value))
            ->when($filters['source'] ?? null, fn (Builder $query, string $value): Builder => $query->where('source_type', $value))
            ->when($filters['xero'] ?? null, fn (Builder $query, string $value): Builder => $query->where('xero_sync_status', $value))
            ->when($filters['date_from'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('document_date', '>=', $date))
            ->when($filters['date_to'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('document_date', '<=', $date));

        if (! app(ListSorting::class)->apply($query, 'financial_documents', $filters['sort'] ?? null)) {
            match ($filters['sort'] ?? 'newest') {
                'oldest' => $query->orderBy('document_date')->orderBy('id'),
                'counterparty' => $query->orderBy('counterparty_name_snapshot')->orderByDesc('document_date'),
                'gross_high' => $query->orderByDesc('gross_total')->orderByDesc('document_date'),
                'gross_low' => $query->orderBy('gross_total')->orderByDesc('document_date'),
                default => $query->orderByDesc('document_date')->orderByDesc('id'),
            };
        }

        return $query;
    }

    /** @return array<string, string|int> */
    public function summary(): array
    {
        $query = FinancialDocument::query()->forCurrentDealer()->where('status', 'posted');

        return [
            'receivable_documents' => (clone $query)->where('direction', 'receivable')->count(),
            'payable_documents' => (clone $query)->where('direction', 'payable')->count(),
            'receivable_gross' => number_format((float) (clone $query)
                ->where('direction', 'receivable')
                ->selectRaw("SUM(CASE WHEN document_type = 'credit_note' THEN -gross_total ELSE gross_total END) total")
                ->value('total'), 2, '.', ''),
            'payable_gross' => number_format((float) (clone $query)
                ->where('direction', 'payable')
                ->selectRaw("SUM(CASE WHEN document_type = 'credit_note' THEN -gross_total ELSE gross_total END) total")
                ->value('total'), 2, '.', ''),
            'not_synced' => (clone $query)->where('xero_sync_status', '!=', 'synced')->count(),
        ];
    }
}
