<?php

namespace App\Http\Controllers\App;

use App\Costs\CostCategory;
use App\Costs\CostData;
use App\Costs\Queries\CostIndexQuery;
use App\Http\Controllers\Controller;
use App\Http\Requests\Costs\CostIndexRequest;
use App\Http\Requests\Costs\StoreCostRequest;
use App\Http\Requests\Costs\UpdateCostRequest;
use App\Models\Cost;
use App\Tenancy\DealerContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class CostController extends Controller
{
    public function index(CostIndexRequest $request, CostIndexQuery $query): Response
    {
        $filters = $request->validated();
        $costs = $query->get($filters);
        $costs->through(fn (Cost $cost): array => CostData::forIndex($cost));

        return Inertia::render('App/Costs/Index', [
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

    public function create(): Response
    {
        Gate::authorize('create', Cost::class);

        return Inertia::render('App/Costs/Form', [
            'mode' => 'create',
            'cost' => null,
            'categories' => CostCategory::options(),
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
            ->findOrFail($cost);
    }
}
