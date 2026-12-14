<?php

namespace App\Http\Controllers\App;

use App\Costs\CostCategory;
use App\Costs\CostData;
use App\Costs\Queries\CostIndexQuery;
use App\Http\Controllers\Controller;
use App\Http\Requests\Costs\CostIndexRequest;
use App\Http\Requests\Costs\StoreCostRequest;
use App\Http\Requests\Costs\UpdateCostRequest;
use App\ListViews\ListingCounts;
use App\Integrations\DealerIntegrationSettings;
use App\Integrations\XeroAccountMappings;
use App\Models\Cost;
use App\Models\VatType;
use App\Tenancy\DealerContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class CostController extends Controller
{
    public function index(CostIndexRequest $request, CostIndexQuery $query): Response
    {
        $filters = $request->validated();
        $costs = $query->get($filters);
        $dealer = $request->user()->dealer_id;
        $tenant = app(DealerIntegrationSettings::class)->xeroConnection($dealer)['tenant_id'] ?? null;
        $mappings = $tenant ? app(XeroAccountMappings::class)->configuration($dealer, $tenant) : [];
        $costs->through(fn (Cost $cost): array => array_replace(CostData::forIndex($cost), [
            'xero_code' => $mappings['cost-'.$cost->id][0] ?? $cost->xero_code,
        ]));

        $categoryCounts = ListingCounts::group($query->query([...$filters, 'category' => '']), 'category_key');

        return Inertia::render('App/Costs/Index', [
            'category_counts' => $categoryCounts,
            'costs' => $costs,
            'categories' => CostCategory::options(),
            'filters' => [
                'search' => $filters['search'] ?? '',
                'category' => $filters['category'] ?? '',
                'status' => $filters['status'] ?? 'active',
                'sort' => $filters['sort'] ?? 'name',
                'per_page' => (int) ($filters['per_page'] ?? 25),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Cost::class);

        return Inertia::render('App/Costs/Form', [
            'mode' => 'create',
            'cost' => null,
            'suggested_name' => $request->validate(['name' => 'nullable|string|max:255'])['name'] ?? '',
            'categories' => CostCategory::options(),
            'vat_types' => $this->vatTypeOptions(),
            'action' => route('app.costs.store'),
        ]);
    }

    public function store(StoreCostRequest $request, DealerContext $dealerContext): RedirectResponse
    {
        Cost::query()->create([
            ...$request->costAttributes(),
            'dealer_id' => $dealerContext->id(),
            'status' => 'active',
        ]);

        return redirect()
            ->route('app.costs.index')
            ->with('status', 'Cost created successfully.');
    }

    public function edit(int $cost): Response
    {
        $cost = $this->findCost($cost);

        Gate::authorize('update', $cost);

        return Inertia::render('App/Costs/Form', [
            'mode' => 'edit',
            'cost' => CostData::forForm($cost),
            'categories' => CostCategory::options(),
            'vat_types' => $this->vatTypeOptions($cost),
            'action' => route('app.costs.update', $cost),
        ]);
    }

    public function update(UpdateCostRequest $request, int $cost): RedirectResponse
    {
        $cost = $this->findCost($cost);

        Gate::authorize('update', $cost);

        $cost->update($request->costAttributes());

        return redirect()
            ->route('app.costs.index')
            ->with('status', 'Cost updated successfully.');
    }

    public function archive(int $cost): RedirectResponse
    {
        $cost = $this->findCost($cost);

        Gate::authorize('archive', $cost);

        $cost->update(['status' => 'archived']);

        return redirect()
            ->route('app.costs.index', ['status' => 'archived'])
            ->with('status', 'Cost archived successfully.');
    }

    public function restore(int $cost): RedirectResponse
    {
        $cost = $this->findCost($cost);

        Gate::authorize('restore', $cost);

        $cost->update(['status' => 'active']);

        return redirect()
            ->route('app.costs.index')
            ->with('status', 'Cost restored successfully.');
    }

    private function findCost(int $cost): Cost
    {
        return Cost::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->with(['purchaseVatType', 'salesVatType', 'overheadVatType'])
            ->findOrFail($cost);
    }

    private function vatTypeOptions(?Cost $cost = null): array
    {
        $selectedIds = collect([
            $cost?->purchase_vat_type_id,
            $cost?->sales_vat_type_id,
            $cost?->overhead_vat_type_id,
        ])->filter()->map(fn (mixed $id): int => (int) $id)->all();

        return VatType::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->where(function ($query) use ($selectedIds): void {
                $query->where('status', 'active');

                if ($selectedIds !== []) {
                    $query->orWhereIn('id', $selectedIds);
                }
            })
            ->orderBy('type')
            ->orderBy('rate')
            ->orderBy('name')
            ->get()
            ->map(fn (VatType $vatType): array => [
                'id' => (int) $vatType->getKey(),
                'name' => $vatType->name,
                'type' => $vatType->type,
                'rate' => $vatType->rate,
                'cost_categories' => $vatType->cost_categories ?? [],
                'status' => $vatType->status === 'active' ? 'active' : 'archived',
            ])
            ->all();
    }
}
