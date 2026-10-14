<?php

namespace App\Vehicles\Queries;

use App\ListViews\ListSorting;
use App\Models\Vehicle;
use App\Vehicles\VehicleStatus;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class VehicleIndexQuery
{
    /** @param array<string, mixed> $filters */
    public function get(array $filters): LengthAwarePaginator
    {
        return $this->query($filters)->paginate((int) ($filters['per_page'] ?? 25))->withQueryString();
    }

    public function query(array $filters): Builder
    {
        $query = Vehicle::query()
            ->forCurrentDealer()
            ->with(['extra', 'category', 'vehicleType', 'supplier', 'salesperson'])
            ->where(function (Builder $query) use ($filters): void {
                $status = $filters['status'] ?? null;

                if ($status) {
                    $query->where('status', $status);

                    return;
                }

                $query->whereIn('status', VehicleStatus::activeValues());
            })
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $term = '%'.trim($search).'%';
                $compactTerm = '%'.preg_replace('/\s+/', '', trim($search)).'%';

                $query->where(function (Builder $query) use ($term, $compactTerm): void {
                    $query
                        ->where('registration', 'like', $term)
                        ->orWhereRaw("REPLACE(registration, ' ', '') LIKE ?", [$compactTerm])
                        ->orWhere('chassis', 'like', $term)
                        ->orWhere('make_name', 'like', $term)
                        ->orWhere('model_name', 'like', $term)
                        ->orWhere('trim', 'like', $term)
                        ->orWhere('stock_number', 'like', $term);
                });
            })
            ->when($filters['vehicle_type_id'] ?? null, fn (Builder $query, int $typeId) => $query->where('type_id', $typeId))
            ->when($filters['category_id'] ?? null, fn (Builder $query, int $categoryId) => $query->where('category_id', $categoryId))
            ->when(isset($filters['ready_for_sale']), fn (Builder $query) => $query->where(
                'ready_for_sale',
                $filters['ready_for_sale'] ? 'yes' : 'no',
            ));

        if (! app(ListSorting::class)->apply($query, 'vehicles', $filters['sort'] ?? null)) {
            match ($filters['sort'] ?? 'newest') {
                'oldest' => $query->orderBy('date_bought')->orderBy('id'),
                'stock_number' => $query->orderByDesc('stock_number')->orderByDesc('id'),
                'price_asc' => $query->orderBy('sticker_price')->orderByDesc('id'),
                'price_desc' => $query->orderByDesc('sticker_price')->orderByDesc('id'),
                default => $query->orderByDesc('date_bought')->orderByDesc('id'),
            };
        }

        return $query;
    }
}
