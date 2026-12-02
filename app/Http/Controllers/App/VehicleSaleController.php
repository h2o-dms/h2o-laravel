<?php

namespace App\Http\Controllers\App;

use App\Contacts\ContactData;
use App\Contacts\SaleDepositData;
use App\CustomFields\DealerCustomFieldManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\VehicleSales\CancelVehicleSaleRequest;
use App\Http\Requests\VehicleSales\CreateVehicleSaleCreditNoteRequest;
use App\Http\Requests\VehicleSales\PreviewVehicleSaleFinancialsRequest;
use App\Http\Requests\VehicleSales\SaveVehicleSaleRequest;
use App\Integrations\DealerIntegrationSettings;
use App\Integrations\WorkflowXeroExport;
use App\Models\Contact;
use App\Models\PaymentPartner;
use App\Models\Sale;
use App\Models\User;
use App\Models\VatType;
use App\Models\Vehicle;
use App\Sales\CancelVehicleSale;
use App\Sales\Financials\BuildVehicleSaleFinancialInput;
use App\Sales\Financials\SaleFinancialCalculator;
use App\Sales\PostVehicleSaleCreditNote;
use App\Sales\SaveVehicleSale;
use App\Sales\VehicleSaleAccessories;
use App\Sales\VehicleSaleData;
use App\Sales\VehicleSalePrice;
use App\Sales\VehicleSaleStatus;
use App\Vehicles\LoadVehicleDetails;
use App\Vehicles\VehicleData;
use App\Vehicles\VehicleOptions;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class VehicleSaleController extends Controller
{
    public function create(int $vehicle): Response
    {
        Gate::authorize('create', Sale::class);
        $vehicle = Vehicle::query()->forCurrentDealer()
            ->where('status', 'stock')
            ->whereDoesntHave('sales', fn (Builder $query): Builder => $query
                ->whereNotIn('status', ['cancelled', 'deleted', 'credited']))
            ->findOrFail($vehicle);

        return $this->formResponse($vehicle, null);
    }

    public function store(
        SaveVehicleSaleRequest $request,
        int $vehicle,
        SaveVehicleSale $save,
    ): RedirectResponse {
        $vehicle = Vehicle::query()->forCurrentDealer()->where('status', 'stock')->findOrFail($vehicle);
        $sale = $save->handle($vehicle, $request->validated(), $request->user());

        return redirect()->route('app.vehicle-sales.show', $sale)
            ->with('status', 'Vehicle sale saved and financial values recalculated.');
    }

    public function show(int $sale): Response
    {
        $sale = $this->findSale($sale, true);
        Gate::authorize('view', $sale);
        $vehicle = $sale->vehicle;
        $vehicleDetails = null;

        if ($vehicle && Gate::allows('view', $vehicle)) {
            app(LoadVehicleDetails::class)->load($vehicle);
            $vehicle->setRelation('currentSale', $sale);
            $vehicleDetails = VehicleData::forShow(
                $vehicle,
                Gate::allows('viewPurchaseAccounting', $vehicle),
                Gate::allows('viewInvoice', $vehicle),
            );
            $vehicleDetails['days_in_stock'] = VehicleSaleData::daysInStock($sale);
        }

        $remainingCredit = max(0, round(
            (float) ($sale->financialDocument?->gross_total ?? 0)
            - (float) $sale->creditNotes->sum('gross_total'),
            2,
        ));

        return Inertia::render('App/VehicleSales/Show', [
            'sale' => VehicleSaleData::forShow($sale),
            'sale_deposits' => SaleDepositData::forShow($sale),
            'vehicle_details' => $vehicleDetails,
            'actions' => [
                'edit_url' => Gate::allows('update', $sale) ? route('app.vehicle-sales.edit', $sale) : null,
                'invoice_url' => $sale->financial_document_id
                    ? route('app.financial-documents.show', $sale->financial_document_id)
                    : null,
                'sales_sheet_url' => Gate::allows('printSalesSheet', $sale)
                    ? route('app.vehicle-sales.sales-sheet', $sale) : null,
                'simi_pdf_url' => Gate::allows('printSimi', $sale)
                    ? route('app.vehicle-sales.simi', $sale) : null,
                'simi_email_url' => Gate::allows('printSimi', $sale)
                    ? route('app.vehicle-sales.simi.email', $sale) : null,
                'simi_recipient' => $sale->customer?->email,
                'credit_note_url' => Gate::allows('createCreditNote', $sale)
                    && $remainingCredit > 0
                        ? route('app.vehicle-sales.credit-notes.store', $sale)
                        : null,
                'cancel_url' => Gate::allows('cancel', $sale) && $remainingCredit <= 0
                    ? route('app.vehicle-sales.cancel', $sale)
                    : null,
            ],
        ]);
    }

    public function cancel(
        CancelVehicleSaleRequest $request,
        int $sale,
        CancelVehicleSale $cancel,
    ): RedirectResponse {
        $sale = $this->findSale($sale, true);
        Gate::authorize('cancel', $sale);
        $sale = $cancel->handle($sale, $request->validated('reason'), $request->user());

        return redirect()->route('app.vehicle-sales.show', $sale)
            ->with('status', 'Vehicle sale cancelled. The vehicle is back in stock.');
    }

    public function creditNote(
        CreateVehicleSaleCreditNoteRequest $request,
        int $sale,
        PostVehicleSaleCreditNote $post,
    ): RedirectResponse {
        $sale = $this->findSale($sale, true);
        Gate::authorize('createCreditNote', $sale);
        $credit = $post->handle($sale, $request->validated(), $request->user());

        $response = redirect()->route('app.financial-documents.show', $credit->financial_document_id)
            ->with('status', "Vehicle credit note CN-{$credit->number} posted.");

        return app(WorkflowXeroExport::class)->afterPosting($response, $request->user(), 'document', $credit->financial_document_id);
    }

    public function edit(int $sale): Response
    {
        $sale = $this->findSale($sale, true);
        Gate::authorize('update', $sale);

        return $this->formResponse($sale->vehicle, $sale);
    }

    public function update(
        SaveVehicleSaleRequest $request,
        int $sale,
        SaveVehicleSale $save,
    ): RedirectResponse {
        $sale = $this->findSale($sale, true);
        Gate::authorize('update', $sale);
        $previousStatus = $sale->status;
        $sale = $save->handle($sale->vehicle, $request->validated(), $request->user(), $sale);

        $response = redirect()->route('app.vehicle-sales.show', $sale)
            ->with('status', match (true) {
                $previousStatus !== $sale->status && $sale->status === VehicleSaleStatus::AwaitingApproval->value => 'Vehicle sale sent for approval.',
                $previousStatus !== $sale->status && $sale->status === VehicleSaleStatus::Sold->value => 'Vehicle sale completed and invoice posted.',
                default => 'Vehicle sale updated and financial values recalculated.',
            });

        return $previousStatus !== $sale->status && $sale->status === VehicleSaleStatus::Sold->value
            ? app(WorkflowXeroExport::class)->afterPosting($response, $request->user(), 'document', $sale->financial_document_id)
            : $response;
    }

    public function customerMatches(Request $request): JsonResponse
    {
        Gate::authorize('create', Sale::class);
        $search = trim((string) $request->query('search'));

        $recent = $search === '' && $request->boolean('recent');
        if (! $recent && mb_strlen($search) < 2) {
            return response()->json(['customers' => []]);
        }

        $customers = Contact::query()->forCurrentDealer()
            ->whereIn('status', ['active', 'contact'])
            ->whereIn('type', ['customer', 'both'])
            ->when($recent, fn (Builder $query) => $query->recentUse($request->user()->dealer_id, 'sales', 'customer_id', 'date', ['status' => 'sold']))
            ->when(! $recent, fn (Builder $matches) => $matches->where(function (Builder $query) use ($search): void {
                $term = "%{$search}%";
                $query->where('name', 'like', $term)->orWhere('first_name', 'like', $term)
                    ->orWhere('last_name', 'like', $term)->orWhere('email', 'like', $term)
                    ->orWhere('alt_email', 'like', $term)
                    ->orWhere('mobile', 'like', $term)->orWhere('phone_number', 'like', $term);
            }))->orderBy('name')->limit($recent ? 5 : 12)->get()
            ->map(fn (Contact $contact): array => [
                'id' => (int) $contact->getKey(),
                'name' => ContactData::forIndex($contact)['display_name'],
                'email' => $contact->email,
                'phone' => $contact->mobile ?: $contact->phone_number,
            ]);

        return response()->json(['customers' => $customers]);
    }

    public function financialPreview(
        PreviewVehicleSaleFinancialsRequest $request,
        int $vehicle,
        BuildVehicleSaleFinancialInput $buildFinancialInput,
        SaleFinancialCalculator $calculator,
    ): JsonResponse {
        $vehicle = Vehicle::query()->forCurrentDealer()
            ->whereIn('status', ['stock', 'awaiting invoice', 'awaiting approval'])
            ->findOrFail($vehicle);
        $data = $request->validated();
        $vatType = VatType::query()->forCurrentDealer()
            ->where('status', 'active')->where('type', 'sales')
            ->findOrFail($data['vat_type_id']);
        $saleDate = CarbonImmutable::createFromFormat(
            '!Y-m-d',
            $data['sale_date'],
            config('h2o.display_timezone'),
        );
        $financial = $calculator->calculate($buildFinancialInput->preview(
            $vehicle,
            $vatType,
            $saleDate,
            (string) $data['retail_price'],
            (string) $data['discount'],
            (string) $data['finance_subsidy'],
            [...($data['charges'] ?? []), ...VehicleSaleAccessories::charges(app(VehicleSaleAccessories::class)->resolve($vehicle, $data['accessories'] ?? []))],
        ))->toDatabase();
        unset($financial['input_hash']);

        return response()->json(['financial' => $financial]);
    }

    private function findSale(int $id, bool $withDetails = false): Sale
    {
        return Sale::query()->forCurrentDealer()
            ->when($withDetails, fn (Builder $query): Builder => $query->with([
                'cancelledBy', 'charges', 'creditNotes.financialDocument', 'customer', 'extra.tradeVehicle',
                'extra.vatType', 'financial', 'financialDocument.lines.vehicleSaleCreditNoteLines',
                'paymentPartner', 'salesperson', 'vehicle.extra',
            ]))->findOrFail($id);
    }

    private function formResponse(Vehicle $vehicle, ?Sale $sale): Response
    {
        $dealerId = (int) auth()->user()->dealer_id;
        $vehicle->loadMissing('extra');
        $sale?->loadMissing(['charges', 'customer', 'extra.tradeVehicle.extra', 'paymentPartner']);
        $currentStatus = $sale
            ? VehicleSaleStatus::tryFrom($sale->status)
            : VehicleSaleStatus::AwaitingInvoice;
        $nextStatus = $sale && Gate::allows('advance', $sale)
            ? $currentStatus?->next()
            : null;
        $tradeVehicle = $sale?->extra?->tradeVehicle;
        $tradeVehicle?->loadMissing(['extra', 'supplier']);
        $vehicleOptions = app(VehicleOptions::class)->forDealer($dealerId);
        $vehicleOptions['vat_types'] = collect($vehicleOptions['vat_types'])
            ->where('scheme', 'margin')
            ->values()
            ->all();
        $tradeVehicleData = VehicleData::forForm($tradeVehicle ?? new Vehicle([
            'date_bought' => $sale?->date ?? now(),
            'ready_for_sale' => 'no',
        ]));

        if (! $tradeVehicle) {
            $tradeVehicleData['date_bought'] = $sale?->date
                ? $sale->date->setTimezone(config('h2o.display_timezone'))->toDateString()
                : now(config('h2o.display_timezone'))->toDateString();
            $tradeVehicleData['vat_type_id'] = $vehicleOptions['vat_types'][0]['id'] ?? null;
            $tradeVehicleData['vehicle_type_id'] = $vehicleOptions['vehicle_types'][0]['id'] ?? null;
        }

        return Inertia::render('App/VehicleSales/Form', [
            'mode' => $sale ? 'edit' : 'create',
            'vehicle' => [
                'id' => (int) $vehicle->getKey(),
                'registration' => $vehicle->registration,
                'stock_number' => $vehicle->stock_number,
                'display_name' => trim(implode(' ', array_filter([$vehicle->make_name, $vehicle->model_name, $vehicle->trim]))),
                'sticker_price' => $vehicle->sticker_price,
                'purchase_price' => $vehicle->purchase_price,
                'first_registration' => $vehicle->extra?->first_reg?->toDateString(),
            ],
            'sale' => $sale ? [
                'id' => (int) $sale->getKey(),
                'company' => $sale->extra?->company,
                'customer_id' => $sale->customer_id,
                'customer_name' => $sale->customer ? ContactData::forIndex($sale->customer)['display_name'] : $sale->customer_name,
                'customer_email' => $sale->customer?->email,
                'customer_phone' => $sale->customer?->mobile ?: $sale->customer?->phone_number,
                'salesperson_id' => $sale->salesperson_id,
                'vat_type_id' => $sale->extra?->vat_type_id,
                'status' => $sale->status,
                'sale_date' => $sale->date?->setTimezone(config('h2o.display_timezone'))->toDateString(),
                'expected_date' => $sale->expected_date?->setTimezone(config('h2o.display_timezone'))->toDateString(),
                'retail_price' => VehicleSalePrice::retailPrice(
                    (string) $sale->retail_price,
                    (string) $sale->discount,
                    $sale->charges->where('status', 'active'),
                    $sale->extra?->sale_accessories ?? [],
                ),
                'sales_invoice' => $sale->retail_price,
                'discount' => $sale->discount,
                'finance_subsidy' => $sale->finance_subsidy,
                'odometer' => $sale->extra?->odometer,
                'odometer_type' => $sale->extra?->odometer_type,
                'warranty_expiry' => $sale->extra?->warranty_expiry?->toDateString(),
                'key_terms' => $sale->key_terms,
                'payment_partner_id' => $sale->payment_partner_id,
                'finance_details' => $sale->finance_details ?? [],
                'accessories' => $sale->extra?->sale_accessories ?? [],
                'charges' => $sale->charges->where('status', 'active')->map(fn ($charge): array => [
                    'description' => $charge->description,
                    'net_amount' => $charge->net_amount,
                    'vat_type_id' => $charge->vat_type_id,
                    'vat_rate' => $charge->vat_rate,
                ])->values()->all(),
            ] : null,
            'workflow' => [
                'status' => $currentStatus?->value ?? (string) $sale?->status,
                'status_label' => $currentStatus?->label() ?? ucfirst((string) $sale?->status),
                'next_status' => $nextStatus?->value,
                'next_label' => $nextStatus?->label(),
            ],
            'salespeople' => User::query()->forDealer($dealerId)->where('status', 'active')
                ->where(function (Builder $query): void {
                    $query->whereRaw("LOWER(TRIM(COALESCE(permissions, ''))) IN (?, ?, ?, ?, ?)", [
                        'sales executive', 'sales manager', 'salesperson', 'administrator', 'super admin',
                    ])->orWhereRaw("LOWER(TRIM(COALESCE(type, ''))) IN (?, ?, ?)", [
                        'sales executive', 'sales manager', 'salesperson',
                    ]);
                })->orderBy('name')->get(['id', 'name']),
            'vat_types' => VatType::query()->forDealer($dealerId)->where('status', 'active')->where('type', 'sales')
                ->orderBy('name')->get(['id', 'name', 'rate', 'scheme']),
            'payment_partners' => PaymentPartner::query()->forDealer($dealerId)->salesFinance()->orderBy('name')->get(['id', 'name']),
            'trade_in' => [
                'enabled' => $tradeVehicle !== null,
                'vehicle' => $tradeVehicleData,
                'options' => $vehicleOptions,
                'motorcheck' => [
                    'enabled' => app(DealerIntegrationSettings::class)->motorcheckAvailable($dealerId),
                    'lookup_url' => route('app.vehicles.motorcheck-lookup'),
                ],
                'custom_fields' => app(DealerCustomFieldManager::class)->definitions(
                    $dealerId,
                    'current stock',
                    $tradeVehicle?->extra?->custom,
                ),
            ],
            'action' => $sale ? route('app.vehicle-sales.update', $sale) : route('app.vehicle-sales.store', $vehicle),
            'locations' => collect(auth()->user()->dealer->multi_address ?? [])->pluck('location')->filter()->values(),
            'customer_matches_url' => route('app.vehicle-sales.customer-matches'),
            'financial_preview_url' => route('app.vehicle-sales.financial-preview', $vehicle),
            'can_view_profit' => auth()->user()->hasOperationalPermission('sales manager'),
            'accessory_options' => app(VehicleSaleAccessories::class)->options($vehicle),
        ]);
    }
}
