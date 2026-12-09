<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Integrations\DealerIntegrationSettings;
use App\Integrations\XeroAccountCodes;
use App\Integrations\XeroAccountMappings;
use App\Integrations\XeroAccountingClient;
use App\Invoices\IncomingInvoices;
use App\Models\FinancialDocument;
use App\Models\Integration;
use App\Models\PartPurchase;
use App\Models\VatType;
use App\Models\Vehicle;
use App\Models\VehicleType;
use App\Models\XeroSync;
use App\Parts\Purchases\PartPurchaseType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class IncomingInvoiceController extends Controller
{
    public function __construct(private readonly IncomingInvoices $invoices) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->invoices->canReview($user), 403);
        $filter = $request->query('status') === 'history' ? 'history' : 'pending';
        $inbox = DB::table('invoice_inboxes')->where('dealer_id', $user->dealer_id)->where('enabled', true)->first(['address']);
        $rows = $this->invoices->rows($user->dealer_id)
            ->when(! $this->invoices->canReview($user, 'vehicle-invoice'), fn ($query) => $query->whereIn('type', ['parts-invoice', 'parts-credit']))
            ->whereIn('status', $filter === 'history' ? ['approved', 'closed'] : ['queued', 'review', 'failed'])
            ->orderByDesc('id')->paginate(30, ['id', 'filename', 'received_at', 'type', 'status', 'issue'])->withQueryString();

        return Inertia::render('App/IncomingInvoices/Index', [
            'invoices' => $rows, 'filter' => $filter, 'types' => IncomingInvoices::TYPES,
            'address' => $inbox?->address,
            'upload_url' => $inbox && $this->invoices->canReview($user, 'vehicle-invoice') ? route('app.incoming-invoices.store') : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->invoices->canReview($user, 'vehicle-invoice'), 403);
        $data = $request->validate(['pdf' => ['required', 'file', 'mimes:pdf', 'max:9765']]);
        $file = $data['pdf'];
        $queued = $this->invoices->receive($user->dealer_id, $file->getClientOriginalName(), $file->get(), null, false);

        return back()->with($queued ? 'status' : 'error', $queued ? 'Supplier PDF queued for review.' : 'The invoice is already in the inbox or this inbox is disabled.');
    }

    public function show(Request $request, int $invoice): Response
    {
        $row = $this->invoice($request, $invoice);
        $user = $request->user();
        $draft = json_decode($row->draft ?? '', true) ?: [];
        $types = array_filter(IncomingInvoices::TYPES, fn (string $type): bool => $this->invoices->canPost($user, $type), ARRAY_FILTER_USE_KEY);
        $lookup = $request->validate(['original' => ['nullable', 'string', 'max:100']])['original'] ?? '';
        $originals = [];
        if ($row->status === 'review' && ! $row->manual_review && isset($types[$row->type])) {
            if ($row->type === 'parts-credit' && $lookup !== '') {
                $originals = PartPurchase::query()->forDealer($user->dealer_id)
                    ->where('type', PartPurchaseType::Invoice->value)->where('status', 'posted')
                    ->where(fn ($query) => $query->where('supplier_reference', 'like', $lookup.'%')
                        ->when(ctype_digit($lookup), fn ($query) => $query->orWhere('number', $lookup)))
                    ->orderByDesc('id')->limit(15)->get(['id', 'number', 'supplier_name_snapshot', 'supplier_reference'])
                    ->filter(fn ($purchase) => $user->can('view', $purchase))->map(fn (PartPurchase $purchase) => [
                        'label' => '#'.$purchase->number.' · '.$purchase->supplier_name_snapshot.' · '.$purchase->supplier_reference,
                        'url' => route('app.part-purchases.credit-note', [$purchase, 'incoming_invoice' => $invoice]),
                    ])->values();
            } elseif ($row->type === 'vehicle-credit') {
                $registration = $this->vehicleIdentifier($lookup ?: ($draft['registration'] ?? ''));
                $vin = $this->vehicleIdentifier($lookup ?: ($draft['vin'] ?? ''));
                if ($lookup === '' && strlen($vin) >= 8 && $registration === substr($vin, -8)) {
                    $registration = '';
                }
                if ($registration !== '' || $vin !== '') {
                    $originals = Vehicle::query()->forDealer($user->dealer_id)->where('archive', false)
                        ->where(function ($query) use ($registration, $vin): void {
                            if ($registration !== '') {
                                $query->whereRaw("UPPER(REPLACE(REPLACE(registration, ' ', ''), '-', '')) = ?", [$registration]);
                            }
                            if ($vin !== '') {
                                $query->orWhereRaw("UPPER(REPLACE(REPLACE(chassis, ' ', ''), '-', '')) = ?", [$vin]);
                            }
                        })
                        ->with('extra')->orderByDesc('id')->limit(15)->get()
                        ->filter(fn (Vehicle $vehicle) => $user->can('createSupplierCreditNote', $vehicle))->map(fn (Vehicle $vehicle) => [
                            'label' => $vehicle->registration.' · Stock #'.$vehicle->stock_number.' · '.$vehicle->supplier_name,
                            'submit_url' => route('app.vehicles.supplier-credit-note', $vehicle),
                        ])->values();
                }
            }
        }

        $route = match ($row->type) {
            'parts-invoice' => 'app.part-purchases.create',
            'transaction-invoice' => 'app.overheads.create',
            'vehicle-invoice' => 'app.vehicles.create',
            default => null,
        };
        $recordRoute = match ($row->type) {
            'parts-invoice', 'parts-credit' => 'app.part-purchases.show',
            'transaction-invoice' => 'app.overheads.show',
            'vehicle-invoice' => 'app.vehicles.show',
            'vehicle-credit' => 'app.financial-documents.show',
            default => null,
        };
        $page = (array) $row;
        unset($page['draft']);
        $recordId = $row->type === 'vehicle-credit' ? $row->financial_document_id : $row->record_id;

        return Inertia::render('App/IncomingInvoices/Show', [
            'invoice' => $page, 'draft' => $draft, 'types' => $types, 'originals' => $originals, 'lookup' => $lookup,
            'url' => route('app.incoming-invoices.show', $invoice),
            'pdf_url' => $row->has_pdf ? route('app.incoming-invoices.pdf', $invoice) : null,
            'approved_pdf_url' => $row->has_combined_pdf ? route('app.incoming-invoices.pdf', [$invoice, 'approved' => 1]) : null,
            'post_url' => $route && $row->status === 'review' && $row->has_pdf && ! $row->manual_review && isset($types[$row->type])
                ? route($route, ['incoming_invoice' => $invoice]) : null,
            'record_url' => $recordRoute && $recordId ? route($recordRoute, $recordId) : null,
            'can_close' => $this->invoices->canReview($user, 'vehicle-invoice'),
            'retry_attachment_url' => $row->status === 'approved' && $row->xero_attachment_failed && $row->financial_document_id
                && Gate::allows('updateAny', Integration::class) ? route('app.incoming-invoices.retry-attachment', $invoice) : null,
        ]);
    }

    public function update(Request $request, int $invoice): RedirectResponse
    {
        $row = $this->invoice($request, $invoice);
        $user = $request->user();
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:0'],
            'action' => ['required', 'in:classify,retry,close'],
            'type' => ['required_if:action,classify', 'nullable', Rule::in(array_keys(IncomingInvoices::TYPES))],
        ]);

        $changes = match ($data['action']) {
            'classify' => $row->has_pdf && ! $row->manual_review && $this->invoices->canPost($user, $data['type'])
                ? ['type' => $data['type'], 'status' => 'review'] : null,
            'retry' => $row->status === 'failed' && $row->has_pdf && ! $row->manual_review
                ? ['status' => 'queued', 'issue' => null] : null,
            'close' => $this->invoices->canReview($user, 'vehicle-invoice') ? ['status' => 'closed'] : null,
        };
        abort_unless($changes, 403);
        $updated = $this->invoices->rows($user->dealer_id)->where('id', $invoice)
            ->where('revision', $data['revision'])->whereIn('status', ['queued', 'review', 'failed'])
            ->update($changes + ['revision' => (int) $data['revision'] + 1]);
        if (! $updated) {
            throw ValidationException::withMessages(['revision' => 'The invoice changed. Reopen it from the inbox.']);
        }

        return back()->with('status', 'Invoice review updated.');
    }

    public function pdf(Request $request, int $invoice): HttpResponse
    {
        $row = $this->invoice($request, $invoice);
        $column = $request->boolean('approved') && $row->status === 'approved' ? 'combined_pdf' : 'source_pdf';
        $pdf = $this->invoices->rows($row->dealer_id)->where('id', $row->id)->value($column) ?? abort(404);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="supplier-invoice-'.$row->id.'.pdf"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function retryAttachment(Request $request, int $invoice): RedirectResponse
    {
        Gate::authorize('updateAny', Integration::class);
        $row = $this->invoice($request, $invoice);
        abort_unless($row->status === 'approved' && $row->has_pdf && $row->financial_document_id, 404);
        $document = FinancialDocument::query()->forCurrentDealer()->findOrFail($row->financial_document_id);
        Gate::authorize('view', $document);
        $sync = XeroSync::query()->forCurrentDealer()
            ->where('entity_type', 'document')->where('entity_id', $document->id)->where('status', 'synced')->firstOrFail();
        $this->invoices->attachToXero($document, $sync);
        $uploaded = $this->invoices->rows($row->dealer_id)->where('id', $row->id)->whereNotNull('xero_attachment_at')->exists();

        return back()->with($uploaded ? 'status' : 'error', $uploaded ? 'Supplier PDF attached in Xero.' : 'The invoice is posted. Check the original Xero organisation and attachment permission before retrying.');
    }

    public function vehicleVat(Request $request, int $invoice, XeroAccountingClient $xero, XeroAccountMappings $mappings, DealerIntegrationSettings $settings): JsonResponse
    {
        $row = $this->invoice($request, $invoice);
        abort_unless($row->type === 'vehicle-invoice' && $row->status === 'review' && ! $row->manual_review && $row->has_pdf
            && $this->invoices->canPost($request->user(), 'vehicle-invoice'), 404);
        $data = $request->validate(['vehicle_type' => ['required', 'integer', 'min:1']]);
        $type = VehicleType::query()->forDealer($row->dealer_id)->where('status', 'active')->findOrFail($data['vehicle_type']);
        $draft = json_decode($row->draft ?? '', true) ?: [];
        $rates = collect($draft['lines'] ?? [])->pluck('vatRate')->filter(fn ($rate) => is_numeric($rate))
            ->map(fn ($rate) => (float) $rate)->unique()->values();
        if ($rates->count() !== 1) {
            return response()->json(['vat_type_id' => null]);
        }

        $catalogue = $xero->catalogue($row->dealer_id);
        $configuration = $mappings->configuration($row->dealer_id, $catalogue['tenant']);
        $scope = 'vehicle-'.$type->id;
        $allowed = $configuration[$scope] ?? [];
        $key = in_array(strtolower(trim($type->type)), ['new', 'new vehicle'], true) ? 'new_vehicle_purchases' : 'used_vehicle_purchases';
        $fallback = $settings->xeroAccountCode($row->dealer_id, $key);
        $choices = array_column(XeroAccountCodes::choices($catalogue['accounts'])[$key], 'code');
        $accounts = collect($catalogue['accounts'])->keyBy('Code');
        $taxes = collect($catalogue['rates'])->keyBy('TaxType');
        $rate = $rates->sole();
        $candidates = VatType::query()->forDealer($row->dealer_id)->where('status', 'active')
            ->where('type', 'purchases')->where('applies_to_vehicles', true)->where('parts', false)->where('rate', $rate)->get()->filter(
                function (VatType $vat) use ($configuration, $scope, $allowed, $type, $fallback, $choices, $accounts, $taxes, $rate): bool {
                    $account = ($configuration['defaults-'.$scope]['purchase'.ucfirst((string) $vat->scheme)] ?? '')
                        ?: $type->xeroCode('purchase', $vat->scheme, $fallback);
                    $tax = $taxes[$accounts[$account]['TaxType'] ?? ''] ?? [];
                    return in_array($account, $choices, true) && (! $allowed || in_array($account, $allowed, true))
                        && XeroAccountMappings::purchaseTax($tax)
                        && abs((float) ($tax['EffectiveRate'] ?? $tax['DisplayTaxRate'] ?? -1) - $rate) < 0.001;
                },
            );

        return response()->json(['vat_type_id' => $candidates->count() === 1 ? $candidates->sole()->id : null]);
    }

    private function vehicleIdentifier(string $value): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper($value));
    }

    private function invoice(Request $request, int $id): object
    {
        $user = $request->user();
        abort_unless($this->invoices->canReview($user), 403);
        $row = $this->invoices->rows($user->dealer_id)->where('id', $id)
            ->select(['id', 'dealer_id', 'filename', 'received_at', 'type', 'status', 'issue', 'manual_review', 'draft', 'revision', 'record_id', 'financial_document_id', 'xero_attachment_failed'])
            ->selectRaw('source_pdf IS NOT NULL AS has_pdf, combined_pdf IS NOT NULL AS has_combined_pdf')->first() ?? abort(404);
        abort_unless($this->invoices->canReview($user, $row->type), 404);

        return $row;
    }
}
