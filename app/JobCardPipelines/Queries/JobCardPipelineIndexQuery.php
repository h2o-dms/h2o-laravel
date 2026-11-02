<?php

namespace App\JobCardPipelines\Queries;

use App\ListViews\ListSorting;
use App\Models\JobCardPipeline;
use App\Tenancy\DealerContext;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class JobCardPipelineIndexQuery
{
    public function __construct(private readonly DealerContext $dealerContext) {}

    /** @param array<string, mixed> $filters */
    public function get(array $filters): LengthAwarePaginator
    {
        return $this->query($filters)->paginate((int) ($filters['per_page'] ?? 25))->withQueryString();
    }

    public function query(array $filters): Builder
    {
        $query = JobCardPipeline::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->with('user')
            ->withCount(['jobCards' => fn (Builder $query) => $query
                ->where('dealer_id', $this->dealerContext->id())])
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query
                ->where('name', 'like', '%'.trim($search).'%'))
            ->when($filters['job_status'] ?? null, fn ($query, $status) => $query->where('job_status', $status));

        if (($filters['status'] ?? 'active') === 'inactive') {
            $query->whereIn('status', ['archived', 'inactive']);
        } else {
            $query->where('status', 'active');
        }

        if (! app(ListSorting::class)->apply($query, 'job_card_pipelines', $filters['sort'] ?? null)) {
            match ($filters['sort'] ?? 'name') {
                'newest' => $query->orderByDesc('id'),
                'usage' => $query->orderByDesc('job_cards_count')->orderBy('name'),
                default => $query->orderByDesc('is_default')->orderBy('name')->orderBy('id'),
            };
        }

        return $query;
    }

    /** @return array{active:int,defaults:int,in_use:int,inactive:int} */
    public function summary(): array
    {
        $query = JobCardPipeline::query()->forCurrentDealer()->where('status', '!=', 'deleted');
        $active = (clone $query)->where('status', 'active');

        return [
            'active' => (clone $active)->count(),
            'defaults' => (clone $active)->where('is_default', true)->count(),
            'in_use' => (clone $active)->whereHas('jobCards', fn (Builder $query) => $query
                ->where('dealer_id', $this->dealerContext->id()))->count(),
            'inactive' => (clone $query)->whereIn('status', ['archived', 'inactive'])->count(),
        ];
    }
}
