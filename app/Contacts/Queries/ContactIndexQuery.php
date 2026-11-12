<?php

namespace App\Contacts\Queries;

use App\Contacts\ContactActivity;
use App\ListViews\ListSorting;
use App\Models\Contact;
use App\Tenancy\DealerContext;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class ContactIndexQuery
{
    /**
     * @param  array{search?: string|null, type?: string|null, sort?: string|null, per_page?: int|null, inactivity?: string|null}  $filters
     */
    public function get(array $filters): LengthAwarePaginator
    {
        return $this->query($filters)->paginate((int) ($filters['per_page'] ?? 25))->withQueryString();
    }

    public function query(array $filters): Builder
    {
        $query = Contact::query()->forCurrentDealer()->where('status', '!=', 'deleted');
        if (($filters['inactivity'] ?? null) === 'review') {
            $dealerId = app(DealerContext::class)->id();
            $activity = app(ContactActivity::class);
            $query = $activity->requiringReview($activity->customers($dealerId), $dealerId);
        }

        $query
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $term = '%'.trim($search).'%';

                $query->where(function (Builder $query) use ($term): void {
                    $query
                        ->where('first_name', 'like', $term)
                        ->orWhere('last_name', 'like', $term)
                        ->orWhere('name', 'like', $term)
                        ->orWhere('email', 'like', $term)
                        ->orWhere('alt_email', 'like', $term)
                        ->orWhere('phone_number', 'like', $term)
                        ->orWhere('mobile', 'like', $term);
                });
            })
            ->when($filters['type'] ?? null, function (Builder $query, string $type): void {
                $query->where(function (Builder $query) use ($type): void {
                    $query->where('type', $type);

                    if ($type !== 'both') {
                        $query->orWhere('type', 'both');
                    }
                });
            });

        if (! app(ListSorting::class)->apply($query, 'contacts', $filters['sort'] ?? null)) {
            match ($filters['sort'] ?? 'newest') {
                'oldest' => $query->orderBy('id'),
                'name' => $query->orderByRaw("COALESCE(NULLIF(name, ''), first_name)")
                    ->orderBy('last_name')
                    ->orderBy('id'),
                default => $query->orderByDesc('id'),
            };
        }

        return $query;
    }
}
