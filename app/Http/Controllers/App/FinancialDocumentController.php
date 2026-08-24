<?php

namespace App\Http\Controllers\App;

use App\FinancialDocuments\FinancialDocumentData;
use App\FinancialDocuments\Queries\FinancialDocumentIndexQuery;
use App\Http\Controllers\Controller;
use App\Http\Requests\FinancialDocuments\FinancialDocumentIndexRequest;
use App\Models\FinancialDocument;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class FinancialDocumentController extends Controller
{
    public function index(
        FinancialDocumentIndexRequest $request,
        FinancialDocumentIndexQuery $query,
    ): Response {
        $filters = $request->validated();
        $documents = $query->get($filters);
        $documents->through(fn (FinancialDocument $document): array => FinancialDocumentData::forIndex($document));

        return Inertia::render('App/FinancialDocuments/Index', [
            'documents' => $documents,
            'filters' => [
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
        ]);
    }
}
