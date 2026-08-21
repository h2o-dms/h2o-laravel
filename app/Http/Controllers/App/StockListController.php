<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\StockLists\SaveStockListRequest;
use App\Models\Category;
use App\Models\Vehicle;
use App\Tenancy\DealerContext;
use App\Vehicles\VehicleStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class StockListController extends Controller
{
    public function index(DealerContext $dealerContext): Response
    {
        Gate::authorize('viewAny', Category::class);

        $stockLists = Category::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->withCount([
                'vehicles',
                'vehicles as current_vehicles_count' => fn ($query) => $query
                    ->where('dealer_id', $dealerContext->id())
                    ->whereIn('status', VehicleStatus::activeValues()),
            ])
            ->orderByRaw("status = 'active' desc")
            ->orderBy('order')
            ->orderBy('name')
            ->get();

        return Inertia::render('App/StockLists/Index', [
            'stock_lists' => $stockLists->map(fn (Category $stockList): array => $this->data($stockList)),
            'create_url' => route('app.stock-lists.create'),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Category::class);

        return $this->formResponse('create', null);
    }

    public function store(SaveStockListRequest $request, DealerContext $dealerContext): RedirectResponse
    {
        $stockList = Category::query()->create([
            'dealer_id' => $dealerContext->id(),
            'name' => $request->validated('name'),
            'order' => $request->integer('order'),
            'status' => 'active',
        ]);

        return redirect()->route('app.stock-lists.edit', $stockList)->with('status', 'Stock list created successfully.');
    }

    public function edit(int $stockList): Response
    {
        $stockList = $this->findStockList($stockList);
        Gate::authorize('view', $stockList);
        $stockList->loadCount('vehicles');

        return $this->formResponse('edit', $stockList);
    }

    public function update(SaveStockListRequest $request, int $stockList): RedirectResponse
    {
        $stockList = $this->findStockList($stockList);
        Gate::authorize('update', $stockList);
        $stockList->update($request->safe()->only(['name', 'order']));

        return back()->with('status', 'Stock list updated successfully.');
    }

    public function archive(int $stockList, DealerContext $dealerContext): RedirectResponse
    {
        $stockList = $this->findStockList($stockList);
        Gate::authorize('archive', $stockList);

        if ($this->currentVehicleCount($stockList, $dealerContext->id()) > 0) {
            throw ValidationException::withMessages([
                'stock_list' => 'Move current-stock vehicles to another stock list before archiving this one.',
            ]);
        }

        $stockList->update(['status' => 'archived']);

        return redirect()->route('app.stock-lists.index')->with('status', 'Stock list archived.');
    }

    public function restore(int $stockList): RedirectResponse
    {
        $stockList = $this->findStockList($stockList);
        Gate::authorize('restore', $stockList);
        $this->assertUniqueName($stockList);
        $stockList->update(['status' => 'active']);

        return redirect()->route('app.stock-lists.edit', $stockList)->with('status', 'Stock list restored.');
    }

    private function findStockList(int $stockList): Category
    {
        return Category::query()->forCurrentDealer()->where('status', '!=', 'deleted')->findOrFail($stockList);
    }

    private function formResponse(string $mode, ?Category $stockList): Response
    {
        return Inertia::render('App/StockLists/Form', [
            'mode' => $mode,
            'stock_list' => $stockList ? $this->data($stockList) : null,
            'action' => $stockList ? route('app.stock-lists.update', $stockList) : route('app.stock-lists.store'),
            'actions' => $stockList ? [
                'can_update' => Gate::allows('update', $stockList),
                'archive_url' => Gate::allows('archive', $stockList) ? route('app.stock-lists.archive', $stockList) : null,
                'restore_url' => Gate::allows('restore', $stockList) ? route('app.stock-lists.restore', $stockList) : null,
            ] : ['can_update' => true],
        ]);
    }

    private function data(Category $stockList): array
    {
        return [
            'id' => (int) $stockList->getKey(),
            'name' => $stockList->name,
            'order' => (int) $stockList->order,
            'status' => $stockList->status === 'active' ? 'active' : 'inactive',
            'vehicles_count' => (int) ($stockList->vehicles_count ?? 0),
            'current_vehicles_count' => (int) ($stockList->current_vehicles_count ?? 0),
            'url' => route('app.stock-lists.edit', $stockList),
        ];
    }

    private function currentVehicleCount(Category $stockList, int $dealerId): int
    {
        return Vehicle::query()
            ->where('dealer_id', $dealerId)
            ->where('category_id', $stockList->getKey())
            ->whereIn('status', VehicleStatus::activeValues())
            ->count();
    }

    private function assertUniqueName(Category $stockList): void
    {
        if (Category::query()
            ->where('dealer_id', $stockList->dealer_id)
            ->where('status', 'active')
            ->whereKeyNot($stockList->getKey())
            ->whereRaw('LOWER(name) = ?', [mb_strtolower((string) $stockList->name)])
            ->exists()) {
            throw ValidationException::withMessages(['name' => 'An active stock list with this name already exists.']);
        }
    }
}
