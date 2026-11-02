<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\JobCardPipelines\JobCardPipelineIndexRequest;
use App\Http\Requests\JobCardPipelines\SaveJobCardPipelineRequest;
use App\JobCardPipelines\JobCardPipelineData;
use App\JobCardPipelines\Queries\JobCardPipelineIndexQuery;
use App\ListViews\ListingCounts;
use App\ListViews\ListViewManager;
use App\Models\JobCardPipeline;
use App\Tenancy\DealerContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class JobCardPipelineController extends Controller
{
    public function index(
        JobCardPipelineIndexRequest $request,
        JobCardPipelineIndexQuery $query,
        ListViewManager $views,
    ): Response {
        $filters = $request->validated();
        $pipelines = $query->get($filters);
        $pipelines->through(
            fn (JobCardPipeline $pipeline): array => JobCardPipelineData::forIndex($pipeline),
        );

        $categoryCounts = ListingCounts::group($query->query([...$filters, 'job_status' => '']), 'job_status');

        return Inertia::render('App/JobCardPipelines/Index', [
            'category_counts' => $categoryCounts,
            'job_card_pipelines' => $pipelines,
            'filters' => [
                'job_status' => $filters['job_status'] ?? '',
                'search' => $filters['search'] ?? '',
                'status' => $filters['status'] ?? 'active',
                'sort' => $filters['sort'] ?? 'name',
                'per_page' => (int) ($filters['per_page'] ?? 25),
            ],
            'summary' => $query->summary(),
            'list_view' => $views->forListing($request->user(), 'job_card_pipelines'),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', JobCardPipeline::class);

        return $this->formResponse('create', null);
    }

    public function store(
        SaveJobCardPipelineRequest $request,
        DealerContext $dealerContext,
    ): RedirectResponse {
        $pipeline = DB::transaction(function () use ($request, $dealerContext): JobCardPipeline {
            $activePipelines = JobCardPipeline::query()
                ->where('dealer_id', $dealerContext->id())
                ->where('status', 'active')
                ->lockForUpdate()
                ->get();
            $name = $request->validated('name');
            $this->assertUniqueActiveName($dealerContext->id(), $name);
            $isDefault = $request->boolean('is_default')
                || ! $activePipelines->contains(fn (JobCardPipeline $pipeline): bool => $pipeline->is_default);

            if ($isDefault) {
                JobCardPipeline::query()
                    ->where('dealer_id', $dealerContext->id())
                    ->where('status', 'active')
                    ->update(['is_default' => false]);
            }

            return JobCardPipeline::query()->create([
                'dealer_id' => $dealerContext->id(),
                'name' => $name,
                'status' => 'active',
                'user_id' => $request->user()->getKey(),
                'is_default' => $isDefault,
                'job_status' => 'active',
            ]);
        }, 3);

        return redirect()
            ->route('app.job-card-pipelines.edit', $pipeline)
            ->with('status', 'Job card pipeline created successfully.');
    }

    public function edit(int $jobCardPipeline): Response
    {
        $pipeline = $this->findPipeline($jobCardPipeline);
        Gate::authorize('view', $pipeline);

        return $this->formResponse('edit', $pipeline);
    }

    public function update(
        SaveJobCardPipelineRequest $request,
        int $jobCardPipeline,
    ): RedirectResponse {
        $pipeline = $this->findPipeline($jobCardPipeline);
        Gate::authorize('update', $pipeline);

        DB::transaction(function () use ($request, $pipeline): void {
            $activePipelines = JobCardPipeline::query()
                ->where('dealer_id', $pipeline->dealer_id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->get();
            $lockedPipeline = $activePipelines->firstWhere('id', $pipeline->getKey())
                ?? throw ValidationException::withMessages(['name' => 'This pipeline is no longer active.']);
            $name = $request->validated('name');
            $this->assertUniqueActiveName((int) $pipeline->dealer_id, $name, (int) $pipeline->getKey());
            $otherHasDefault = $activePipelines->contains(
                fn (JobCardPipeline $candidate): bool => $candidate->getKey() !== $pipeline->getKey()
                    && $candidate->is_default,
            );
            $isDefault = $request->boolean('is_default')
                || $lockedPipeline->is_default
                || ! $otherHasDefault;

            if ($request->boolean('is_default')) {
                JobCardPipeline::query()
                    ->where('dealer_id', $pipeline->dealer_id)
                    ->where('status', 'active')
                    ->whereKeyNot($pipeline->getKey())
                    ->update(['is_default' => false]);
            }

            $lockedPipeline->update([
                'name' => $name,
                'is_default' => $isDefault,
                'job_status' => 'active',
            ]);
        }, 3);

        return redirect()
            ->route('app.job-card-pipelines.edit', $pipeline)
            ->with('status', 'Job card pipeline updated successfully.');
    }

    public function archive(int $jobCardPipeline): RedirectResponse
    {
        $pipeline = $this->findPipeline($jobCardPipeline);
        Gate::authorize('archive', $pipeline);

        DB::transaction(function () use ($pipeline): void {
            $activePipelines = JobCardPipeline::query()
                ->where('dealer_id', $pipeline->dealer_id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->orderBy('id')
                ->get();
            $lockedPipeline = $activePipelines->firstWhere('id', $pipeline->getKey());

            if (! $lockedPipeline) {
                return;
            }

            $remaining = $activePipelines->where('id', '!=', $pipeline->getKey());

            if ($lockedPipeline->is_default
                && ! $remaining->contains(fn (JobCardPipeline $candidate): bool => $candidate->is_default)) {
                $remaining->first()?->update(['is_default' => true]);
            }

            $lockedPipeline->update([
                'status' => 'inactive',
                'is_default' => false,
            ]);
        }, 3);

        return redirect()
            ->route('app.job-card-pipelines.index', ['status' => 'inactive'])
            ->with('status', 'Pipeline archived. Existing job card history was preserved.');
    }

    public function restore(int $jobCardPipeline): RedirectResponse
    {
        $pipeline = $this->findPipeline($jobCardPipeline);
        Gate::authorize('restore', $pipeline);

        DB::transaction(function () use ($pipeline): void {
            $activePipelines = JobCardPipeline::query()
                ->where('dealer_id', $pipeline->dealer_id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->get();
            $this->assertUniqueActiveName(
                (int) $pipeline->dealer_id,
                (string) $pipeline->name,
                (int) $pipeline->getKey(),
            );

            $pipeline->update([
                'status' => 'active',
                'is_default' => ! $activePipelines->contains(
                    fn (JobCardPipeline $candidate): bool => $candidate->is_default,
                ),
                'job_status' => 'active',
            ]);
        }, 3);

        return redirect()
            ->route('app.job-card-pipelines.edit', $pipeline)
            ->with('status', 'Job card pipeline restored successfully.');
    }

    private function findPipeline(int $jobCardPipeline): JobCardPipeline
    {
        $dealerId = app(DealerContext::class)->id();

        return JobCardPipeline::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->with('user')
            ->withCount(['jobCards' => fn ($query) => $query->where('dealer_id', $dealerId)])
            ->findOrFail($jobCardPipeline);
    }

    private function formResponse(string $mode, ?JobCardPipeline $pipeline): Response
    {
        return Inertia::render('App/JobCardPipelines/Form', [
            'mode' => $mode,
            'job_card_pipeline' => $pipeline ? JobCardPipelineData::forForm($pipeline) : null,
            'action' => $pipeline
                ? route('app.job-card-pipelines.update', $pipeline)
                : route('app.job-card-pipelines.store'),
            'actions' => $pipeline ? [
                'can_update' => Gate::allows('update', $pipeline),
                'archive_url' => Gate::allows('archive', $pipeline)
                    ? route('app.job-card-pipelines.archive', $pipeline)
                    : null,
                'restore_url' => Gate::allows('restore', $pipeline)
                    ? route('app.job-card-pipelines.restore', $pipeline)
                    : null,
            ] : ['can_update' => true],
        ]);
    }

    private function assertUniqueActiveName(int $dealerId, string $name, ?int $ignoreId = null): void
    {
        $duplicate = JobCardPipeline::query()
            ->where('dealer_id', $dealerId)
            ->where('status', 'active')
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'name' => 'An active job card pipeline with this name already exists for the dealer.',
            ]);
        }
    }
}
