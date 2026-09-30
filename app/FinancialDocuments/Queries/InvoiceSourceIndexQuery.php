<?php

namespace App\FinancialDocuments\Queries;

use App\Models\JobCard;
use App\Models\Quote;
use App\Models\Sale;
use App\Quotes\QuoteData;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class InvoiceSourceIndexQuery
{
    /** @param array<string, mixed> $filters */
    public function get(string $category, array $filters): LengthAwarePaginator
    {
        return match ($category) {
            'vehicles' => $this->vehicles($filters),
            'services' => $this->services($filters),
            'lead_quotes' => $this->leadQuotes($filters),
        };
    }

    /** @param array<string, mixed> $filters */
    private function vehicles(array $filters): LengthAwarePaginator
    {
        $query = Sale::query()->forCurrentDealer()
            ->whereIn('status', ['awaiting approval', 'sold', 'credited'])
            ->with(['vehicle:id,make_name,model_name,registration', 'financial:sale_id,invoice_gross']);

        $this->dates($query, 'date', $filters);
        $query->when($filters['search'] ?? null, function (Builder $query, string $search): void {
            $query->where(function (Builder $query) use ($search): void {
                $query->where('customer_name', 'like', "%{$search}%")
                    ->orWhere('key_terms', 'like', "%{$search}%")
                    ->orWhere('xero_id', 'like', "%{$search}%")
                    ->orWhereHas('vehicle', fn (Builder $vehicle): Builder => $vehicle
                        ->where('make_name', 'like', "%{$search}%")
                        ->orWhere('model_name', 'like', "%{$search}%")
                        ->orWhere('registration', 'like', "%{$search}%"));
            });
        });
        $this->sort($query, $filters, 'date', 'customer_name', 'retail_price');

        return $query->paginate((int) ($filters['per_page'] ?? 25))->withQueryString()
            ->through(fn (Sale $sale): array => [
                'id' => (int) $sale->getKey(),
                'date' => $sale->date?->toDateString(),
                'name' => $sale->customer_name,
                'make' => $sale->vehicle?->make_name,
                'model' => $sale->vehicle?->model_name,
                'registration' => $sale->vehicle?->registration,
                'amount' => $sale->financial?->invoice_gross ?? $sale->retail_price,
                'status' => $sale->status,
                'completed_by' => $sale->salesperson_name,
                'xero' => $sale->xero_id,
                'url' => route('app.vehicle-sales.show', $sale),
                'invoice_url' => $sale->financial_document_id
                    ? route('app.financial-documents.show', $sale->financial_document_id) : null,
            ]);
    }

    /** @param array<string, mixed> $filters */
    private function services(array $filters): LengthAwarePaginator
    {
        $query = JobCard::query()->forCurrentDealer()
            ->whereIn('status', ['closed', 'awaiting approval', 'active'])
            ->where('archived', false);

        $this->dates($query, 'date', $filters);
        $query->when($filters['search'] ?? null, function (Builder $query, string $search): void {
            $query->where(function (Builder $query) use ($search): void {
                $query->where('contact_name', 'like', "%{$search}%")
                    ->orWhere('vehicle_make', 'like', "%{$search}%")
                    ->orWhere('vehicle_model', 'like', "%{$search}%")
                    ->orWhere('vehicle_trim', 'like', "%{$search}%")
                    ->orWhere('registration', 'like', "%{$search}%")
                    ->orWhere('xero_id', 'like', "%{$search}%");
            });
        });
        $this->sort($query, $filters, 'date', 'contact_name', 'total');

        return $query->paginate((int) ($filters['per_page'] ?? 25))->withQueryString()
            ->through(fn (JobCard $jobCard): array => [
                'id' => (int) $jobCard->getKey(),
                'date' => $jobCard->date?->toDateString(),
                'name' => $jobCard->contact_id !== null && (int) $jobCard->contact_id === 0
                    ? 'Stock' : $jobCard->contact_name,
                'make' => $jobCard->vehicle_make,
                'model' => $jobCard->vehicle_model,
                'registration' => $jobCard->registration,
                'amount' => $jobCard->closure_gross_total ?? $jobCard->total,
                'status' => $jobCard->status,
                'completed_by' => $jobCard->created_by,
                'xero' => $jobCard->xero_id,
                'url' => route('app.job-cards.show', $jobCard),
                'invoice_url' => $jobCard->financial_document_id
                    ? route('app.financial-documents.show', $jobCard->financial_document_id) : null,
            ]);
    }

    /** @param array<string, mixed> $filters */
    private function leadQuotes(array $filters): LengthAwarePaginator
    {
        $query = Quote::query()->forCurrentDealer()
            ->with('createdBy:id,name')
            ->withCount('quoteLines');

        $query->when($filters['search'] ?? null, function (Builder $query, string $search): void {
            $query->where(function (Builder $query) use ($search): void {
                $query->where('lead_name', 'like', "%{$search}%")
                    ->orWhere('xero_id', 'like', "%{$search}%")
                    ->orWhere('reference', 'like', "%{$search}%");
            });
        });
        $query->when($filters['date_from'] ?? null, fn (Builder $query, string $date): Builder => $query
            ->whereRaw('DATE(COALESCE(document_date, date)) >= ?', [$date]));
        $query->when($filters['date_to'] ?? null, fn (Builder $query, string $date): Builder => $query
            ->whereRaw('DATE(COALESCE(document_date, date)) <= ?', [$date]));

        match ($filters['sort'] ?? 'newest') {
            'oldest' => $query->orderByRaw('COALESCE(document_date, date) ASC')->orderBy('id'),
            'counterparty' => $query->orderBy('lead_name')->orderByDesc('id'),
            'gross_high' => $query->orderByDesc('gross_total')->orderByDesc('id'),
            'gross_low' => $query->orderBy('gross_total')->orderByDesc('id'),
            default => $query->orderByRaw('COALESCE(document_date, date) DESC')->orderByDesc('id'),
        };

        return $query->paginate((int) ($filters['per_page'] ?? 25))->withQueryString()
            ->through(fn (Quote $quote): array => [
                'id' => (int) $quote->getKey(),
                'date' => $quote->document_date?->toDateString() ?? $quote->date?->toDateString(),
                'name' => $quote->lead_name,
                'amount' => $quote->gross_total,
                'status' => $quote->status,
                'line_count' => (int) $quote->quote_lines_count,
                'completed_by' => $quote->createdBy?->name ?: $quote->added_by,
                'completed_date' => $quote->update_date?->toDateString(),
                'document' => QuoteData::documentLabel($quote),
                'url' => route('app.quotes.show', $quote),
            ]);
    }

    /** @param array<string, mixed> $filters */
    private function dates(Builder $query, string $column, array $filters): void
    {
        $query->when($filters['date_from'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate($column, '>=', $date))
            ->when($filters['date_to'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate($column, '<=', $date));
    }

    /** @param array<string, mixed> $filters */
    private function sort(Builder $query, array $filters, string $date, string $name, string $amount): void
    {
        match ($filters['sort'] ?? 'newest') {
            'oldest' => $query->orderBy($date)->orderBy('id'),
            'counterparty' => $query->orderBy($name)->orderByDesc('id'),
            'gross_high' => $query->orderByDesc($amount)->orderByDesc('id'),
            'gross_low' => $query->orderBy($amount)->orderByDesc('id'),
            default => $query->orderByDesc($date)->orderByDesc('id'),
        };
    }
}
