<?php

namespace App\Http\Controllers\App;

use App\Exports\ListingExcel;
use App\FinancialDocuments\FinancialDocumentData;
use App\FinancialDocuments\Queries\FinancialDocumentIndexQuery;
use App\FinancialDocuments\Queries\InvoiceSourceIndexQuery;
use App\Http\Controllers\Controller;
use App\Invoices\IncomingInvoices;
use App\Http\Requests\FinancialDocuments\FinancialDocumentIndexRequest;
use App\Integrations\DealerIntegrationSettings;
use App\Integrations\XeroSyncData;
use App\Models\FinancialDocument;
use App\Models\Integration;
use App\Models\XeroSync;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class FinancialDocumentController extends Controller
{
    public function index(
        FinancialDocumentIndexRequest $request,
        FinancialDocumentIndexQuery $query,
        InvoiceSourceIndexQuery $sourceQuery,
    ): Response|StreamedResponse {
        $filters = $request->validated();
        $category = $filters['category'] ?? 'documents';
        if ($request->route('excel')) {
            if ($category === 'documents') {
                $columns = ['document' => 'Document', 'counterparty' => 'Counterparty', 'reference' => 'Reference', 'source_label' => 'Source', 'document_date' => 'Date', 'currency' => 'Currency', 'net_total' => 'Net', 'vat_total' => 'VAT', 'gross_total' => 'Gross', 'xero_status' => 'Xero'];

                return ListingExcel::query($query->query($filters), fn (FinancialDocument $document): array => FinancialDocumentData::forIndex($document), [
                    'listing_label' => 'Invoices', 'selected_columns' => $this->excelColumns($columns),
                ]);
            }
            $columns = ['document' => 'Record', 'date' => 'Date', 'name' => $category === 'part_purchases' ? 'Supplier' : 'Customer'];
            if ($category === 'lead_quotes') {
                $columns += ['line_count' => 'Line items', 'completed_by' => 'Created by', 'completed_date' => 'Updated'];
            } elseif (in_array($category, ['part_sales', 'part_purchases'], true)) {
                $columns += ['reference' => 'Reference', 'line_count' => 'Line items', 'completed_by' => 'Created by', 'completed_date' => 'Completed', 'xero' => 'Xero'];
            } else {
                $columns += ['make' => 'Make', 'model' => 'Model', 'registration' => 'Registration', 'completed_by' => 'Completed by', 'xero' => 'Xero'];
            }
            $columns += ['amount' => 'Amount', 'status' => 'Status'];
            $records = $sourceQuery->get($category, $filters, true)->map(function (array $row) use ($category): array {
                $row['document'] ??= ($category === 'vehicles' ? 'Sale #' : 'Job card #').$row['id'];

                return $row;
            });

            return ListingExcel::rows($records, $this->excelColumns($columns), 'Invoices '.str_replace('_', ' ', $category));
        }
        $documents = null;
        $sourceRows = null;
        if ($category === 'documents') {
            $documents = $query->get($filters);
            $documents->through(fn (FinancialDocument $document): array => FinancialDocumentData::forIndex($document));
        } else {
            $sourceRows = $sourceQuery->get($category, $filters);
        }

        return Inertia::render('App/FinancialDocuments/Index', [
            'documents' => $documents,
            'incoming_invoices_url' => app(IncomingInvoices::class)->visible($request->user()) ? route('app.incoming-invoices.index') : null,
            'source_rows' => $sourceRows,
            'filters' => [
                'category' => $category,
                'search' => $filters['search'] ?? '',
                'direction' => $filters['direction'] ?? '',
                'type' => $filters['type'] ?? '',
                'source' => $filters['source'] ?? '',
                'xero' => $filters['xero'] ?? '',
                'date_from' => $filters['date_from'] ?? '',
                'date_to' => $filters['date_to'] ?? '',
                'sort' => $filters['sort'] ?? 'newest',
                'per_page' => (int) ($filters['per_page'] ?? 25),
            ],
            'summary' => $query->summary(),
        ]);
    }

    private function excelColumns(array $columns): array
    {
        return collect($columns)->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])->values()->all();
    }

    public function show(int $financialDocument): Response
    {
        $document = FinancialDocument::query()
            ->forCurrentDealer()
            ->with([
                'creditedDocument',
                'lines',
                'postedBy:id,name',
            ])
            ->withCount('lines')
            ->findOrFail($financialDocument);

        Gate::authorize('view', $document);
        $canSyncXero = Gate::allows('updateAny', Integration::class)
            && app(DealerIntegrationSettings::class)->xeroConnection($document->dealer_id) !== null;

        return Inertia::render('App/FinancialDocuments/Show', [
            'document' => FinancialDocumentData::forShow($document),
            'xero' => $canSyncXero ? (($sync = XeroSync::query()->forDealer($document->dealer_id)->where('entity_type', 'document')->where('entity_id', $document->id)->with('attempts')->first())
                ? XeroSyncData::forShow($sync) : null) : null,
            'can_sync_xero' => $canSyncXero,
        ]);
    }
}
