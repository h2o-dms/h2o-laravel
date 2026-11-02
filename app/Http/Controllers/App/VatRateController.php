<?php

namespace App\Http\Controllers\App;

use App\Costs\CostCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\VatRates\StoreVatRateRequest;
use App\Http\Requests\VatRates\UpdateVatRateRequest;
use App\Http\Requests\VatRates\VatRateIndexRequest;
use App\ListViews\ListingCounts;
use App\ListViews\ListViewManager;
use App\Models\Cost;
use App\Models\PartExtra;
use App\Models\VatType;
use App\Tenancy\DealerContext;
use App\VatRates\Queries\VatRateIndexQuery;
use App\VatRates\VatRateData;
use App\VatRates\VatRateScheme;
use App\VatRates\VatRateType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class VatRateController extends Controller
{
    public function index(
        VatRateIndexRequest $request,
        VatRateIndexQuery $query,
        ListViewManager $views,
    ): Response {
        $filters = $request->validated();
        $vatRates = $query->get($filters);
        $vatRates->through(fn (VatType $vatRate): array => VatRateData::forIndex($vatRate));

        return Inertia::render('App/VatRates/Index', [
            'category_counts' => ListingCounts::group($query->query([...$filters, 'type' => '']), 'type'),
            'vat_rates' => $vatRates,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'type' => $filters['type'] ?? '',
                'scheme' => $filters['scheme'] ?? '',
                'parts' => $filters['parts'] ?? '',
                'status' => $filters['status'] ?? 'active',
                'sort' => $filters['sort'] ?? 'name',
                'per_page' => (int) ($filters['per_page'] ?? 25),
            ],
            'types' => VatRateType::options(),
            'schemes' => VatRateScheme::options(),
            'summary' => $query->summary(),
            'list_view' => $views->forListing($request->user(), 'vat_rates'),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', VatType::class);

        return $this->formResponse('create', null, null);
    }

    public function replacement(int $vatRate): Response
    {
        $source = $this->findVatRate($vatRate);

        Gate::authorize('replace', $source);

        return $this->formResponse('create', null, $source);
    }

    public function store(StoreVatRateRequest $request, DealerContext $dealerContext): RedirectResponse
    {
        $actor = $request->user();
        $replacementOfId = $request->integer('replacement_of_id') ?: null;

        $vatRate = DB::transaction(function () use ($request, $dealerContext, $actor, $replacementOfId): VatType {
            $source = $replacementOfId
                ? VatType::query()->forCurrentDealer()->lockForUpdate()->findOrFail($replacementOfId)
                : null;

            if ($source !== null) {
                Gate::authorize('replace', $source);
            }

            $vatRate = VatType::query()->create([
                ...$request->vatRateAttributes(),
                'dealer_id' => $dealerContext->id(),
                'status' => 'active',
                'replacement_of_id' => $source?->getKey(),
                'created_by_user_id' => $actor->getKey(),
                'updated_by_user_id' => $actor->getKey(),
            ]);

            if ($source !== null) {
                $this->migrateConfigurationDefaults($source, $vatRate);
            }

            if ($source !== null && $source->status === 'active') {
                $source->update([
                    'status' => 'archived',
                    'archived_at' => now(),
                    'archived_by_user_id' => $actor->getKey(),
                    'updated_by_user_id' => $actor->getKey(),
                ]);
            }

            return $vatRate;
        });

        return redirect()
            ->route('app.vat-rates.edit', $vatRate)
            ->with('status', $replacementOfId
                ? 'Replacement VAT rate created and the previous rate archived.'
                : 'VAT rate created successfully.');
    }

    public function edit(int $vatRate): Response
    {
        $vatRate = $this->findVatRate($vatRate);

        Gate::authorize('view', $vatRate);

        return $this->formResponse('edit', $vatRate, null);
    }

    public function update(UpdateVatRateRequest $request, int $vatRate): RedirectResponse
    {
        $vatRate = $this->findVatRate($vatRate);

        $vatRate->update([
            ...$request->vatRateAttributes(),
            'updated_by_user_id' => $request->user()->getKey(),
        ]);

        return redirect()
            ->route('app.vat-rates.edit', $vatRate)
            ->with('status', 'VAT rate updated successfully.');
    }

    public function archive(int $vatRate): RedirectResponse
    {
        $vatRate = $this->findVatRate($vatRate);

        Gate::authorize('archive', $vatRate);

        $vatRate->update([
            'status' => 'archived',
            'archived_at' => now(),
            'archived_by_user_id' => request()->user()->getKey(),
            'updated_by_user_id' => request()->user()->getKey(),
        ]);

        return redirect()
            ->route('app.vat-rates.index', ['status' => 'archived'])
            ->with('status', 'VAT rate archived successfully. Historical references were preserved.');
    }

    public function restore(int $vatRate): RedirectResponse
    {
        $vatRate = $this->findVatRate($vatRate);

        Gate::authorize('restore', $vatRate);

        $vatRate->update([
            'status' => 'active',
            'archived_at' => null,
            'archived_by_user_id' => null,
            'updated_by_user_id' => request()->user()->getKey(),
        ]);

        return redirect()
            ->route('app.vat-rates.edit', $vatRate)
            ->with('status', 'VAT rate restored successfully.');
    }

    private function findVatRate(int $vatRate): VatType
    {
        return VatType::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->findOrFail($vatRate);
    }

    private function formResponse(string $mode, ?VatType $vatRate, ?VatType $replacementSource): Response
    {
        $actor = request()->user();
        $prefill = $replacementSource ? VatRateData::forForm($replacementSource) : null;

        return Inertia::render('App/VatRates/Form', [
            'mode' => $mode,
            'vat_rate' => $vatRate ? VatRateData::forForm($vatRate) : $prefill,
            'replacement_source' => $replacementSource ? [
                'id' => (int) $replacementSource->getKey(),
                'name' => $replacementSource->name,
            ] : null,
            'types' => VatRateType::options(),
            'schemes' => VatRateScheme::options(),
            'cost_categories' => CostCategory::options(),
            'action' => $vatRate
                ? route('app.vat-rates.update', $vatRate)
                : route('app.vat-rates.store'),
            'actions' => $vatRate ? [
                'can_update' => Gate::allows('update', $vatRate),
                'archive_url' => Gate::allows('archive', $vatRate)
                    ? route('app.vat-rates.archive', $vatRate)
                    : null,
                'restore_url' => Gate::allows('restore', $vatRate)
                    ? route('app.vat-rates.restore', $vatRate)
                    : null,
                'replacement_url' => Gate::allows('replace', $vatRate)
                    ? route('app.vat-rates.replacement', $vatRate)
                    : null,
            ] : ['can_update' => true],
        ]);
    }

    private function migrateConfigurationDefaults(VatType $source, VatType $replacement): void
    {
        foreach ([
            'purchase_vat_type_id',
            'sales_vat_type_id',
            'overhead_vat_type_id',
        ] as $column) {
            Cost::query()->where($column, $source->getKey())->update([
                $column => $replacement->getKey(),
            ]);
        }

        PartExtra::query()->where('retail_vat_type_id', $source->getKey())->update([
            'retail_vat_type_id' => $replacement->getKey(),
            'retail_vat' => $replacement->rate,
        ]);
        PartExtra::query()->where('service_vat_type_id', $source->getKey())->update([
            'service_vat_type_id' => $replacement->getKey(),
            'service_vat' => $replacement->rate,
        ]);
    }
}
