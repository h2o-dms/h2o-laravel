<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\PartSales\PartSaleIndexRequest;
use App\Http\Requests\PartSales\StorePartSaleRequest;
use App\Integrations\WorkflowXeroExport;
use App\ListViews\ListViewManager;
use App\Models\Contact;
use App\Models\Part;
use App\Models\PartSale;
use App\Models\PartSaleLine;
use App\Models\VatType;
use App\Parts\DecimalQuantity;
use App\Parts\Sales\ApprovePartQuote;
use App\Parts\Sales\PartSaleData;
use App\Parts\Sales\PartSaleDocumentType;
use App\Parts\Sales\PostPartSale;
use App\Parts\Sales\Queries\PartSaleIndexQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class PartSaleController extends Controller
{
    public function index(
        PartSaleIndexRequest $request,
        PartSaleIndexQuery $query,
        ListViewManager $views,
    ): Response {
        $filters = $request->validated();
        $sales = $query->get($filters);
        $sales->through(fn (PartSale $sale): array => PartSaleData::forIndex($sale));

        return Inertia::render('App/PartSales/Index', [
            'sales' => $sales,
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
            'list_view' => $views->forListing($request->user(), 'part_sales'),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', PartSale::class);

        $part = $request->integer('part_id') > 0
            ? Part::query()
                ->forCurrentDealer()
                ->where('status', 'active')
                ->with('extra')
                ->findOrFail($request->integer('part_id'))
            : null;

        return $this->formResponse(PartSaleDocumentType::Invoice, initialPart: $part);
    }

    public function createCreditNote(int $partSale): Response
    {
        $sale = $this->findSale($partSale, withDetails: true);
        Gate::authorize('createCreditNote', $sale);

        abort_if($sale->customer_id === null, 422, 'A customer credit note requires a linked customer.');

        return $this->formResponse(PartSaleDocumentType::CreditNote, creditedSale: $sale);
    }

    public function store(StorePartSaleRequest $request, PostPartSale $post): RedirectResponse
    {
        $sale = $post->handle($request->validated(), $request->user());
        $type = $sale->document_type instanceof PartSaleDocumentType
            ? $sale->document_type
            : PartSaleDocumentType::from((string) $sale->document_type);

        $response = redirect()
            ->route('app.part-sales.show', $sale)
            ->with('status', $type === PartSaleDocumentType::CreditNote
                ? 'Customer credit note posted and inventory restored.'
                : 'Parts invoice posted and inventory updated.');

        return app(WorkflowXeroExport::class)->afterPosting($response, $request->user(), 'document', $sale->financial_document_id,
            automatic: $type === PartSaleDocumentType::CreditNote);
    }

    public function show(int $partSale): Response
    {
        $sale = $this->findSale($partSale, withDetails: true);
        Gate::authorize('view', $sale);

        return Inertia::render('App/PartSales/Show', [
            'sale' => PartSaleData::forShow($sale),
            'actions' => [
                'approve_url' => $sale->document_type === PartSaleDocumentType::Quote && Gate::allows('create', PartSale::class)
                    ? route('app.part-sales.approve', $sale) : null,
                'credit_note_url' => Gate::allows('createCreditNote', $sale)
                    && $sale->customer_id !== null
                        ? route('app.part-sales.credit-note', $sale)
                        : null,
            ],
        ]);
    }

    public function approve(Request $request, int $partSale, ApprovePartQuote $approve): RedirectResponse
    {
        $sale = $this->findSale($partSale);
        Gate::authorize('view', $sale);
        Gate::authorize('create', PartSale::class);
        $request->validate(['confirmed' => ['accepted']]);
        $sale = $approve->handle($sale->id, $request->user());

        $response = redirect()->route('app.part-sales.show', $sale)->with('status', 'Parts quote approved. Invoice issued and stock updated.');

        return app(WorkflowXeroExport::class)->afterPosting($response, $request->user(), 'document', $sale->financial_document_id);
    }

    public function customerMatches(Request $request): JsonResponse
    {
        Gate::authorize('create', PartSale::class);
        $search = trim((string) $request->query('search'));

        $recent = $search === '' && $request->boolean('recent');
        if (! $recent && mb_strlen($search) < 2) {
            return response()->json(['customers' => []]);
        }

        $customers = Contact::query()
            ->forCurrentDealer()
            ->whereIn('status', ['active', 'contact'])
            ->whereIn('type', ['customer', 'both'])
            ->when($recent, fn (Builder $query) => $query->recentUse($request->user()->dealer_id, 'parts_sales', 'customer_id', 'document_date', ['status' => 'posted']))
            ->when(! $recent, fn (Builder $matches) => $matches->where(function (Builder $query) use ($search): void {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('alt_email', 'like', "%{$search}%")
                    ->orWhere('mobile', 'like', "%{$search}%")
                    ->orWhere('phone_number', 'like', "%{$search}%");
            }))
            ->orderBy('name')
            ->orderBy('first_name')
            ->limit($recent ? 5 : 12)
            ->get()
            ->map(fn (Contact $customer): array => [
                'id' => (int) $customer->getKey(),
                'name' => $this->customerName($customer),
                'email' => $customer->email,
                'phone' => $customer->mobile ?: $customer->phone_number,
            ]);

        return response()->json(['customers' => $customers]);
    }

    public function partMatches(Request $request): JsonResponse
    {
        Gate::authorize('create', PartSale::class);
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
                'unit_price_net' => $part->extra?->price ?? '0.00',
                'vat_rate' => $part->extra?->retail_vat ?? '23.00',
                'bin_number' => $part->extra?->bin_number,
            ]);

        return response()->json(['parts' => $parts]);
    }

    private function findSale(int $partSale, bool $withDetails = false): PartSale
    {
        return PartSale::query()
            ->forCurrentDealer()
            ->when($withDetails, fn (Builder $query): Builder => $query->with([
                'creditedSale' => fn ($query) => $query->where('dealer_id', auth()->user()->dealer_id),
                'creditNotes' => fn ($query) => $query->where('dealer_id', auth()->user()->dealer_id)->where('document_type', 'credit_note')->where('status', 'posted'),
                'customer',
                'lines.part',
                'postedBy:id,name',
            ])->withCount('lines'))
            ->findOrFail($partSale);
    }

    private function formResponse(
        PartSaleDocumentType $type,
        ?PartSale $creditedSale = null,
        ?Part $initialPart = null,
    ): Response {
        $prefill = null;

        if ($creditedSale !== null) {
            $lineIds = $creditedSale->lines->pluck('id');
            $creditedQuantities = PartSaleLine::query()
                ->whereIn('credited_part_sale_line_id', $lineIds)
                ->whereHas('partSale', fn (Builder $query): Builder => $query
                    ->where('document_type', PartSaleDocumentType::CreditNote->value)
                    ->where('status', 'posted'))
                ->groupBy('credited_part_sale_line_id')
                ->selectRaw('credited_part_sale_line_id, SUM(quantity) AS credited_quantity')
                ->pluck('credited_quantity', 'credited_part_sale_line_id');

            $prefill = [
                'credited_sale_id' => (int) $creditedSale->getKey(),
                'document' => PartSaleData::documentLabel($creditedSale),
                'customer_id' => (int) $creditedSale->customer_id,
                'customer_name' => $creditedSale->customer_name_snapshot,
                'lines' => $creditedSale->lines
                    ->map(function (PartSaleLine $line) use ($creditedQuantities): ?array {
                        $remaining = DecimalQuantity::thousandths((string) $line->quantity)
                            - DecimalQuantity::thousandths((string) ($creditedQuantities[$line->getKey()] ?? 0));

                        if ($remaining <= 0) {
                            return null;
                        }

                        if ((float) $line->unit_price_after_discount_net < 0) {
                            return null;
                        }

                        return [
                            'part_id' => (int) $line->part_id,
                            'part_code' => $line->part_code_snapshot,
                            'part_name' => $line->description_snapshot,
                            'quantity' => DecimalQuantity::decimal($remaining),
                            'max_quantity' => DecimalQuantity::decimal($remaining),
                            'unit_price_net' => $line->unit_price_net,
                            'max_unit_price_net' => $line->unit_price_net,
                            'discount_rate' => $line->discount_rate,
                            'vat_rate' => $line->vat_rate,
                            'additional_description' => $line->additional_description_snapshot ?: $line->description_snapshot,
                            'credited_part_sale_line_id' => (int) $line->getKey(),
                        ];
                    })
                    ->filter()
                    ->values()
                    ->all(),
            ];
        }

        $vatRates = VatType::query()
            ->forCurrentDealer()
            ->where('status', 'active')
            ->where('type', 'sales')
            ->where('parts', true)
            ->orderBy('rate')
            ->pluck('rate')
            ->unique()
            ->values()
            ->all();

        return Inertia::render('App/PartSales/Form', [
            'document_type' => $type->value,
            'prefill' => $prefill,
            'initial_line' => $initialPart ? [
                'part_id' => (int) $initialPart->getKey(),
                'part_code' => $initialPart->code,
                'part_name' => $initialPart->name,
                'quantity' => '1.000',
                'max_quantity' => null,
                'unit_price_net' => $initialPart->extra?->price ?? '0.00',
                'discount_rate' => '0.00',
                'vat_rate' => $initialPart->extra?->retail_vat ?? ($vatRates[0] ?? '23.00'),
                'additional_description' => $initialPart->name,
                'credited_part_sale_line_id' => null,
            ] : null,
            'action' => route('app.part-sales.store'),
            'customer_matches_url' => route('app.part-sales.customer-matches'),
            'part_matches_url' => route('app.part-sales.part-matches'),
            'vat_rates' => $vatRates !== [] ? $vatRates : ['23.00'],
            'document_date' => now(config('h2o.display_timezone'))->toDateString(),
        ]);
    }

    private function customerName(Contact $customer): string
    {
        $company = trim((string) $customer->name);

        if ($company !== '') {
            return $company;
        }

        $person = trim(implode(' ', array_filter([$customer->first_name, $customer->last_name])));

        return $person !== '' ? $person : "Customer #{$customer->getKey()}";
    }
}
