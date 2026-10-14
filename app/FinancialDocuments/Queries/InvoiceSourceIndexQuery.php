<?php

namespace App\FinancialDocuments\Queries;

use App\Exports\ListingExcel;
use App\ListViews\ListSorting;
use App\Models\JobCard;
use App\Models\PartPurchase;
use App\Models\PartSale;
use App\Models\Quote;
use App\Models\Sale;
use App\Parts\Purchases\PartPurchaseData;
use App\Parts\Sales\PartSaleData;
use App\Quotes\QuoteData;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\LazyCollection;

final class InvoiceSourceIndexQuery
{
    /** @param array<string, mixed> $filters */
    public function get(string $category, array $filters, bool $export = false): LengthAwarePaginator|LazyCollection
    {
        return match ($category) {
            'vehicles' => $this->vehicles($filters, $export),
            'services' => $this->services($filters, $export),
            'part_sales' => $this->partSales($filters, $export),
            'part_purchases' => $this->partPurchases($filters, $export),
            'lead_quotes' => $this->leadQuotes($filters, $export),
        };
    }

    /** @param array<string, mixed> $filters */
    private function vehicles(array $filters, bool $export = false): LengthAwarePaginator|LazyCollection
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

        return $this->rows($query, $filters, $export, fn (Sale $sale): array => [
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
    private function services(array $filters, bool $export = false): LengthAwarePaginator|LazyCollection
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

        return $this->rows($query, $filters, $export, fn (JobCard $jobCard): array => [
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
    private function leadQuotes(array $filters, bool $export = false): LengthAwarePaginator|LazyCollection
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

        if (! app(ListSorting::class)->apply($query, 'invoice_sources', $filters['sort'] ?? null)) {
            match ($filters['sort'] ?? 'newest') {
                'oldest' => $query->orderByRaw('COALESCE(document_date, date) ASC')->orderBy('id'),
                'counterparty' => $query->orderBy('lead_name')->orderByDesc('id'),
                'gross_high' => $query->orderByDesc('gross_total')->orderByDesc('id'),
                'gross_low' => $query->orderBy('gross_total')->orderByDesc('id'),
                default => $query->orderByRaw('COALESCE(document_date, date) DESC')->orderByDesc('id'),
            };
        }

        return $this->rows($query, $filters, $export, fn (Quote $quote): array => [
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
    private function partSales(array $filters, bool $export = false): LengthAwarePaginator|LazyCollection
    {
        $query = PartSale::query()->forCurrentDealer()->withCount('lines');
        $this->dates($query, 'document_date', $filters);
        $query->when($filters['search'] ?? null, function (Builder $query, string $search): void {
            $query->where(function (Builder $query) use ($search): void {
                $query->where('customer_name_snapshot', 'like', "%{$search}%")
                    ->orWhere('reference', 'like', "%{$search}%")
                    ->orWhere('legacy_document_number', 'like', "%{$search}%")
                    ->orWhere('xero_id', 'like', "%{$search}%")
                    ->orWhereHas('lines', fn (Builder $lines): Builder => $lines
                        ->where('part_code_snapshot', 'like', "%{$search}%")
                        ->orWhere('description_snapshot', 'like', "%{$search}%"));
            });
        });
        $this->sort($query, $filters, 'document_date', 'customer_name_snapshot', 'gross_total');

        return $this->rows($query, $filters, $export, function (PartSale $sale): array {
            $data = PartSaleData::forIndex($sale);

            return [
                'id' => $data['id'],
                'document' => $data['document'],
                'date' => $data['document_date'],
                'name' => $data['customer'],
                'reference' => $data['reference'],
                'line_count' => $data['line_count'],
                'amount' => $data['type'] === 'credit_note'
                    ? number_format(-abs((float) $data['gross_total']), 2, '.', '') : $data['gross_total'],
                'status' => match ($data['type']) {
                    'quote' => 'quoted',
                    'credit_note' => 'credited',
                    default => 'invoiced',
                },
                'completed_by' => $sale->added_by,
                'completed_date' => $sale->posted_at?->toDateString() ?? $data['document_date'],
                'xero' => $data['xero_id'],
                'url' => $data['url'],
                'invoice_url' => $sale->financial_document_id
                    ? route('app.financial-documents.show', $sale->financial_document_id) : null,
            ];
        });
    }

    /** @param array<string, mixed> $filters */
    private function partPurchases(array $filters, bool $export = false): LengthAwarePaginator|LazyCollection
    {
        $query = PartPurchase::query()->forCurrentDealer()->withCount('lines');
        $this->dates($query, 'document_date', $filters);
        $query->when($filters['search'] ?? null, function (Builder $query, string $search): void {
            $numeric = str_replace([',', '€', '£'], '', trim($search));
            if (is_numeric($numeric)) {
                $query->where('gross_total', number_format(abs((float) $numeric), 2, '.', ''));

                return;
            }

            $query->where(function (Builder $query) use ($search): void {
                $query->where('supplier_name_snapshot', 'like', "%{$search}%")
                    ->orWhere('supplier_reference', 'like', "%{$search}%")
                    ->orWhere('xero_id', 'like', "%{$search}%")
                    ->orWhereHas('lines', fn (Builder $lines): Builder => $lines
                        ->where('part_code_snapshot', 'like', "%{$search}%")
                        ->orWhere('description_snapshot', 'like', "%{$search}%"));
            });
        });
        $this->sort($query, $filters, 'document_date', 'supplier_name_snapshot', 'gross_total');

        return $this->rows($query, $filters, $export, function (PartPurchase $purchase): array {
            $data = PartPurchaseData::forIndex($purchase);

            return [
                'id' => $data['id'],
                'document' => $data['document'],
                'date' => $data['document_date'],
                'name' => $data['supplier'],
                'reference' => $data['supplier_reference'],
                'line_count' => $data['line_count'],
                'amount' => $data['type'] === 'credit_note'
                    ? number_format(-abs((float) $data['gross_total']), 2, '.', '') : $data['gross_total'],
                'status' => $data['type'] === 'credit_note' ? 'credit note' : 'purchase invoice',
                'completed_by' => $purchase->added_by,
                'completed_date' => $purchase->legacy_updated_at?->toDateString()
                    ?? $purchase->posted_at?->toDateString() ?? $data['document_date'],
                'xero' => $data['xero_id'],
                'url' => $data['url'],
                'invoice_url' => $purchase->financial_document_id
                    ? route('app.financial-documents.show', $purchase->financial_document_id) : null,
            ];
        });
    }

    private function rows(Builder $query, array $filters, bool $export, callable $format): LengthAwarePaginator|LazyCollection
    {
        if ($export) {
            ListingExcel::checkSize($query);

            return $query->lazy(500)->map($format);
        }

        return $query->paginate((int) ($filters['per_page'] ?? 25))->withQueryString()->through($format);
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
        if (app(ListSorting::class)->apply($query, 'invoice_sources', $filters['sort'] ?? null)) {
            return;
        }
        match ($filters['sort'] ?? 'newest') {
            'oldest' => $query->orderBy($date)->orderBy('id'),
            'counterparty' => $query->orderBy($name)->orderByDesc('id'),
            'gross_high' => $query->orderByDesc($amount)->orderByDesc('id'),
            'gross_low' => $query->orderBy($amount)->orderByDesc('id'),
            default => $query->orderByDesc($date)->orderByDesc('id'),
        };
    }
}
