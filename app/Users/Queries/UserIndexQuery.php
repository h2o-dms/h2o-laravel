<?php

namespace App\Users\Queries;

use App\ListViews\ListSorting;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class UserIndexQuery
{
    /**
     * @param  array{search?:string|null,role?:string|null,access_level?:string|null,status?:string|null,sort?:string|null,per_page?:int|null}  $filters
     */
    public function get(array $filters): LengthAwarePaginator
    {
        return $this->query($filters)->paginate((int) ($filters['per_page'] ?? 25))->withQueryString();
    }

    public function query(array $filters): Builder
    {
        $query = User::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $term = '%'.trim($search).'%';

                $query->where(function (Builder $query) use ($term): void {
                    $query
                        ->where('name', 'like', $term)
                        ->orWhere('first_name', 'like', $term)
                        ->orWhere('last_name', 'like', $term)
                        ->orWhere('email', 'like', $term);
                });
            })
            ->when(
                $filters['role'] ?? null,
                fn (Builder $query, string $role): Builder => $query->where('type', $role),
            )
            ->when(
                $filters['access_level'] ?? null,
                fn (Builder $query, string $accessLevel): Builder => $query->where('permissions', $accessLevel),
            );

        if (($filters['status'] ?? 'active') === 'archived') {
            $query->whereIn('status', ['archived', 'inactive']);
        } else {
            $query->where('status', 'active');
        }

        if (! app(ListSorting::class)->apply($query, 'users', $filters['sort'] ?? null)) {
            match ($filters['sort'] ?? 'name') {
                'newest' => $query->orderByDesc('id'),
                'role' => $query->orderBy('type')->orderBy('name'),
                'access_level' => $query->orderBy('permissions')->orderBy('name'),
                default => $query->orderBy('name')->orderBy('id'),
            };
        }

        return $query;
    }

    /** @return array{active:int,technicians:int,administrators:int,archived:int} */
    public function summary(): array
    {
        $query = User::query()->forCurrentDealer()->where('status', '!=', 'deleted');

        return [
            'active' => (clone $query)->where('status', 'active')->count(),
            'technicians' => (clone $query)
                ->where('status', 'active')
                ->where('type', 'technician')
                ->count(),
            'administrators' => (clone $query)
                ->where('status', 'active')
                ->whereIn('permissions', ['administrator', 'super admin'])
                ->count(),
            'archived' => (clone $query)->whereIn('status', ['archived', 'inactive'])->count(),
        ];
    }
}
