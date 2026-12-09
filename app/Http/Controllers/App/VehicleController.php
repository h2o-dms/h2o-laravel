<?php

namespace App\Http\Controllers\App;

use App\Automations\AutomationRunner;
use App\Costs\SaveAppliedVehicleCost;
use App\CustomFields\DealerCustomFieldManager;
use App\Exports\ListingExcel;
use App\Http\Controllers\Controller;
use App\Invoices\IncomingInvoices;
use App\Http\Requests\Vehicles\ArchiveVehicleRequest;
use App\Http\Requests\Vehicles\CreateVehicleSupplierCreditNoteRequest;
use App\Http\Requests\Vehicles\StoreVehicleRequest;
use App\Http\Requests\Vehicles\UpdateVehicleRequest;
use App\Http\Requests\Vehicles\VehicleIndexRequest;
use App\Integrations\DealerIntegrationSettings;
use App\Integrations\WorkflowXeroExport;
use App\ListViews\ListingCounts;
use App\ListViews\ListViewManager;
use App\Models\AppliedCost;
use App\Models\Category;
use App\Models\Contact;
use App\Models\Cost;
use App\Models\Dealer;
use App\Models\JobCard;
use App\Models\Sale;
use App\Models\VatType;
use App\Models\Vehicle;
use App\Models\VehicleExtra;
use App\Models\VehicleType;
use App\Tenancy\DealerContext;
use App\Vehicles\LoadVehicleDetails;
use App\Vehicles\PostVehicleSupplierCreditNote;
use App\Vehicles\Queries\VehicleIndexQuery;
use App\Vehicles\RecordVehicleRetailPrice;
use App\Vehicles\VehicleData;
use App\Vehicles\VehicleOptions;
use App\Vehicles\VehiclePriceChecker;
use App\Vehicles\VehicleStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VehicleController extends Controller
{
    public function index(
        VehicleIndexRequest $request,
        VehicleIndexQuery $query,
        DealerContext $dealerContext,
        ListViewManager $views,
        VehiclePriceChecker $priceChecker,
    ): Response|StreamedResponse {
        $filters = $request->filters();

        $priceCheckInterval = (int) $dealerContext->dealer()->price_check;
        $format = function (Vehicle $vehicle) use ($request, $views, $priceChecker, $priceCheckInterval): array {
            return [
                ...VehicleData::forIndex(
                    $vehicle,
                    $views->customValues($request->user(), 'vehicles', $vehicle->extra?->custom),
                    Gate::allows('viewPurchaseAccounting', $vehicle),
                ),
                'price_checker_days' => $priceChecker->days($vehicle, $priceCheckInterval),
                'price_checker_url' => Gate::allows('updatePriceCheck', $vehicle)
                    ? route('app.vehicles.price-checker.update', $vehicle)
                    : null,
            ];
        };
        if ($request->route('excel')) {
            return ListingExcel::query($query->query($filters), $format, $views->forListing($request->user(), 'vehicles'));
        }
        $vehicles = $query->get($filters)->through($format);

        $currentStock = Vehicle::query()
            ->forCurrentDealer()
            ->whereIn('status', VehicleStatus::activeValues());
        $statusCounts = (clone $currentStock)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');
        $dates = (clone $currentStock)
            ->whereNotNull('date_bought')
            ->pluck('date_bought');
        $averageDays = $dates->isEmpty()
            ? 0
            : (int) round($dates->average(fn (mixed $date): int => Carbon::parse($date)->startOfDay()->diffInDays(now()->startOfDay())));

        return Inertia::render('App/Vehicles/Index', [
            'stock_list_counts' => ListingCounts::group($query->query([...$filters, 'category_id' => null, 'status' => 'stock']), 'vehicles.category_id'),
            'vehicles' => $vehicles,
            'filters' => $filters,
            'statuses' => VehicleStatus::stockFilterOptions(),
            'vehicle_types' => $this->vehicleTypeOptions($dealerContext->id()),
            'stock_lists' => $this->stockListOptions($dealerContext->id()),
            'list_view' => $views->forListing($request->user(), 'vehicles'),
            'summary' => [
                'current_stock' => (int) $statusCounts->sum(),
                'in_stock' => (int) ($statusCounts[VehicleStatus::Stock->value] ?? 0),
                'awaiting_invoice' => (int) ($statusCounts[VehicleStatus::AwaitingInvoice->value] ?? 0),
                'awaiting_approval' => (int) ($statusCounts[VehicleStatus::AwaitingApproval->value] ?? 0),
                'average_days' => $averageDays,
            ],
        ]);
    }

    public function create(
        Request $request,
        VehicleOptions $options,
        DealerIntegrationSettings $integrationSettings,
        DealerContext $dealerContext,
    ): Response {
        Gate::authorize('create', Vehicle::class);

        $vehicle = new Vehicle([
            'stock_number' => $this->nextStockNumber($dealerContext->id()),
            'date_bought' => now(),
            'ready_for_sale' => 'no',
        ]);

        return Inertia::render('App/Vehicles/Form', [
            'mode' => 'create',
            'incoming_invoice' => app(IncomingInvoices::class)->prefill($request, 'vehicle-invoice'),
            'purchase_cost_options' => Cost::query()->forDealer($dealerContext->id())->where('status', 'active')
                ->whereNotIn('category_key', ['overhead', 'transactions', 'quote_add_on'])->orderBy('name')->get(['id', 'name', 'default_amount']),
            'vehicle' => VehicleData::forForm($vehicle),
            'options' => $options->forDealer($dealerContext->id()),
            'action' => route('app.vehicles.store'),
            'supplier_matches_url' => route('app.vehicles.supplier-matches'),
            'motorcheck' => $this->motorcheckData($integrationSettings, $dealerContext->id()),
            'custom_fields' => app(DealerCustomFieldManager::class)->definitions($dealerContext->id(), 'current stock'),
        ]);
    }

    public function store(
        StoreVehicleRequest $request,
        DealerContext $dealerContext,
        AutomationRunner $automations,
    ): RedirectResponse {
        $vehicle = app(IncomingInvoices::class)->post($request, 'vehicle-invoice', fn () => DB::transaction(function () use ($request, $dealerContext): Vehicle {
            Dealer::query()->whereKey($dealerContext->id())->lockForUpdate()->firstOrFail();

            $vehicleType = VehicleType::query()->findOrFail($request->integer('vehicle_type_id'));
            $vatType = VatType::query()->findOrFail($request->integer('vat_type_id'));
            $supplier = Contact::query()->findOrFail($request->integer('supplier_id'));
            $purchasePrice = (float) $request->validated('purchase_price');
            $vat = $this->inclusiveVat($purchasePrice, (float) $vatType->rate);

            $vehicle = Vehicle::query()->create([
                ...$request->vehicleAttributes(),
                'dealer_id' => $dealerContext->id(),
                'status' => VehicleStatus::Stock->value,
                'created_date' => now(),
                'added_by' => $request->user()->name,
                'stock_number' => $this->nextStockNumber($dealerContext->id()),
                'supplier_name' => $this->contactName($supplier),
                'type' => strtolower((string) $vehicleType->type),
                'vat' => $vat,
                'sticker_price' => $request->validated('sticker_price') ?? 0,
                'reg_book' => $request->validated('reg_book') ?? '',
                'total_cost' => $purchasePrice,
                'total_cost_inc_vat' => $purchasePrice,
                'archive' => 0,
            ]);

            VehicleExtra::query()->create([
                ...$this->extraDefaults(),
                ...$request->extraAttributes(),
                'id' => $vehicle->getKey(),
            ]);
            app(RecordVehicleRetailPrice::class)->handle($vehicle, '0', $request->user(), created: true);
            foreach (($request->validated('purchase_costs') ?? []) as $row) {
                $cost = Cost::query()->forDealer($dealerContext->id())->where('status', 'active')
                    ->whereNotIn('category_key', ['overhead', 'transactions', 'quote_add_on'])->lockForUpdate()->findOrFail($row['cost_id']);
                app(SaveAppliedVehicleCost::class)->handle($vehicle, $cost, $request->user(), (string) $row['net_amount'], $vehicle->date_bought->toDateString())
                    ->update(['is_supplier_invoice' => true]);
            }

            return $vehicle;
        }, 3));

        $automations->vehicleCreated($vehicle, $request->user());

        $response = redirect()
            ->route('app.vehicles.show', $vehicle)
            ->with('status', 'Vehicle added to current stock.');

        return app(WorkflowXeroExport::class)->afterPosting($response, $request->user(), 'vehicle', $vehicle->id,
            automatic: $request->filled('incoming_invoice_id'));
    }

    public function show(
        int $vehicle,
        VehiclePriceChecker $priceChecker,
        DealerContext $dealerContext,
    ): Response {
        $vehicle = $this->findVehicle($vehicle, withDetails: true);

        Gate::authorize('view', $vehicle);

        $canViewPurchaseAccounting = Gate::allows('viewPurchaseAccounting', $vehicle);
        $canViewInvoice = Gate::allows('viewInvoice', $vehicle);
        $canUpdate = Gate::allows('update', $vehicle);

        if ($canViewPurchaseAccounting || $canViewInvoice) {
            $currentSale = Sale::query()
                ->where('dealer_id', $vehicle->dealer_id)
                ->where('vehicle_id', $vehicle->id)
                ->whereNotIn('status', ['cancelled', 'deleted', 'credited'])
                ->with([
                    'customer',
                    'salesperson',
                    'extra.tradeVehicle',
                    'extra.vatType',
                    'financial',
                    'charges' => fn ($query) => $query
                        ->where('dealer_id', $vehicle->dealer_id)
                        ->where('status', 'active')
                        ->orderBy('sort_order')
                        ->orderBy('id'),
                ])
                ->orderByDesc('id')
                ->first();

            $vehicle->setRelation('currentSale', $currentSale);
        }

        $vehicleData = VehicleData::forShow(
            $vehicle,
            $canViewPurchaseAccounting,
            $canViewInvoice,
        );
        $vehicleData['price_check_days'] = $priceChecker->days(
            $vehicle,
            (int) $dealerContext->dealer()->price_check,
        );

        $saleActionUrl = null;
        $saleActionLabel = null;

        if (Gate::allows('create', Sale::class)
            && $vehicle->status === VehicleStatus::Stock->value
            && ! $vehicle->currentSale) {
            $saleActionUrl = route('app.vehicle-sales.create', $vehicle);
            $saleActionLabel = 'Send to awaiting invoice';
        } elseif ($vehicle->currentSale
            && in_array($vehicle->status, [
                VehicleStatus::AwaitingInvoice->value,
                VehicleStatus::AwaitingApproval->value,
            ], true)) {
            if (Gate::allows('update', $vehicle->currentSale)) {
                $saleActionUrl = route('app.vehicle-sales.edit', $vehicle->currentSale);
            } elseif (Gate::allows('view', $vehicle->currentSale)) {
                $saleActionUrl = route('app.vehicle-sales.show', $vehicle->currentSale);
            }

            $saleActionLabel = $saleActionUrl ? 'Complete sale' : null;
        }

        return Inertia::render('App/Vehicles/Show', [
            'vehicle' => $vehicleData,
            'demo_url' => Gate::allows('demo', $vehicle) ? route('app.vehicles.demo.create', $vehicle) : null,
            'actions' => [
                'edit_url' => $canUpdate
                    ? route('app.vehicles.edit', $vehicle)
                    : null,
                'sell_url' => $saleActionUrl,
                'sell_label' => $saleActionLabel,
                'job_card_create_url' => $vehicle->isCurrentStock()
                    && Gate::allows('create', JobCard::class)
                    ? route('app.job-cards.create', ['vehicle_id' => $vehicle->getKey()])
                    : null,
                'supplier_invoice_xero_url' => Gate::allows('sendSupplierInvoiceToXero', $vehicle)
                    && app(DealerIntegrationSettings::class)->xeroConnection($vehicle->dealer_id)
                    ? route('app.vehicles.purchase-bill.show', $vehicle)
                    : null,
                'archive_url' => Gate::allows('archive', $vehicle)
                    ? route('app.vehicles.archive', $vehicle)
                    : null,
                'supplier_credit_note_url' => Gate::allows('createSupplierCreditNote', $vehicle)
                    ? route('app.vehicles.supplier-credit-note', $vehicle)
                    : null,
                'cost_create_url' => Gate::allows('create', [AppliedCost::class, $vehicle])
                    ? route('app.vehicles.costs.create', $vehicle)
                    : null,
                'note_store_url' => $canUpdate
                    ? route('app.vehicles.notes.store', $vehicle)
                    : null,
                'document_store_url' => $canUpdate
                    ? route('app.vehicles.documents.store', $vehicle)
                    : null,
                'price_check_url' => Gate::allows('updatePriceCheck', $vehicle)
                    ? route('app.vehicles.price-checker.update', $vehicle)
                    : null,
                'sales_sheet_url' => $vehicle->currentSale && Gate::allows('printSalesSheet', $vehicle->currentSale)
                    ? route('app.vehicle-sales.sales-sheet', $vehicle->currentSale) : null,
                'simi_pdf_url' => $vehicle->currentSale && Gate::allows('printSimi', $vehicle->currentSale)
                    ? route('app.vehicle-sales.simi', $vehicle->currentSale) : null,
                'simi_send_url' => $vehicle->currentSale && Gate::allows('printSimi', $vehicle->currentSale)
                    ? route('app.vehicle-sales.show', $vehicle->currentSale) : null,
            ],
        ]);
    }

    public function edit(
        int $vehicle,
        VehicleOptions $options,
        DealerIntegrationSettings $integrationSettings,
        DealerContext $dealerContext,
    ): Response {
        $vehicle = $this->findVehicle($vehicle);

        Gate::authorize('update', $vehicle);

        return Inertia::render('App/Vehicles/Form', [
            'mode' => 'edit',
            'vehicle' => VehicleData::forForm($vehicle),
            'options' => $options->forDealer($dealerContext->id()),
            'action' => route('app.vehicles.update', $vehicle),
            'supplier_matches_url' => route('app.vehicles.supplier-matches'),
            'motorcheck' => $this->motorcheckData($integrationSettings, $dealerContext->id()),
            'custom_fields' => app(DealerCustomFieldManager::class)->definitions(
                $dealerContext->id(),
                'current stock',
                $vehicle->extra?->custom,
            ),
        ]);
    }

    public function update(UpdateVehicleRequest $request, int $vehicle): RedirectResponse
    {
        $vehicle = $this->findVehicle($vehicle);

        Gate::authorize('update', $vehicle);

        DB::transaction(function () use ($request, $vehicle): void {
            $vehicle = Vehicle::query()->forCurrentDealer()->with('extra')->lockForUpdate()->findOrFail($vehicle->id);
            Gate::authorize('update', $vehicle);
            $oldRetailPrice = (string) $vehicle->sticker_price;
            $vehicleType = VehicleType::query()->findOrFail($request->integer('vehicle_type_id'));
            $vatType = VatType::query()->findOrFail($request->integer('vat_type_id'));
            $supplier = Contact::query()->findOrFail($request->integer('supplier_id'));
            $purchasePrice = (float) $request->validated('purchase_price');

            $vehicle->update([
                ...$request->vehicleAttributes(),
                'supplier_name' => $this->contactName($supplier),
                'type' => strtolower((string) $vehicleType->type),
                'vat' => $this->inclusiveVat($purchasePrice, (float) $vatType->rate),
                'sticker_price' => $request->validated('sticker_price') ?? 0,
                'reg_book' => $request->validated('reg_book') ?? '',
            ]);
            $extra = $vehicle->extra ?? new VehicleExtra([
                ...$this->extraDefaults(),
                'id' => $vehicle->getKey(),
            ]);
            $extra->fill($request->extraAttributes())->save();
            app(RecordVehicleRetailPrice::class)->handle($vehicle, $oldRetailPrice, $request->user());
        }, 3);

        return redirect()
            ->route('app.vehicles.show', $vehicle)
            ->with('status', 'Vehicle updated successfully.');
    }

    public function archive(
        ArchiveVehicleRequest $request,
        int $vehicle,
        DealerContext $dealerContext,
    ): RedirectResponse {
        $vehicle = DB::transaction(function () use ($request, $vehicle, $dealerContext): Vehicle {
            $vehicle = Vehicle::query()
                ->forCurrentDealer()
                ->with('extra')
                ->lockForUpdate()
                ->findOrFail($vehicle);

            Gate::authorize('archive', $vehicle);

            $reason = $request->validated('reason');
            $vehicle->update([
                'status' => VehicleStatus::Archived->value,
                'archive' => true,
                'archive_reason' => $reason,
                'archive_by' => Str::limit(
                    $request->user()->name.' - '.$request->user()->getKey(),
                    100,
                    '',
                ),
            ]);

            $vehicle->extra?->update(['advertise' => 'no']);
            $vehicle->notes()->create([
                'dealer_id' => $dealerContext->id(),
                'content' => $reason,
                'author_user_id' => $request->user()->getKey(),
                'author_name' => $request->user()->name,
                'type' => 'general',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $vehicle;
        }, 3);

        return redirect()
            ->route('app.vehicles.show', $vehicle)
            ->with('status', 'Vehicle archived successfully.');
    }

    public function supplierCreditNote(
        CreateVehicleSupplierCreditNoteRequest $request,
        int $vehicle,
        PostVehicleSupplierCreditNote $post,
    ): RedirectResponse {
        $vehicle = $this->findVehicle($vehicle);
        $credit = app(IncomingInvoices::class)->post($request, 'vehicle-credit',
            fn () => $post->handle($vehicle, $request->validated(), $request->user()), (int) $vehicle->supplier_id);

        $response = redirect()->route('app.financial-documents.show', $credit->financial_document_id);
        if (! $credit->wasRecentlyCreated) {
            return $response->with('status', 'A supplier credit note has already been posted for this vehicle.');
        }

        $response->with('status', "Vehicle returned to supplier on SCN-{$credit->number}.");

        return app(WorkflowXeroExport::class)->afterPosting($response, $request->user(), 'document', $credit->financial_document_id, automatic: true);
    }

    public function supplierMatches(Request $request): JsonResponse
    {
        Gate::authorize('create', Vehicle::class);

        $term = trim((string) $request->query('search'));

        $recent = $term === '' && $request->boolean('recent');
        if (! $recent && mb_strlen($term) < 2) {
            return response()->json(['suppliers' => []]);
        }

        $search = '%'.$term.'%';
        $suppliers = Contact::query()
            ->forCurrentDealer()
            ->where('status', 'active')
            ->whereIn('type', ['supplier', 'both'])
            ->when($recent, fn (Builder $query) => $query->recentUse($request->user()->dealer_id, 'vehicles', 'supplier_id', 'created_date', ['archive' => false]))
            ->when(! $recent, fn (Builder $matches) => $matches->where(function (Builder $query) use ($search): void {
                $query
                    ->where('name', 'like', $search)
                    ->orWhere('first_name', 'like', $search)
                    ->orWhere('last_name', 'like', $search)
                    ->orWhere('email', 'like', $search)->orWhere('mobile', 'like', $search)->orWhere('phone_number', 'like', $search);
            }))
            ->orderBy('name')
            ->orderBy('first_name')
            ->limit($recent ? 5 : 12)
            ->get()
            ->map(fn (Contact $contact): array => [
                'id' => (int) $contact->getKey(),
                'name' => $this->contactName($contact),
                'email' => $contact->email,
            ]);

        return response()->json(['suppliers' => $suppliers]);
    }

    private function findVehicle(int $vehicle, bool $withDetails = false): Vehicle
    {
        $vehicle = Vehicle::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->with([
                'extra.keyboard',
                'extra.tradeInContact',
                'category',
                'vehicleType',
                'supplier',
                'supplierCreditNote.financialDocument',
                'salesperson',
                'vatType',
            ])
            ->findOrFail($vehicle);

        if (! $withDetails) {
            return $vehicle;
        }

        return app(LoadVehicleDetails::class)->load($vehicle);
    }

    private function nextStockNumber(int $dealerId): int
    {
        return ((int) Vehicle::query()->where('dealer_id', $dealerId)->max('stock_number')) + 1;
    }

    private function inclusiveVat(float $amount, float $rate): float
    {
        return $rate <= 0 ? 0 : round(($amount / (100 + $rate)) * $rate, 2);
    }

    private function contactName(Contact $contact): string
    {
        $companyName = trim((string) $contact->name);

        if ($contact->kind === 'company' && $companyName !== '') {
            return $companyName;
        }

        return trim(implode(' ', array_filter([$contact->first_name, $contact->last_name]))) ?: $companyName;
    }

    private function extraDefaults(): array
    {
        return [
            'colour' => '',
            'engine' => '',
            'body' => '',
            'year' => 0,
            'fuel' => '',
            'odometer' => 0,
            'odometer_type' => 'km',
            'key_location' => 0,
            'key_position' => 0,
            'advertise' => 'no',
            'imported' => 'no',
            'import_data' => [],
            'custom' => [],
            'trade_in' => 'no',
            'price_check' => 'orange',
            'features' => [],
            'exciting_features' => [],
        ];
    }

    private function vehicleTypeOptions(int $dealerId): array
    {
        return VehicleType::query()
            ->where('dealer_id', $dealerId)
            ->where('status', 'active')
            ->orderBy('name')
            ->get()
            ->map(fn (VehicleType $type): array => [
                'id' => (int) $type->getKey(),
                'name' => $type->name ?: ucfirst($type->type),
            ])
            ->all();
    }

    private function stockListOptions(int $dealerId): array
    {
        return Category::query()
            ->where('dealer_id', $dealerId)
            ->where('status', 'active')
            ->orderBy('order')
            ->get()
            ->map(fn ($category): array => [
                'id' => (int) $category->getKey(),
                'name' => $category->name,
            ])
            ->all();
    }

    private function motorcheckData(DealerIntegrationSettings $settings, int $dealerId): array
    {
        return [
            'enabled' => $settings->motorcheckAvailable($dealerId),
            'lookup_url' => route('app.vehicles.motorcheck-lookup'),
        ];
    }
}
