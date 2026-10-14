<?php

namespace App\PaymentPartners\Queries;

use App\ListViews\ListSorting;
use App\Models\PaymentPartner;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class PaymentPartnerIndexQuery
{
    /** @param array<string, mixed> $filters */
    public function get(array $filters): LengthAwarePaginator
    {
        $query = PaymentPartner::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->withCount('jobCardsAsWarrantyProvider')
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $search = trim($search);
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone_number', 'like', "%{$search}%");
                });
            })
            ->when($filters['capability'] ?? null, function (Builder $query, string $capability): void {
                match ($capability) {
                    'standard' => $query->where('supports_sales_finance', false)
                        ->where('supports_warranty_claims', false),
                    'sales_finance' => $query->where('supports_sales_finance', true),
                    'warranty' => $query->where('supports_warranty_claims', true),
                    'both' => $query->where('supports_sales_finance', true)
                        ->where('supports_warranty_claims', true),
                    default => null,
                };
            })
            ->when($filters['xero'] ?? null, fn (Builder $query, string $xero): Builder => $xero === 'linked'
                ? $query->whereNotNull('xero_contact_id')
                : $query->whereNull('xero_contact_id'));

        if (($filters['status'] ?? 'active') === 'archived') {
            $query->whereIn('status', ['archived', 'inactive']);
        } else {
            $query->where('status', 'active');
        }

        if (! app(ListSorting::class)->apply($query, 'payment_partners', $filters['sort'] ?? null)) {
            match ($filters['sort'] ?? 'name') {
                'newest' => $query->orderByDesc('id'),
                'capability' => $query->orderByDesc('supports_sales_finance')
                    ->orderByDesc('supports_warranty_claims')->orderBy('name'),
                default => $query->orderBy('name')->orderBy('id'),
            };
        }

        return $query
            ->paginate((int) ($filters['per_page'] ?? 25))
            ->withQueryString();
    }

    /** @return array{active:int,standard:int,sales_finance:int,warranty:int,archived:int} */
    public function summary(): array
    {
        $query = PaymentPartner::query()->forCurrentDealer()->where('status', '!=', 'deleted');
        $active = (clone $query)->where('status', 'active');

        return [
            'active' => (clone $active)->count(),
            'standard' => (clone $active)->where('supports_sales_finance', false)
                ->where('supports_warranty_claims', false)->count(),
            'sales_finance' => (clone $active)->where('supports_sales_finance', true)->count(),
            'warranty' => (clone $active)->where('supports_warranty_claims', true)->count(),
            'archived' => (clone $query)->whereIn('status', ['archived', 'inactive'])->count(),
        ];
    }
}
