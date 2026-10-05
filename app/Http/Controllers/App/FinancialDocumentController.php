<?php

namespace App\Http\Controllers\App;

use App\FinancialDocuments\FinancialDocumentData;
use App\FinancialDocuments\Queries\FinancialDocumentIndexQuery;
use App\FinancialDocuments\Queries\InvoiceSourceIndexQuery;
use App\Http\Controllers\Controller;
use App\Http\Requests\FinancialDocuments\FinancialDocumentIndexRequest;
use App\Integrations\XeroSyncData;
use App\Models\FinancialDocument;
use App\Models\Integration;
use App\Models\XeroSync;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class FinancialDocumentController extends Controller
{
    public function index(
        FinancialDocumentIndexRequest $request,
        FinancialDocumentIndexQuery $query,
        InvoiceSourceIndexQuery $sourceQuery,
    ): Response {
        $filters = $request->validated();
        $category = $filters['category'] ?? 'documents';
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

        return Inertia::render('App/FinancialDocuments/Show', [
            'document' => FinancialDocumentData::forShow($document),
            'xero' => Gate::allows('updateAny', Integration::class) ? (($sync = XeroSync::query()->forDealer($document->dealer_id)->where('entity_type', 'document')->where('entity_id', $document->id)->with('attempts')->first())
                ? XeroSyncData::forShow($sync) : null) : null,
            'can_sync_xero' => Gate::allows('updateAny', Integration::class),
        ]);
    }
}
