<?php

namespace App\Http\Controllers\App;

use App\CustomFields\DealerCustomFieldManager;
use App\Exports\ListingExcel;
use App\Http\Controllers\Controller;
use App\Http\Requests\Parts\AdjustPartInventoryRequest;
use App\Http\Requests\Parts\PartIndexRequest;
use App\Http\Requests\Parts\StorePartRequest;
use App\Http\Requests\Parts\UpdatePartRequest;
use App\ListViews\ListViewManager;
use App\Models\Dealer;
use App\Models\Part;
use App\Models\PartExtra;
use App\Models\PartInventoryMovement;
use App\Models\PartPurchase;
use App\Models\PartSale;
use App\Models\VatType;
use App\Parts\PartData;
use App\Parts\PartInventoryLedger;
use App\Parts\PartInventoryMovementData;
use App\Parts\PartMovementType;
use App\Parts\PartStockValuation;
use App\Parts\Queries\PartIndexQuery;
use App\Tenancy\DealerContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PartController extends Controller
{
    public function index(
        PartIndexRequest $request,
        PartIndexQuery $query,
        ListViewManager $views,
        DealerContext $dealerContext,
        PartStockValuation $valuation,
    ): Response|StreamedResponse {
        $filters = $request->validated();

        $format = fn (Part $part): array => PartData::forIndex(
            $part,
            $views->customValues($request->user(), 'parts', $part->extra?->custom),
        );
        if ($request->route('excel')) {
            return ListingExcel::query($query->query($filters), $format, $views->forListing($request->user(), 'parts'));
        }
        $parts = $query->get($filters)->through($format);

        $levels = $query->query([...$filters, 'stock' => ''])->toBase()->reorder()->select([])
            ->selectRaw('COUNT(*) total, SUM(CASE WHEN stock > 0 THEN 1 ELSE 0 END) in_stock, SUM(CASE WHEN stock <= 0 THEN 1 ELSE 0 END) out_of_stock, SUM(CASE WHEN stock < 0 THEN 1 ELSE 0 END) negative')->first();

        return Inertia::render('App/Parts/Index', [
            'category_counts' => ['all' => (int) $levels->total, 'in_stock' => (int) $levels->in_stock, 'out_of_stock' => (int) $levels->out_of_stock, 'negative' => (int) $levels->negative],
            'parts' => $parts,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'status' => $filters['status'] ?? 'active',
                'stock' => $filters['stock'] ?? '',
                'sort' => $filters['sort'] ?? 'code',
                'per_page' => (int) ($filters['per_page'] ?? 25),
                'valuation_date' => $filters['valuation_date'] ?? null,
            ],
            'list_view' => $views->forListing($request->user(), 'parts'),
            'summary' => $this->summary(),
            'stock_valuation' => $valuation->summary($dealerContext->id(), $filters['valuation_date'] ?? null),
        ]);
    }

    public function create(DealerContext $dealerContext): Response
    {
        Gate::authorize('create', Part::class);

        return Inertia::render('App/Parts/Form', [
            'mode' => 'create',
            'part' => null,
            'initial_code' => mb_substr(request()->string('code')->trim()->value(), 0, 100),
            'action' => route('app.parts.store'),
            'vat_rates' => $this->vatRates($dealerContext->id()),
            'custom_fields' => app(DealerCustomFieldManager::class)->definitions($dealerContext->id(), 'parts'),
        ]);
    }

    public function store(StorePartRequest $request, DealerContext $dealerContext): RedirectResponse
    {
        $part = DB::transaction(function () use ($request, $dealerContext): Part {
            Dealer::query()->whereKey($dealerContext->id())->lockForUpdate()->firstOrFail();
            $this->ensureActiveCodeAvailable($request->validated('code'), $dealerContext->id());

            $part = Part::query()->create([
                ...$request->partAttributes(),
                'dealer_id' => $dealerContext->id(),
                'status' => 'active',
                'stock' => '0.000',
            ]);

            PartExtra::query()->create([
                ...$request->extraAttributes(),
                'id' => $part->getKey(),
                'stock' => 0,
            ]);
            app(PartStockValuation::class)->record($part);

            return $part;
        }, 3);

        return redirect()
            ->route('app.parts.show', $part)
            ->with('status', 'Part created successfully.');
    }

    public function show(int $part): Response
    {
        $part = $this->findPart($part, withDetails: true);

        Gate::authorize('view', $part);

        $movements = PartInventoryMovement::query()
            ->forCurrentDealer()
            ->where('part_id', $part->getKey())
            ->with('postedBy:id,name')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->through(fn (PartInventoryMovement $movement): array => PartInventoryMovementData::make($movement));

        return Inertia::render('App/Parts/Show', [
            'part' => PartData::forShow($part),
            'movements' => $movements,
            'actions' => [
                'edit_url' => Gate::allows('update', $part)
                    ? route('app.parts.edit', $part)
                    : null,
                'archive_url' => Gate::allows('archive', $part)
                    ? route('app.parts.archive', $part)
                    : null,
                'restore_url' => Gate::allows('restore', $part)
                    ? route('app.parts.restore', $part)
                    : null,
                'adjust_inventory_url' => Gate::allows('adjustInventory', $part)
                    ? route('app.parts.inventory.adjust', $part)
                    : null,
                'purchase_url' => Gate::allows('create', PartPurchase::class)
                    && $part->status === 'active'
                        ? route('app.part-purchases.create', ['part_id' => $part->getKey()])
                        : null,
                'sale_url' => Gate::allows('create', PartSale::class)
                    && $part->status === 'active'
                        ? route('app.part-sales.create', ['part_id' => $part->getKey()])
                        : null,
            ],
            'inventory_adjustment_token' => (string) Str::uuid(),
        ]);
    }

    public function adjustInventory(
        AdjustPartInventoryRequest $request,
        int $part,
        PartInventoryLedger $ledger,
    ): RedirectResponse {
        $part = $this->findPart($part);

        Gate::authorize('adjustInventory', $part);

        $ledger->post(
            part: $part,
            type: PartMovementType::ManualAdjustment,
            quantity: $request->validated('quantity'),
            idempotencyKey: 'manual-adjustment:'.$request->validated('idempotency_token'),
            occurredAt: now('UTC'),
            sourceType: 'manual_adjustment',
            postedBy: $request->user(),
            notes: $request->validated('reason'),
        );

        return redirect()
            ->route('app.parts.show', $part)
            ->with('status', 'Inventory adjustment posted successfully.');
    }

    public function edit(int $part, DealerContext $dealerContext): Response
    {
        $part = $this->findPart($part);

        Gate::authorize('update', $part);

        return Inertia::render('App/Parts/Form', [
            'mode' => 'edit',
            'part' => PartData::forForm($part),
            'action' => route('app.parts.update', $part),
            'vat_rates' => $this->vatRates($dealerContext->id()),
            'custom_fields' => app(DealerCustomFieldManager::class)->definitions(
                $dealerContext->id(),
                'parts',
                $part->extra?->custom,
            ),
        ]);
    }

    public function update(UpdatePartRequest $request, int $part): RedirectResponse
    {
        $part = $this->findPart($part);

        Gate::authorize('update', $part);

        DB::transaction(function () use ($request, $part): void {
            Dealer::query()->whereKey($part->dealer_id)->lockForUpdate()->firstOrFail();
            $part = Part::query()->lockForUpdate()->findOrFail($part->getKey());
            if (mb_strtoupper(trim($part->code)) !== $request->validated('code')) {
                $this->ensureActiveCodeAvailable($request->validated('code'), (int) $part->dealer_id, (int) $part->getKey());
            }

            $part->update($request->partAttributes());

            $extra = $part->extra ?? new PartExtra([
                'id' => $part->getKey(),
                'stock' => 0,
                'custom' => [],
            ]);
            $extra->fill($request->extraAttributes())->save();
            if ($extra->wasRecentlyCreated || $extra->wasChanged('cost_price')) {
                app(PartStockValuation::class)->record($part);
            }
        }, 3);

        return redirect()
            ->route('app.parts.show', $part)
            ->with('status', 'Part updated successfully.');
    }

    public function archive(int $part): RedirectResponse
    {
        $part = $this->findPart($part);

        Gate::authorize('archive', $part);

        DB::transaction(function () use ($part): void {
            $part->update(['status' => 'archived']);
            app(PartStockValuation::class)->record($part);
        }, 3);

        return redirect()
            ->route('app.parts.show', $part)
            ->with('status', 'Part archived successfully.');
    }

    public function restore(int $part): RedirectResponse
    {
        $part = $this->findPart($part);

        Gate::authorize('restore', $part);

        DB::transaction(function () use ($part): void {
            Dealer::query()->whereKey($part->dealer_id)->lockForUpdate()->firstOrFail();
            $this->ensureActiveCodeAvailable(
                $part->code,
                (int) $part->dealer_id,
                (int) $part->getKey(),
            );
            $part->update(['status' => 'active']);
            app(PartStockValuation::class)->record($part);
        }, 3);

        return redirect()
            ->route('app.parts.show', $part)
            ->with('status', 'Part restored successfully.');
    }

    private function findPart(int $part, bool $withDetails = false): Part
    {
        return Part::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->with(['extra', 'lastSupplier'])
            ->when($withDetails, fn (Builder $query) => $query
                ->withCount(['partPurchaseLines', 'partSaleLines', 'inventoryMovements'])
                ->withSum([
                    'jobCardLines as booked_stock' => fn (Builder $query) => $query
                        ->whereHas('jobCard', fn (Builder $query) => $query
                            ->whereIn('status', ['active', 'awaiting approval'])),
                ], 'qty'))
            ->findOrFail($part);
    }

    private function ensureActiveCodeAvailable(string $code, int $dealerId, ?int $ignoreId = null): void
    {
        $exists = Part::query()
            ->where('dealer_id', $dealerId)
            ->where('status', 'active')
            ->where('code', $code)
            ->when($ignoreId, fn (Builder $query, int $id): Builder => $query->whereKeyNot($id))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'code' => 'An active part with this code already exists for the dealer.',
            ]);
        }
    }

    private function vatRates(int $dealerId): array
    {
        $rates = VatType::query()
            ->where('dealer_id', $dealerId)
            ->where('status', 'active')
            ->where('parts', true)
            ->where('type', 'sales')
            ->get(['rate', 'parts_type']);

        return [
            'retail' => $rates->where('parts_type', 'retail')->pluck('rate')->unique()->values()->all(),
            'service' => $rates->where('parts_type', 'service')->pluck('rate')->unique()->values()->all(),
        ];
    }

    private function summary(): array
    {
        $summary = Part::query()
            ->forCurrentDealer()
            ->where('parts.status', 'active')
            ->leftJoin('parts_extras', 'parts_extras.id', '=', 'parts.id')
            ->selectRaw('COUNT(parts.id) active_parts')
            ->selectRaw('COALESCE(SUM(parts.stock), 0) total_units')
            ->selectRaw('SUM(CASE WHEN parts.stock < 0 THEN 1 ELSE 0 END) negative_stock')
            ->selectRaw('COALESCE(SUM(parts.stock * COALESCE(parts_extras.cost_price, 0)), 0) stock_value')
            ->first();

        return [
            'active_parts' => (int) ($summary?->active_parts ?? 0),
            'total_units' => number_format((float) ($summary?->total_units ?? 0), 3, '.', ''),
            'negative_stock' => (int) ($summary?->negative_stock ?? 0),
            'stock_value' => number_format((float) ($summary?->stock_value ?? 0), 2, '.', ''),
        ];
    }
}
