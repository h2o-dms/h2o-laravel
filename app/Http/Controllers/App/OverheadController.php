<?php

namespace App\Http\Controllers\App;

use App\FinancialDocuments\FinancialDocumentType;
use App\Http\Controllers\Controller;
use App\Invoices\IncomingInvoices;
use App\Http\Requests\Overheads\OverheadIndexRequest;
use App\Http\Requests\Overheads\StoreOverheadTransactionRequest;
use App\Integrations\WorkflowXeroExport;
use App\Models\AppliedCost;
use App\Models\Contact;
use App\Models\Cost;
use App\Models\OverheadTransaction;
use App\Models\OverheadTransactionLine;
use App\Models\VatType;
use App\Models\Vehicle;
use App\Overheads\OverheadTransactionData;
use App\Overheads\PostOverheadTransaction;
use App\Overheads\Queries\OverheadTransactionIndexQuery;
use App\Parts\DecimalQuantity;
use App\Tenancy\DealerContext;
use App\VatRates\VatRateType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

final class OverheadController extends Controller
{
    public function index(
        OverheadIndexRequest $request,
        OverheadTransactionIndexQuery $query,
    ): Response {
        $filters = $request->validated();
        $transactions = $query->get($filters);
        $transactions->through(fn (OverheadTransaction $transaction): array => OverheadTransactionData::forIndex($transaction));

        return Inertia::render('App/Overheads/Index', [
            'transactions' => $transactions,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'type' => $filters['type'] ?? '',
                'transaction_type' => $filters['transaction_type'] ?? '',
                'xero' => $filters['xero'] ?? '',
                'date_from' => $filters['date_from'] ?? '',
                'date_to' => $filters['date_to'] ?? '',
                'sort' => $filters['sort'] ?? 'newest',
                'per_page' => (int) ($filters['per_page'] ?? 25),
            ],
            'summary' => $query->summary(),
        ]);
    }

    public function create(Request $request, DealerContext $dealerContext): Response
    {
        Gate::authorize('create', OverheadTransaction::class);

        return $this->formResponse($dealerContext->id(), inbox: app(IncomingInvoices::class)->prefill($request, 'transaction-invoice'));
    }

    public function createCreditNote(int $overhead, DealerContext $dealerContext): Response
    {
        $transaction = $this->findTransaction($overhead, withDetails: true);
        Gate::authorize('createCreditNote', $transaction);

        return $this->formResponse($dealerContext->id(), $transaction);
    }

    public function store(
        StoreOverheadTransactionRequest $request,
        PostOverheadTransaction $post,
    ): RedirectResponse {
        $type = $request->validated('type') === 'invoice' && ($request->validated('transaction_type') ?? 'purchase') === 'purchase'
            ? 'transaction-invoice' : '';
        $transaction = app(IncomingInvoices::class)->post($request, $type,
            fn () => $post->handle($request->validated(), $request->user()));

        foreach ($request->file('documents', []) as $file) {
            $this->storeDocument($transaction, $file, $request);
        }

        $response = redirect()
            ->route('app.overheads.show', $transaction)
            ->with('status', $transaction->document_type === FinancialDocumentType::CreditNote
                ? 'Overhead supplier credit note posted successfully.'
                : 'Overhead invoice posted successfully.');

        return app(WorkflowXeroExport::class)->afterPosting($response, $request->user(), 'document', $transaction->financial_document_id,
            automatic: $request->filled('incoming_invoice_id'));
    }

    public function show(int $overhead): Response
    {
        $transaction = $this->findTransaction($overhead, withDetails: true);
        Gate::authorize('view', $transaction);

        return Inertia::render('App/Overheads/Show', [
            'transaction' => OverheadTransactionData::forShow($transaction),
            'actions' => [
                'credit_note_url' => Gate::allows('createCreditNote', $transaction)
                    ? route('app.overheads.credit-note', $transaction)
                    : null,
                'upload_url' => Gate::allows('manageDocuments', $transaction)
                    ? route('app.overheads.documents.store', $transaction)
                    : null,
                'financial_document_url' => $transaction->financial_document_id
                    ? route('app.financial-documents.show', $transaction->financial_document_id)
                    : null,
            ],
        ]);
    }

    public function supplierMatches(Request $request): JsonResponse
    {
        Gate::authorize('create', OverheadTransaction::class);
        $search = trim((string) $request->query('search'));

        $recent = $search === '' && $request->boolean('recent');
        if (! $recent && mb_strlen($search) < 2) {
            return response()->json(['suppliers' => []]);
        }

        $suppliers = Contact::query()
            ->where('dealer_id', $request->user()->dealer_id)
            ->whereIn('status', ['active', 'contact'])
            ->whereIn('type', [$request->query('transaction_type') === 'sales' ? 'customer' : 'supplier', 'both'])
            ->when($recent, fn (Builder $query) => $query->recentUse($request->user()->dealer_id, 'overheads_transactions', 'supplier_id', 'date', ['transaction_type' => $request->query('transaction_type') === 'sales' ? 'sales' : 'purchase']))
            ->when(! $recent, fn (Builder $matches) => $matches->where(function (Builder $query) use ($search): void {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")->orWhere('mobile', 'like', "%{$search}%")->orWhere('phone_number', 'like', "%{$search}%");
            }))
            ->orderBy('name')
            ->orderBy('first_name')
            ->limit($recent ? 5 : 12)
            ->get()
            ->map(fn (Contact $supplier): array => [
                'id' => (int) $supplier->getKey(),
                'name' => $this->supplierName($supplier),
                'email' => $supplier->email,
                'phone' => $supplier->phone_number ?: $supplier->mobile,
            ]);

        return response()->json(['suppliers' => $suppliers]);
    }

    public function vehicleMatches(Request $request): JsonResponse
    {
        Gate::authorize('create', OverheadTransaction::class);
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $search = trim($data['search'] ?? '');
        $vehicles = mb_strlen($search) < 2 ? collect() : Vehicle::query()->forCurrentDealer()
            ->where('archive', false)->where('status', '!=', 'deleted')
            ->where(fn ($query) => $query->where('registration', 'like', "%{$search}%")->orWhere('chassis', 'like', "%{$search}%")
                ->orWhere('make_name', 'like', "%{$search}%")->orWhere('model_name', 'like', "%{$search}%"))
            ->orderBy('registration')->limit(12)->get()->filter(fn ($vehicle) => Gate::allows('create', [AppliedCost::class, $vehicle]))
            ->map(fn ($vehicle) => ['id' => $vehicle->id, 'label' => trim("{$vehicle->registration} {$vehicle->make_name} {$vehicle->model_name}")])->values();

        return response()->json(['vehicles' => $vehicles]);
    }

    private function formResponse(int $dealerId, ?OverheadTransaction $creditedTransaction = null, ?array $inbox = null): Response
    {
        $prefill = null;

        if ($creditedTransaction !== null) {
            $lineIds = $creditedTransaction->lines->pluck('id');
            $creditedQuantities = OverheadTransactionLine::query()
                ->whereIn('credited_transaction_line_id', $lineIds)
                ->whereHas('transaction', fn (Builder $query): Builder => $query
                    ->where('document_type', FinancialDocumentType::CreditNote->value)
                    ->where('status', 'posted'))
                ->groupBy('credited_transaction_line_id')
                ->selectRaw('credited_transaction_line_id, SUM(qty) credited_qty')
                ->pluck('credited_qty', 'credited_transaction_line_id');

            $prefill = [
                'credited_transaction_id' => (int) $creditedTransaction->getKey(),
                'transaction_type' => $creditedTransaction->transaction_type,
                'document' => OverheadTransactionData::label($creditedTransaction),
                'supplier_id' => (int) $creditedTransaction->contact_id,
                'supplier_name' => $creditedTransaction->contact_name,
                'reference' => $creditedTransaction->reference,
                'lines' => $creditedTransaction->lines->map(function (OverheadTransactionLine $line) use ($creditedQuantities): ?array {
                    $remaining = abs(DecimalQuantity::thousandths($line->qty))
                        - DecimalQuantity::thousandths((string) ($creditedQuantities[$line->getKey()] ?? 0));

                    if ($remaining <= 0) {
                        return null;
                    }

                    return [
                        'overhead_id' => (int) $line->overhead_id,
                        'overhead_name' => $line->overhead_name,
                        'description' => $line->description ?? '',
                        'quantity' => DecimalQuantity::decimal($remaining),
                        'max_quantity' => DecimalQuantity::decimal($remaining),
                        'unit_amount_net' => $line->amount,
                        'vat_type_id' => $line->vat_type_id ? (int) $line->vat_type_id : null,
                        'vat_rate' => $line->vat_rate,
                        'credited_transaction_line_id' => (int) $line->getKey(),
                    ];
                })->filter()->values()->all(),
            ];
        }

        return Inertia::render('App/Overheads/Form', [
            'document_type' => $creditedTransaction ? 'credit_note' : 'invoice',
            'prefill' => $prefill,
            'incoming_invoice' => $inbox,
            'action' => route('app.overheads.store'),
            'supplier_matches_url' => route('app.overheads.supplier-matches'),
            'vehicle_matches_url' => route('app.overheads.vehicle-matches'),
            'vehicle_costs' => Cost::query()->forDealer($dealerId)->where('status', 'active')
                ->whereIn('category_key', ['service_aftersales', 'reconditioning', 'administration'])->orderBy('category_key')->orderBy('name')->get()
                ->map(fn ($cost) => ['id' => $cost->id, 'name' => $cost->name, 'category' => $cost->category_key->label()]),
            'overhead_options' => Cost::query()
                ->forDealer($dealerId)
                ->whereIn('category_key', ['overhead', 'transactions'])
                ->where('status', 'active')
                ->with('overheadVatType')
                ->orderBy('name')
                ->get()
                ->map(fn (Cost $cost): array => [
                    'id' => (int) $cost->getKey(),
                    'name' => $cost->name,
                    'default_amount' => $cost->default_amount,
                    'vat_type_id' => $cost->overhead_vat_type_id
                        ? (int) $cost->overhead_vat_type_id
                        : null,
                    'vat_rate' => $cost->vatRateFor(VatRateType::Overheads),
                    'xero_code' => $cost->xero_code,
                ]),
            'vat_rates' => VatType::query()
                ->forDealer($dealerId)
                ->whereIn('type', ['overheads', 'transactions'])
                ->where('status', 'active')
                ->orderBy('rate')
                ->get()
                ->map(fn (VatType $vat): array => [
                    'id' => (int) $vat->getKey(),
                    'name' => $vat->name,
                    'rate' => $vat->rate,
                ]),
        ]);
    }

    private function findTransaction(int $overhead, bool $withDetails = false): OverheadTransaction
    {
        return OverheadTransaction::query()
            ->forCurrentDealer()
            ->when($withDetails, fn (Builder $query): Builder => $query
                ->with([
                    'contact', 'creditedTransaction', 'documents.createdBy:id,name',
                    'financialDocument', 'lines.overhead', 'postedBy:id,name',
                ])
                ->withCount('lines'))
            ->findOrFail($overhead);
    }

    private function storeDocument(
        OverheadTransaction $transaction,
        UploadedFile $file,
        Request $request,
    ): void {
        $extension = preg_replace('/[^a-z0-9]+/', '', strtolower(
            $file->getClientOriginalExtension() ?: $file->extension() ?: 'bin',
        )) ?: 'bin';
        $path = $file->storeAs(
            "dealers/{$transaction->dealer_id}/overheads/{$transaction->getKey()}",
            Str::uuid().'.'.$extension,
            'local',
        );
        abort_unless(is_string($path), 500, 'Unable to store the document.');

        try {
            $transaction->documents()->create([
                'dealer_id' => $transaction->dealer_id,
                'name' => $file->getClientOriginalName(),
                'file' => basename($path),
                'storage_disk' => 'local',
                'storage_path' => $path,
                'mime' => $file->getMimeType(),
                'size' => $file->getSize(),
                'created' => now('UTC'),
                'created_by_id' => $request->user()->getKey(),
            ]);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }
    }

    private function supplierName(Contact $supplier): string
    {
        return trim((string) $supplier->name)
            ?: trim(implode(' ', array_filter([$supplier->first_name, $supplier->last_name])))
            ?: "Supplier #{$supplier->getKey()}";
    }
}
