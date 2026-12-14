<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\VehicleCategories\SaveVehicleCategoryRequest;
use App\Integrations\DealerIntegrationSettings;
use App\Integrations\XeroAccountMappings;
use App\Models\Dealer;
use App\Models\Vehicle;
use App\Models\VehicleType;
use App\Models\VehicleTypeLog;
use App\Tenancy\DealerContext;
use App\Vehicles\VehicleStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class VehicleCategoryController extends Controller
{
    public function index(DealerContext $dealerContext): Response
    {
        Gate::authorize('viewAny', VehicleType::class);

        $categories = VehicleType::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->withCount([
                'vehicles',
                'vehicles as current_vehicles_count' => fn ($query) => $query
                    ->where('dealer_id', $dealerContext->id())
                    ->whereIn('status', VehicleStatus::activeValues()),
            ])
            ->orderByRaw("status = 'active' desc")
            ->orderBy('name')
            ->orderBy('type')
            ->get();

        $tenant = app(DealerIntegrationSettings::class)->xeroConnection($dealerContext->id())['tenant_id'] ?? null;
        $mappings = $tenant ? app(XeroAccountMappings::class)->configuration($dealerContext->id(), $tenant) : [];

        return Inertia::render('App/VehicleCategories/Index', [
            'show_xero' => $tenant !== null,
            'xero_codes' => (object) $categories->mapWithKeys(fn (VehicleType $category) => [
                $category->id => array_values(array_unique(array_filter([
                    ...($mappings['vehicle-'.$category->id] ?? []), ...array_values($mappings['defaults-vehicle-'.$category->id] ?? []),
                    $category->xero_p_code, $category->xero_s_code,
                    $category->xero_purchase_margin_code, $category->xero_sales_margin_code,
                    $category->xero_purchase_qualifying_code, $category->xero_sales_qualifying_code,
                ]))),
            ])->all(),
            'vehicle_categories' => $categories->map(fn (VehicleType $category): array => $this->data($category)),
            'create_url' => route('app.vehicle-categories.create'),
            'type_settings' => $dealerContext->dealer()->dashboard_settings['vehicleTypes'] ?? new \stdClass,
            'parent_types' => SaveVehicleCategoryRequest::TYPES,
            'edit_types' => request()->user()->isSuperAdmin(),
        ]);
    }

    public function updateTypeSettings(Request $request, DealerContext $context): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $data = $request->validate([
            'type' => ['required', Rule::in(SaveVehicleCategoryRequest::TYPES)],
            'description' => ['nullable', 'string', 'max:2000'],
            'include_retail_average' => ['required', 'boolean'],
        ]);
        DB::transaction(function () use ($context, $data): void {
            $dealer = Dealer::query()->lockForUpdate()->findOrFail($context->id());
            $settings = $dealer->dashboard_settings ?? [];
            $settings['vehicleTypes'][$data['type']] = [
                'description' => $data['description'] ?? '', 'include_retail_average' => $data['include_retail_average'],
            ];
            $dealer->update(['dashboard_settings' => $settings]);
        });

        return back()->with('status', 'Vehicle type saved.');
    }

    public function create(): Response
    {
        Gate::authorize('create', VehicleType::class);

        return $this->formResponse('create', null);
    }

    public function store(SaveVehicleCategoryRequest $request, DealerContext $dealerContext): RedirectResponse
    {
        $category = VehicleType::query()->create([
            ...$request->attributesForModel(),
            'dealer_id' => $dealerContext->id(),
            'status' => 'active',
        ]);
        $this->log($category, $request->user()->getKey(), 'create', [], $category->getAttributes());

        return redirect()->route('app.vehicle-categories.edit', $category)
            ->with('status', 'Vehicle category created successfully.');
    }

    public function edit(int $vehicleCategory): Response
    {
        $category = $this->findCategory($vehicleCategory);
        Gate::authorize('view', $category);
        $category->loadCount('vehicles');

        return $this->formResponse('edit', $category);
    }

    public function update(SaveVehicleCategoryRequest $request, int $vehicleCategory): RedirectResponse
    {
        $category = $this->findCategory($vehicleCategory);
        Gate::authorize('update', $category);
        $before = $category->only(array_keys($request->attributesForModel()));
        $category->update($request->attributesForModel());
        $this->log($category, $request->user()->getKey(), 'edit', $before, $category->only(array_keys($before)));

        return back()->with('status', 'Vehicle category updated successfully.');
    }

    public function archive(int $vehicleCategory, DealerContext $dealerContext): RedirectResponse
    {
        $category = $this->findCategory($vehicleCategory);
        Gate::authorize('archive', $category);

        if ($this->currentVehicleCount($category, $dealerContext->id()) > 0) {
            throw ValidationException::withMessages([
                'vehicle_category' => 'Move current-stock vehicles to another category before archiving this one.',
            ]);
        }

        $category->update(['status' => 'archived']);
        $this->log($category, request()->user()->getKey(), 'archive', ['status' => 'active'], ['status' => 'archived']);

        return redirect()->route('app.vehicle-categories.index')->with('status', 'Vehicle category archived.');
    }

    public function restore(int $vehicleCategory): RedirectResponse
    {
        $category = $this->findCategory($vehicleCategory);
        Gate::authorize('restore', $category);
        $this->assertUniqueName($category);
        $oldStatus = $category->status;
        $category->update(['status' => 'active']);
        $this->log($category, request()->user()->getKey(), 'restore', ['status' => $oldStatus], ['status' => 'active']);

        return redirect()->route('app.vehicle-categories.edit', $category)->with('status', 'Vehicle category restored.');
    }

    public function history(int $vehicleCategory): Response
    {
        $category = $this->findCategory($vehicleCategory);
        Gate::authorize('view', $category);
        $logs = $category->vehicleTypeLogs()->with(['user' => fn ($query) => $query->where('dealer_id', $category->dealer_id)])
            ->orderByDesc('date')->orderByDesc('id')->paginate(20)->withQueryString()->through(function ($log): array {
                $data = $log->data ?? [];
                $changes = $data['changes'] ?? [];
                foreach (array_unique([...array_keys($data['before'] ?? []), ...array_keys($data['after'] ?? [])]) as $key) {
                    $before = $data['before'][$key] ?? null;
                    $after = $data['after'][$key] ?? null;
                    if ($before != $after) {
                        $changes[$key] = ['old' => $before, 'new' => $after];
                    }
                }

                return ['id' => $log->id, 'date' => $log->date?->toIso8601String(), 'user' => $log->user?->name ?? 'Unknown user',
                    'action' => $log->action, 'changes' => $changes, 'data' => $data];
            });

        return Inertia::render('App/VehicleCategories/History', ['category' => ['id' => $category->id, 'name' => $category->name], 'logs' => $logs]);
    }

    private function findCategory(int $vehicleCategory): VehicleType
    {
        return VehicleType::query()->forCurrentDealer()->where('status', '!=', 'deleted')->findOrFail($vehicleCategory);
    }

    private function formResponse(string $mode, ?VehicleType $category): Response
    {
        return Inertia::render('App/VehicleCategories/Form', [
            'mode' => $mode,
            'vehicle_category' => $category ? $this->data($category) : null,
            'types' => collect(SaveVehicleCategoryRequest::TYPES)->map(fn (string $type): array => [
                'value' => $type,
                'label' => ucfirst($type),
            ]),
            'action' => $category
                ? route('app.vehicle-categories.update', $category)
                : route('app.vehicle-categories.store'),
            'actions' => $category ? [
                'history_url' => route('app.vehicle-categories.history', $category),
                'can_update' => Gate::allows('update', $category),
                'archive_url' => Gate::allows('archive', $category) ? route('app.vehicle-categories.archive', $category) : null,
                'restore_url' => Gate::allows('restore', $category) ? route('app.vehicle-categories.restore', $category) : null,
            ] : ['can_update' => true],
        ]);
    }

    private function data(VehicleType $category): array
    {
        return [
            'id' => (int) $category->getKey(),
            'name' => $category->name ?: ucfirst((string) $category->type),
            'type' => $category->type,
            'status' => $category->status === 'active' ? 'active' : 'inactive',
            'xero_purchase_code' => $category->xero_p_code,
            'xero_sales_code' => $category->xero_s_code,
            'xero_purchase_margin_code' => $category->xero_purchase_margin_code,
            'xero_sales_margin_code' => $category->xero_sales_margin_code,
            'xero_purchase_qualifying_code' => $category->xero_purchase_qualifying_code,
            'xero_sales_qualifying_code' => $category->xero_sales_qualifying_code,
            'include_current_stock_calc' => (bool) $category->include_current_stock_calc,
            'include_days_in_stock_calc' => (bool) $category->include_days_in_stock_calc,
            'include_vehicle_stock_calc' => (bool) $category->include_vehicle_stock_calc,
            'include_retail_average_calc' => (bool) $category->include_retail_average_calc,
            'include_sold_days_in_stock_calc' => (bool) $category->include_sold_days_in_stock_calc,
            'vehicles_count' => (int) ($category->vehicles_count ?? 0),
            'current_vehicles_count' => (int) ($category->current_vehicles_count ?? 0),
            'url' => route('app.vehicle-categories.edit', $category),
        ];
    }

    private function currentVehicleCount(VehicleType $category, int $dealerId): int
    {
        return Vehicle::query()
            ->where('dealer_id', $dealerId)
            ->where('type_id', $category->getKey())
            ->whereIn('status', VehicleStatus::activeValues())
            ->count();
    }

    private function log(VehicleType $category, int $userId, string $action, array $before, array $after): void
    {
        VehicleTypeLog::query()->create([
            'user_id' => $userId,
            'action' => $action,
            'date' => now(),
            'data' => ['before' => $before, 'after' => $after],
            'vehicle_type_id' => $category->getKey(),
        ]);
    }

    private function assertUniqueName(VehicleType $category): void
    {
        if (VehicleType::query()
            ->where('dealer_id', $category->dealer_id)
            ->where('status', 'active')
            ->whereKeyNot($category->getKey())
            ->whereRaw('LOWER(name) = ?', [mb_strtolower((string) $category->name)])
            ->exists()) {
            throw ValidationException::withMessages(['name' => 'An active vehicle category with this name already exists.']);
        }
    }
}
