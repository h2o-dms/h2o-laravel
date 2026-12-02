<?php

namespace App\Sales\Queries;

use App\ListViews\ListSorting;
use App\Models\Sale;
use App\Sales\VehicleSaleStatus;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class SoldStockQuery
{
    /** @param array<string, mixed> $filters */
    public function get(array $filters): LengthAwarePaginator
    {
        return $this->query($filters)->paginate((int) ($filters['per_page'] ?? 25))->withQueryString();
    }

    public function query(array $filters): Builder
    {
        $query = Sale::query()->forCurrentDealer()
            ->whereIn('status', VehicleSaleStatus::values())
            ->with(['customer', 'extra.tradeVehicle', 'financial', 'paymentPartner', 'salesperson', 'vehicle'])
            ->when($filters['status'] ?? null, fn (Builder $query, string $status): Builder => $query->where('status', $status))
            ->when($filters['date_from'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('date', '>=', $date))
            ->when($filters['date_to'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('date', '<=', $date))
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $term = '%'.trim($search).'%';
                $query->where(function (Builder $query) use ($term): void {
                    $query->where('customer_name', 'like', $term)
                        ->orWhere('salesperson_name', 'like', $term)
                        ->orWhereHas('vehicle', fn (Builder $vehicle): Builder => $vehicle
                            ->where('registration', 'like', $term)
                            ->orWhere('stock_number', 'like', $term)
                            ->orWhere('make_name', 'like', $term)
                            ->orWhere('model_name', 'like', $term));
                });
            });

        if (! app(ListSorting::class)->apply($query, 'sold_vehicles', $filters['sort'] ?? null)) {
            match ($filters['sort'] ?? 'newest') {
                'oldest' => $query->orderBy('date')->orderBy('id'),
                'price_asc' => $query->orderBy('retail_price')->orderByDesc('id'),
                'price_desc' => $query->orderByDesc('retail_price')->orderByDesc('id'),
                default => $query->orderByDesc('date')->orderByDesc('id'),
            };
        }

        return $query;
    }

    /** @return array<string, int|float> */
    public function summary(): array
    {
        $query = Sale::query()->forCurrentDealer()->whereIn('status', VehicleSaleStatus::values());

        return [
            'total' => (clone $query)->count(),
            'sold' => (clone $query)->where('status', VehicleSaleStatus::Sold->value)->count(),
            'awaiting_invoice' => (clone $query)->where('status', VehicleSaleStatus::AwaitingInvoice->value)->count(),
            'awaiting_approval' => (clone $query)->where('status', VehicleSaleStatus::AwaitingApproval->value)->count(),
            'cancelled' => (clone $query)->where('status', VehicleSaleStatus::Cancelled->value)->count(),
            'gross_sales' => round((float) (clone $query)->where('status', 'sold')->sum('retail_price'), 2),
        ];
    }
}
