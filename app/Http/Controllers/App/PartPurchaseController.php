<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Invoices\IncomingInvoices;
use App\Http\Requests\PartPurchases\PartPurchaseIndexRequest;
use App\Http\Requests\PartPurchases\StorePartPurchaseRequest;
use App\Integrations\WorkflowXeroExport;
use App\ListViews\ListViewManager;
use App\Models\Contact;
use App\Models\Part;
use App\Models\PartPurchase;
use App\Models\PartPurchaseLine;
use App\Models\VatType;
use App\Parts\DecimalQuantity;
use App\Parts\Purchases\PartPurchaseData;
use App\Parts\Purchases\PartPurchaseType;
use App\Parts\Purchases\PostPartPurchase;
use App\Parts\Purchases\PreviewPartPurchaseCsv;
use App\Parts\Purchases\Queries\PartPurchaseIndexQuery;
use App\Tenancy\DealerContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class PartPurchaseController extends Controller
{
    public function index(
        PartPurchaseIndexRequest $request,
        PartPurchaseIndexQuery $query,
        ListViewManager $views,
    ): Response {
        $filters = $request->validated();
        $purchases = $query->get($filters);
        $purchases->through(fn (PartPurchase $purchase): array => PartPurchaseData::forIndex($purchase));

        return Inertia::render('App/PartPurchases/Index', [
            'purchases' => $purchases,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'type' => $filters['type'] ?? '',
                'xero' => $filters['xero'] ?? '',
                'date_from' => $filters['date_from'] ?? '',
                'date_to' => $filters['date_to'] ?? '',
                'sort' => $filters['sort'] ?? 'newest',
                'per_page' => (int) ($filters['per_page'] ?? 25),
            ],
            'summary' => $query->summary(),
            'list_view' => $views->forListing($request->user(), 'part_purchases'),
        ]);
    }

    public function create(Request $request, DealerContext $dealerContext): Response
    {
        Gate::authorize('create', PartPurchase::class);

        $type = PartPurchaseType::tryFrom((string) $request->query('type')) ?? PartPurchaseType::Invoice;
        $part = $request->integer('part_id')
            ? Part::query()
                ->forCurrentDealer()
                ->where('status', 'active')
                ->with('extra')
                ->findOrFail($request->integer('part_id'))
            : null;

        $inbox = $type === PartPurchaseType::Invoice ? app(IncomingInvoices::class)->prefill($request, 'parts-invoice') : null;
        if ($inbox) {
            $codes = collect($inbox['draft']['lines'] ?? [])->pluck('code')
                ->filter(fn ($code) => is_string($code) && trim($code) !== '')
                ->map(fn (string $code) => mb_strtoupper(trim($code)))->unique()->values();
            $inbox['part_matches'] = Part::query()->forDealer($dealerContext->id())->where('status', 'active')
                ->whereIn(DB::raw('UPPER(TRIM(code))'), $codes)->get(['id', 'code', 'name'])
                ->groupBy(fn (Part $part) => mb_strtoupper(trim($part->code)))
                ->map(fn ($matches) => $matches->count() === 1 ? $matches->first()->only(['id', 'code', 'name']) : null);
            $inbox['can_create_parts'] = Gate::allows('create', Part::class);
        }

        return $this->formResponse($type, $dealerContext->id(), initialPart: $part, inbox: $inbox);
    }

    public function createCreditNote(Request $request, int $partPurchase, DealerContext $dealerContext): Response
    {
        $purchase = $this->findPurchase($partPurchase, withDetails: true);

        Gate::authorize('view', $purchase);
        Gate::authorize('create', PartPurchase::class);

        abort_unless($purchase->type === PartPurchaseType::Invoice && $purchase->status === 'posted', 404);

        return $this->formResponse(PartPurchaseType::CreditNote, $dealerContext->id(), $purchase,
            inbox: app(IncomingInvoices::class)->prefill($request, 'parts-credit'));
    }

    public function store(StorePartPurchaseRequest $request, PostPartPurchase $post): RedirectResponse
    {
        $type = $request->validated('type') === PartPurchaseType::CreditNote->value ? 'parts-credit' : 'parts-invoice';
        $purchase = app(IncomingInvoices::class)->post($request, $type,
            fn () => $post->handle($request->validated(), $request->user()));

        $response = redirect()
            ->route('app.part-purchases.show', $purchase)
            ->with('status', $purchase->type === PartPurchaseType::CreditNote
                ? 'Supplier credit note posted successfully.'
                : 'Parts purchase invoice posted successfully.');

        return app(WorkflowXeroExport::class)->afterPosting($response, $request->user(), 'document', $purchase->financial_document_id,
            automatic: $purchase->type === PartPurchaseType::CreditNote || $request->filled('incoming_invoice_id'));
    }

    public function previewCsv(Request $request, PreviewPartPurchaseCsv $preview): JsonResponse
    {
        Gate::authorize('create', PartPurchase::class);
        $request->validate(['file' => ['required', 'file', 'extensions:csv', 'max:2048']]);

        return response()->json($preview->handle($request->file('file'), $request->user()));
    }

    public function show(int $partPurchase): Response
    {
        $purchase = $this->findPurchase($partPurchase, withDetails: true);

        Gate::authorize('view', $purchase);

        return Inertia::render('App/PartPurchases/Show', [
            'purchase' => PartPurchaseData::forShow($purchase),
            'actions' => [
                'credit_note_url' => $purchase->type === PartPurchaseType::Invoice
                    && $purchase->status === 'posted'
                    && Gate::allows('create', PartPurchase::class)
                        ? route('app.part-purchases.credit-note', $purchase)
                        : null,
            ],
        ]);
    }

    public function supplierMatches(Request $request): JsonResponse
    {
        Gate::authorize('create', PartPurchase::class);

        $search = trim((string) $request->query('search'));

        $recent = $search === '' && $request->boolean('recent');
        if (! $recent && mb_strlen($search) < 2) {
            return response()->json(['suppliers' => []]);
        }

        $suppliers = Contact::query()
            ->where('dealer_id', $request->user()->dealer_id)
            ->whereIn('status', ['active', 'contact'])
            ->whereIn('type', ['supplier', 'both'])
            ->when($recent, fn (Builder $query) => $query->recentUse($request->user()->dealer_id, 'parts_purchases', 'supplier_id', 'document_date', ['status' => 'posted']))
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

    public function partMatches(Request $request): JsonResponse
    {
        Gate::authorize('create', PartPurchase::class);

        $search = trim((string) $request->query('search'));

        if (mb_strlen($search) < 2) {
            return response()->json(['parts' => []]);
        }

        $parts = Part::query()
            ->forCurrentDealer()
            ->where('status', 'active')
            ->with('extra')
            ->where(function (Builder $query) use ($search): void {
                $query->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            })
            ->orderByRaw('CASE WHEN code = ? THEN 0 ELSE 1 END', [mb_strtoupper($search)])
            ->orderBy('code')
            ->limit(12)
            ->get()
            ->map(fn (Part $part): array => [
                'id' => (int) $part->getKey(),
                'code' => $part->code,
                'name' => $part->name,
                'stock' => $part->stock,
                'cost_price' => $part->extra?->cost_price ?? '0.00',
                'bin_number' => $part->extra?->bin_number,
            ]);

        return response()->json(['parts' => $parts]);
    }

    private function findPurchase(int $partPurchase, bool $withDetails = false): PartPurchase
    {
        return PartPurchase::query()
            ->forCurrentDealer()
            ->when($withDetails, fn (Builder $query): Builder => $query->with([
                'creditedPurchase',
                'lines.part',
                'postedBy:id,name',
                'supplier',
            ])->withCount('lines'))
            ->findOrFail($partPurchase);
    }

    private function formResponse(
        PartPurchaseType $type,
        int $dealerId,
        ?PartPurchase $creditedPurchase = null,
        ?Part $initialPart = null,
        ?array $inbox = null,
    ): Response {
        $prefill = null;

        if ($creditedPurchase !== null) {
            $lineIds = $creditedPurchase->lines->pluck('id');
            $creditedQuantities = PartPurchaseLine::query()
                ->whereIn('credited_purchase_line_id', $lineIds)
                ->whereHas('purchase', fn (Builder $query): Builder => $query->where('status', 'posted'))
                ->groupBy('credited_purchase_line_id')
                ->selectRaw('credited_purchase_line_id, SUM(qty) AS credited_qty')
                ->pluck('credited_qty', 'credited_purchase_line_id');

            $prefill = [
                'credited_purchase_id' => (int) $creditedPurchase->getKey(),
                'document' => PartPurchaseData::forIndex($creditedPurchase)['document'],
                'supplier_id' => (int) $creditedPurchase->supplier_id,
                'supplier_name' => $creditedPurchase->supplier_name_snapshot,
                'supplier_reference' => $creditedPurchase->supplier_reference,
                'lines' => $creditedPurchase->lines
                    ->map(function (PartPurchaseLine $line) use ($creditedQuantities): ?array {
                        $remaining = abs(DecimalQuantity::thousandths($line->qty))
                            - DecimalQuantity::thousandths((string) ($creditedQuantities[$line->getKey()] ?? 0));

                        if ($remaining <= 0 || DecimalQuantity::thousandths($line->qty) <= 0) {
                            return null;
                        }

                        return [
                            'part_id' => (int) $line->part_id,
                            'part_code' => $line->part_code_snapshot,
                            'part_name' => $line->description_snapshot,
                            'qty' => DecimalQuantity::decimal($remaining),
                            'max_qty' => DecimalQuantity::decimal($remaining),
                            'unit_cost_net' => $line->unit_cost_net,
                            'vat_rate' => $line->vat_rate,
                            'additional_description' => $line->additional_description_snapshot ?: $line->description_snapshot,
                            'credited_purchase_line_id' => (int) $line->getKey(),
                        ];
                    })
                    ->filter()
                    ->values()
                    ->all(),
            ];
        }

        $vatRates = VatType::query()
            ->where('dealer_id', $dealerId)
            ->where('status', 'active')
            ->where('type', 'purchases')
            ->where('parts', true)
            ->orderBy('rate')
            ->pluck('rate')
            ->unique()
            ->values()
            ->all();

        return Inertia::render('App/PartPurchases/Form', [
            'document_type' => $type->value,
            'prefill' => $prefill,
            'incoming_invoice' => $inbox,
            'initial_line' => $initialPart ? [
                'part_id' => (int) $initialPart->getKey(),
                'part_code' => $initialPart->code,
                'part_name' => $initialPart->name,
                'qty' => '1.000',
                'max_qty' => null,
                'unit_cost_net' => $initialPart->extra?->cost_price ?? '0.00',
                'vat_rate' => $vatRates[0] ?? '23.00',
                'additional_description' => $initialPart->name,
                'credited_purchase_line_id' => null,
            ] : null,
            'action' => route('app.part-purchases.store'),
            'supplier_matches_url' => route('app.part-purchases.supplier-matches'),
            'part_matches_url' => route('app.part-purchases.part-matches'),
            'csv_preview_url' => route('app.part-purchases.csv-preview'),
            'vat_rates' => $vatRates !== [] ? $vatRates : ['23.00'],
        ]);
    }

    private function supplierName(Contact $supplier): string
    {
        $company = trim((string) $supplier->name);

        if ($company !== '') {
            return $company;
        }

        $person = trim(implode(' ', array_filter([$supplier->first_name, $supplier->last_name])));

        return $person !== '' ? $person : "Supplier #{$supplier->getKey()}";
    }
}
