<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\Targets\SaveTargetsRequest;
use App\Models\Target;
use App\Targets\SaveDealerTargets;
use App\Targets\TargetDimensionCatalog;
use App\Targets\TargetMetric;
use App\Tenancy\DealerContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class TargetController extends Controller
{
    public function index(
        Request $request,
        DealerContext $dealerContext,
        TargetDimensionCatalog $dimensionCatalog,
    ): Response {
        Gate::authorize('viewAny', Target::class);

        $currentYear = CarbonImmutable::now(config('h2o.display_timezone'))->year;
        $years = Target::query()
            ->where('dealer_id', $dealerContext->id())
            ->distinct()
            ->pluck('year')
            ->map(fn (mixed $year): int => (int) $year)
            ->push($currentYear, $currentYear + 1)
            ->unique()
            ->sortDesc()
            ->values();
        $selectedYear = $request->integer('year');

        if (! $years->contains($selectedYear)) {
            $selectedYear = $currentYear;
        }

        $type = mb_strtolower(trim((string) $request->query('type', 'sales')));

        if (! in_array($type, ['sales', 'service', 'stock'], true)) {
            $type = 'sales';
        }

        $metric = TargetMetric::tryFrom($request->integer('field'));

        if ($metric === null || $metric->type() !== $type) {
            $metric = TargetMetric::forType($type)[0];
        }

        $targets = Target::query()
            ->where('dealer_id', $dealerContext->id())
            ->where('year', $selectedYear)
            ->where('field_id', $metric->value)
            ->orderBy('month')
            ->orderBy('user_id')
            ->orderBy('split_id')
            ->get();
        $dimensions = $dimensionCatalog->for($metric, $dealerContext->id());
        $breakdownSplitIds = collect($dimensions['splits'])
            ->pluck('id')
            ->filter(fn (int $splitId): bool => $targets->contains(
                fn (Target $target): bool => $target->user_id === null
                    && (int) $target->split_id === $splitId
                    && (float) $target->value !== 0.0,
            ))
            ->values();

        if ($breakdownSplitIds->count() < 2) {
            $breakdownSplitIds = collect();
        }

        return Inertia::render('App/Targets/Index', [
            'years' => $years,
            'types' => TargetMetric::typeOptions(),
            'fields' => collect(TargetMetric::cases())->map->data()->values(),
            'selection' => [
                'year' => $selectedYear,
                'type' => $type,
                'field_id' => $metric->value,
            ],
            'field' => $metric->data(),
            'dimensions' => [
                ...$dimensions,
                'breakdown_split_ids' => $breakdownSplitIds,
            ],
            'values' => $targets->map(fn (Target $target): array => [
                'id' => (int) $target->getKey(),
                'month' => (int) $target->month,
                'user_id' => $target->user_id ? (int) $target->user_id : null,
                'split_id' => (int) $target->split_id,
                'value' => (string) $target->value,
            ]),
            'currency' => $dealerContext->dealer()->currency ?: 'EUR',
            'save_url' => route('app.targets.update'),
            'can_update' => Gate::allows('create', Target::class),
        ]);
    }

    public function update(
        SaveTargetsRequest $request,
        DealerContext $dealerContext,
        SaveDealerTargets $saveDealerTargets,
    ): RedirectResponse {
        $data = $request->validated();
        $metric = TargetMetric::from((int) $data['field_id']);
        $saved = $saveDealerTargets->handle(
            $dealerContext->id(),
            (int) $data['year'],
            $metric,
            $data['targets'],
        );

        return redirect()->route('app.targets.index', [
            'year' => $data['year'],
            'type' => $metric->type(),
            'field' => $metric->value,
        ])->with('status', "Saved {$saved} target cells successfully.");
    }
}
