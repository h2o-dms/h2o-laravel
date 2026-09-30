<?php

namespace App\Http\Controllers\App;

use App\Automations\AutomationRunner;
use App\CustomFields\DealerCustomFieldManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\Vehicles\ArchiveVehicleRequest;
use App\Http\Requests\Vehicles\CreateVehicleSupplierCreditNoteRequest;
use App\Http\Requests\Vehicles\StoreVehicleRequest;
use App\Http\Requests\Vehicles\UpdateVehicleRequest;
use App\Http\Requests\Vehicles\VehicleIndexRequest;
use App\Integrations\DealerIntegrationSettings;
use App\ListViews\ListViewManager;
use App\Models\AppliedCost;
use App\Models\Category;
use App\Models\Contact;
use App\Models\Dealer;
use App\Models\Sale;
use App\Models\VatType;
use App\Models\Vehicle;
use App\Models\VehicleExtra;
use App\Models\VehicleType;
use App\Tenancy\DealerContext;
use App\Vehicles\PostVehicleSupplierCreditNote;
use App\Vehicles\Queries\VehicleIndexQuery;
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

class VehicleController extends Controller
{
    public function index(
        VehicleIndexRequest $request,
        VehicleIndexQuery $query,
        DealerContext $dealerContext,
        ListViewManager $views,
        VehiclePriceChecker $priceChecker,
    ): Response {
        $filters = $request->filters();
        $vehicles = $query->get($filters);
        $priceCheckInterval = (int) $dealerContext->dealer()->price_check;
        $vehicles->through(function (Vehicle $vehicle) use ($request, $views, $priceChecker, $priceCheckInterval): array {
            return [
                ...VehicleData::forIndex(
                    $vehicle,
                    $views->customValues($request->user(), 'vehicles', $vehicle->extra?->custom),
                ),
                'price_checker_days' => $priceChecker->days($vehicle, $priceCheckInterval),
                'price_checker_url' => Gate::allows('updatePriceCheck', $vehicle)
                    ? route('app.vehicles.price-checker.update', $vehicle)
                    : null,
            ];
        });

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
        $vehicle = DB::transaction(function () use ($request, $dealerContext): Vehicle {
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

            return $vehicle;
        }, 3);

        $automations->vehicleCreated($vehicle, $request->user());

        return redirect()
            ->route('app.vehicles.show', $vehicle)
            ->with('status', 'Vehicle added to current stock.');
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
            'actions' => [
                'edit_url' => $canUpdate
                    ? route('app.vehicles.edit', $vehicle)
                    : null,
                'sell_url' => $saleActionUrl,
                'sell_label' => $saleActionLabel,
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
        Gate::authorize('createSupplierCreditNote', $vehicle);
        $credit = $post->handle($vehicle, $request->validated(), $request->user());

        return redirect()->route('app.financial-documents.show', $credit->financial_document_id)
            ->with('status', "Vehicle returned to supplier on SCN-{$credit->number}.");
    }

    public function supplierMatches(Request $request): JsonResponse
    {
        Gate::authorize('create', Vehicle::class);

        $term = trim((string) $request->query('search'));

        if (mb_strlen($term) < 2) {
            return response()->json(['suppliers' => []]);
        }

        $search = '%'.$term.'%';
        $suppliers = Contact::query()
            ->forCurrentDealer()
            ->where('status', 'active')
            ->whereIn('type', ['supplier', 'both'])
            ->where(function (Builder $query) use ($search): void {
                $query
                    ->where('name', 'like', $search)
                    ->orWhere('first_name', 'like', $search)
                    ->orWhere('last_name', 'like', $search)
                    ->orWhere('email', 'like', $search);
            })
            ->orderBy('name')
            ->orderBy('first_name')
            ->limit(12)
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

        $dealerId = (int) $vehicle->dealer_id;

        $vehicle->load([
            'appliedCosts' => fn ($query) => $query
                ->where('dealer_id', $dealerId)
                ->where('status', 'active')
                ->with(['cost', 'createdBy'])
                ->orderByDesc('date_applied')
                ->orderByDesc('id'),
            'jobCards' => fn ($query) => $query
                ->where('dealer_id', $dealerId)
                ->orderByDesc('date')
                ->orderByDesc('id'),
            'leadVehicles' => fn ($query) => $query
                ->where('dealer_id', $dealerId)
                ->where('status', 'active')
                ->with(['lead' => fn ($leadQuery) => $leadQuery->where('dealer_id', $dealerId)])
                ->orderByDesc('saved')
                ->orderByDesc('id'),
            'notes' => fn ($query) => $query
                ->where('dealer_id', $dealerId)
                ->where('status', 'active')
                ->with('author')
                ->orderByDesc('created_at')
                ->orderByDesc('id'),
            'vehicleDocuments' => fn ($query) => $query
                ->where('dealer_id', $dealerId)
                ->with('createdBy')
                ->orderByDesc('created')
                ->orderByDesc('id'),
        ]);

        $vehicle->loadCount([
            'appliedCosts' => fn ($query) => $query
                ->where('dealer_id', $dealerId)
                ->where('status', 'active'),
        ]);

        return $vehicle;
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

    /** @return array<string, mixed> */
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

    /** @return array<int, array{id:int,name:string}> */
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

    /** @return array<int, array{id:int,name:string}> */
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

    /** @return array{enabled:bool,lookup_url:string} */
    private function motorcheckData(DealerIntegrationSettings $settings, int $dealerId): array
    {
        return [
            'enabled' => $settings->motorcheckAvailable($dealerId),
            'lookup_url' => route('app.vehicles.motorcheck-lookup'),
        ];
    }
}
