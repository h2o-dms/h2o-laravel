<?php

namespace App\Leads\Queries;

use App\ListViews\ListSorting;
use App\Models\Lead;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class LeadIndexQuery
{
    /** @param array<string, mixed> $filters */
    public function get(array $filters): LengthAwarePaginator
    {
        return $this->query($filters)->paginate((int) ($filters['per_page'] ?? 25))->withQueryString();
    }

    public function query(array $filters): Builder
    {
        $query = Lead::query()
            ->forCurrentDealer()
            ->whereIn('status', ['open', 'closed', 'converted'])
            ->with(['customer', 'salesperson'])
            ->withCount([
                'leadVehicles as lead_vehicles_count' => fn (Builder $query) => $query->where('status', 'active'),
                'notes' => fn (Builder $query) => $query->where('status', 'active'),
            ])
            ->when($filters['status'] ?? 'open', function (Builder $query, string $status): void {
                if ($status !== 'all') {
                    $query->where('status', $status);
                }
            })
            ->when($filters['source'] ?? null, fn (Builder $query, string $source) => $query->where('source', $source))
            ->when(($filters['salesperson_ids'] ?? []) ?: (isset($filters['salesperson_id']) ? [$filters['salesperson_id']] : []),
                function (Builder $query, array $ids): void {
                    $query->where(function (Builder $query) use ($ids): void {
                        $query->whereIn('salesperson_id', $ids);
                        if (in_array(0, $ids, true)) {
                            $query->orWhereNull('salesperson_id');
                        }
                    });
                })
            ->when($filters['contact_id'] ?? null, fn (Builder $query, int $contactId) => $query->where('customer_id', $contactId))
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $term = '%'.trim($search).'%';

                $query->where(function (Builder $query) use ($term): void {
                    $query
                        ->where('first_name', 'like', $term)
                        ->orWhere('last_name', 'like', $term)
                        ->orWhere('email', 'like', $term)
                        ->orWhere('mobile_number', 'like', $term)
                        ->orWhere('phone_number', 'like', $term)
                        ->orWhereHas('customer', function (Builder $query) use ($term): void {
                            $query
                                ->where('first_name', 'like', $term)
                                ->orWhere('last_name', 'like', $term)
                                ->orWhere('name', 'like', $term)
                                ->orWhere('email', 'like', $term)
                                ->orWhere('mobile', 'like', $term);
                        });
                });
            });

        if (! app(ListSorting::class)->apply($query, 'leads', $filters['sort'] ?? null)) {
            match ($filters['sort'] ?? 'newest') {
                'oldest' => $query->orderBy('id'),
                'name' => $query->orderBy('first_name')->orderBy('last_name')->orderBy('id'),
                default => $query->orderByDesc('id'),
            };
        }

        return $query;
    }
}
