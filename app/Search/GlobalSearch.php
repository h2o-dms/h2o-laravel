<?php

namespace App\Search;

use App\JobCards\TechnicianJobCardAccess;
use App\Models\Contact;
use App\Models\FinancialDocument;
use App\Models\JobCard;
use App\Models\Lead;
use App\Models\Part;
use App\Models\PartPurchase;
use App\Models\PartSale;
use App\Models\Quote;
use App\Models\Sale;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

final class GlobalSearch
{
    private const PER_GROUP_LIMIT = 5;

    public function __construct(private readonly TechnicianJobCardAccess $technicianAccess) {}

    /**
     * @return array{query: string, groups: array<int, array{type: string, label: string, items: array<int, array<string, mixed>>}>, total: int}
     */
    public function search(User $user, string $term): array
    {
        $term = trim($term);

        if (mb_strlen($term) < 2) {
            return ['query' => $term, 'groups' => [], 'total' => 0];
        }

        if ($user->operationalRole() === 'technician') {
            return $this->response($term, [
                $this->technicianJobCards($user, $term),
            ]);
        }

        $groups = [];

        if (Gate::forUser($user)->allows('viewAny', Vehicle::class)) {
            $groups[] = $this->vehicles($term);
        }

        if (Gate::forUser($user)->allows('viewAny', Contact::class)) {
            $groups[] = $this->contacts($term);
        }

        if (Gate::forUser($user)->allows('viewAny', Lead::class)) {
            $groups[] = $this->leads($term);
        }

        if (Gate::forUser($user)->allows('viewAny', JobCard::class)) {
            $groups[] = $this->jobCards($term);
        }

        if (Gate::forUser($user)->allows('viewAny', Part::class)) {
            $groups[] = $this->parts($term);
        }

        if (Gate::forUser($user)->allows('viewAny', Quote::class)) {
            $groups[] = $this->quotes($term);
        }

        if (Gate::forUser($user)->allows('viewAny', Sale::class)) {
            $groups[] = $this->vehicleSales($term);
        }

        if (Gate::forUser($user)->allows('viewAny', PartPurchase::class)) {
            $groups[] = $this->partPurchases($term);
        }

        if (Gate::forUser($user)->allows('viewAny', PartSale::class)) {
            $groups[] = $this->partSales($term);
        }

        if (Gate::forUser($user)->allows('viewAny', FinancialDocument::class)) {
            $groups[] = $this->financialDocuments($term);
        }

        if (Gate::forUser($user)->allows('viewAny', User::class)) {
            $groups[] = $this->users($user, $term);
        }

        return $this->response($term, $groups);
    }

    /** @return array{type: string, label: string, items: array<int, array<string, mixed>>} */
    private function vehicles(string $term): array
    {
        $items = Vehicle::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->where(function (Builder $query) use ($term): void {
                $this->match($query, ['registration', 'chassis', 'make_name', 'model_name', 'trim'], $term);

                if (($number = $this->number($term)) !== null) {
                    $query->orWhere('stock_number', $number);
                }
            })
            ->latest('id')
            ->limit(self::PER_GROUP_LIMIT)
            ->get(['id', 'registration', 'make_name', 'model_name', 'trim', 'stock_number', 'status'])
            ->map(fn (Vehicle $vehicle): array => $this->item(
                'vehicle',
                $vehicle->id,
                filled($vehicle->registration) ? $vehicle->registration : "Vehicle #{$vehicle->id}",
                $this->join([$vehicle->make_name, $vehicle->model_name, $vehicle->trim, $vehicle->stock_number ? "Stock #{$vehicle->stock_number}" : null]),
                $vehicle->status,
                route('app.vehicles.show', $vehicle, false),
            ))->all();

        return $this->group('vehicles', 'Vehicles', $items);
    }

    /** @return array{type: string, label: string, items: array<int, array<string, mixed>>} */
    private function contacts(string $term): array
    {
        $items = Contact::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->where(fn (Builder $query) => $this->match($query, ['name', 'first_name', 'last_name', 'email', 'alt_email', 'phone_number', 'mobile', 'xero_id'], $term))
            ->latest('id')
            ->limit(self::PER_GROUP_LIMIT)
            ->get(['id', 'kind', 'name', 'first_name', 'last_name', 'email', 'alt_email', 'phone_number', 'mobile', 'type', 'status'])
            ->map(function (Contact $contact): array {
                $name = trim((string) ($contact->name ?: $this->join([$contact->first_name, $contact->last_name])));

                return $this->item(
                    'contact',
                    $contact->id,
                    $name !== '' ? $name : "Contact #{$contact->id}",
                    $this->join([$contact->email, $contact->alt_email, $contact->mobile ?: $contact->phone_number]),
                    $contact->type,
                    route('app.contacts.show', $contact, false),
                );
            })->all();

        return $this->group('contacts', 'Contacts', $items);
    }

    /** @return array{type: string, label: string, items: array<int, array<string, mixed>>} */
    private function leads(string $term): array
    {
        $items = Lead::query()
            ->forCurrentDealer()
            ->whereIn('status', ['open', 'closed', 'converted'])
            ->where(fn (Builder $query) => $this->match($query, ['first_name', 'last_name', 'email', 'phone_number', 'mobile_number'], $term))
            ->latest('id')
            ->limit(self::PER_GROUP_LIMIT)
            ->get(['id', 'first_name', 'last_name', 'email', 'phone_number', 'mobile_number', 'source', 'status'])
            ->map(fn (Lead $lead): array => $this->item(
                'lead',
                $lead->id,
                $this->join([$lead->first_name, $lead->last_name]) ?: "Lead #{$lead->id}",
                $this->join([$lead->email, $lead->mobile_number ?: $lead->phone_number, $lead->source]),
                $lead->status,
                route('app.leads.show', $lead, false),
            ))->all();

        return $this->group('leads', 'Leads', $items);
    }

    /** @return array{type: string, label: string, items: array<int, array<string, mixed>>} */
    private function jobCards(string $term): array
    {
        $query = JobCard::query()->forCurrentDealer();

        return $this->jobCardGroup($query, $term, false);
    }

    /** @return array{type: string, label: string, items: array<int, array<string, mixed>>} */
    private function technicianJobCards(User $user, string $term): array
    {
        return $this->jobCardGroup($this->technicianAccess->query($user), $term, true);
    }

    /** @return array{type: string, label: string, items: array<int, array<string, mixed>>} */
    private function jobCardGroup(Builder $query, string $term, bool $technician): array
    {
        $items = $query
            ->whereIn('status', ['active', 'awaiting approval', 'closed'])
            ->where(function (Builder $query) use ($term): void {
                $this->match($query, ['registration', 'contact_name'], $term);

                if (($number = $this->number($term)) !== null) {
                    $query->orWhere('number', $number);
                }
            })
            ->latest('id')
            ->limit(self::PER_GROUP_LIMIT)
            ->get(['id', 'number', 'registration', 'contact_name', 'status'])
            ->map(fn (JobCard $jobCard): array => $this->item(
                'job_card',
                $jobCard->id,
                $jobCard->number ? "Job Card #{$jobCard->number}" : "Job Card #{$jobCard->id}",
                $this->join([$jobCard->registration, $jobCard->contact_name]),
                $jobCard->status,
                route($technician ? 'app.technician.job-cards.show' : 'app.job-cards.show', $jobCard, false),
            ))->all();

        return $this->group('job_cards', $technician ? 'My Job Cards' : 'Job Cards', $items);
    }

    /** @return array{type: string, label: string, items: array<int, array<string, mixed>>} */
    private function parts(string $term): array
    {
        $items = Part::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->where(fn (Builder $query) => $this->match($query, ['code', 'name'], $term))
            ->latest('id')
            ->limit(self::PER_GROUP_LIMIT)
            ->get(['id', 'code', 'name', 'stock', 'status'])
            ->map(fn (Part $part): array => $this->item(
                'part',
                $part->id,
                $part->code,
                $this->join([$part->name, "Stock {$part->stock}"]),
                $part->status,
                route('app.parts.show', $part, false),
            ))->all();

        return $this->group('parts', 'Parts', $items);
    }

    /** @return array{type: string, label: string, items: array<int, array<string, mixed>>} */
    private function quotes(string $term): array
    {
        $items = Quote::query()
            ->forCurrentDealer()
            ->where(function (Builder $query) use ($term): void {
                $this->match($query, ['lead_name', 'lead_email_snapshot', 'lead_phone_snapshot', 'reference', 'xero_id'], $term);

                if (($number = $this->number($term)) !== null) {
                    $query->orWhere('number', $number);
                }
            })
            ->latest('id')
            ->limit(self::PER_GROUP_LIMIT)
            ->get(['id', 'number', 'version', 'lead_name', 'reference', 'status'])
            ->map(fn (Quote $quote): array => $this->item(
                'quote',
                $quote->id,
                "Quote #{$quote->number} v{$quote->version}",
                $this->join([$quote->lead_name, $quote->reference]),
                $quote->status,
                route('app.quotes.show', $quote, false),
            ))->all();

        return $this->group('quotes', 'Quotes', $items);
    }

    /** @return array{type: string, label: string, items: array<int, array<string, mixed>>} */
    private function vehicleSales(string $term): array
    {
        $items = Sale::query()
            ->forCurrentDealer()
            ->with('vehicle:id,registration,make_name,model_name')
            ->where('status', '!=', 'deleted')
            ->where(function (Builder $query) use ($term): void {
                $this->match($query, ['customer_name', 'salesperson_name', 'xero_id'], $term);
                $query->orWhereHas('vehicle', fn (Builder $vehicle) => $this->match($vehicle, ['registration', 'chassis', 'make_name', 'model_name'], $term));

                if (($number = $this->number($term)) !== null) {
                    $query->orWhere('id', $number);
                }
            })
            ->latest('id')
            ->limit(self::PER_GROUP_LIMIT)
            ->get(['id', 'vehicle_id', 'customer_name', 'salesperson_name', 'status'])
            ->map(function (Sale $sale): array {
                $vehicle = $sale->vehicle;

                return $this->item(
                    'vehicle_sale',
                    $sale->id,
                    $vehicle?->registration ? "{$vehicle->registration} sale" : "Vehicle sale #{$sale->id}",
                    $this->join([$vehicle?->make_name, $vehicle?->model_name, $sale->customer_name]),
                    $sale->status,
                    route('app.vehicle-sales.show', $sale, false),
                );
            })->all();

        return $this->group('vehicle_sales', 'Vehicle Sales', $items);
    }

    /** @return array{type: string, label: string, items: array<int, array<string, mixed>>} */
    private function partPurchases(string $term): array
    {
        $items = PartPurchase::query()
            ->forCurrentDealer()
            ->where(function (Builder $query) use ($term): void {
                $this->match($query, ['supplier_name_snapshot', 'supplier_reference', 'legacy_xero_reference', 'xero_id'], $term);

                if (($number = $this->number($term)) !== null) {
                    $query->orWhere('number', $number);
                }
            })
            ->latest('id')
            ->limit(self::PER_GROUP_LIMIT)
            ->get(['id', 'number', 'type', 'supplier_name_snapshot', 'supplier_reference', 'status'])
            ->map(fn (PartPurchase $purchase): array => $this->item(
                'part_purchase',
                $purchase->id,
                ($purchase->type?->label() ?? 'Parts purchase').($purchase->number ? " #{$purchase->number}" : " #{$purchase->id}"),
                $this->join([$purchase->supplier_name_snapshot, $purchase->supplier_reference]),
                $purchase->status,
                route('app.part-purchases.show', $purchase, false),
            ))->all();

        return $this->group('part_purchases', 'Part Purchases', $items);
    }

    /** @return array{type: string, label: string, items: array<int, array<string, mixed>>} */
    private function partSales(string $term): array
    {
        $items = PartSale::query()
            ->forCurrentDealer()
            ->where(function (Builder $query) use ($term): void {
                $this->match($query, ['customer_name_snapshot', 'reference', 'legacy_document_number', 'legacy_xero_reference', 'xero_id'], $term);

                if (($number = $this->number($term)) !== null) {
                    $query->orWhere('number', $number);
                }
            })
            ->latest('id')
            ->limit(self::PER_GROUP_LIMIT)
            ->get(['id', 'number', 'document_type', 'customer_name_snapshot', 'reference', 'status'])
            ->map(fn (PartSale $sale): array => $this->item(
                'part_sale',
                $sale->id,
                ($sale->document_type?->label() ?? 'Parts sale').($sale->number ? " #{$sale->number}" : " #{$sale->id}"),
                $this->join([$sale->customer_name_snapshot, $sale->reference]),
                $sale->status,
                route('app.part-sales.show', $sale, false),
            ))->all();

        return $this->group('part_sales', 'Part Sales', $items);
    }

    /** @return array{type: string, label: string, items: array<int, array<string, mixed>>} */
    private function financialDocuments(string $term): array
    {
        $items = FinancialDocument::query()
            ->forCurrentDealer()
            ->where(function (Builder $query) use ($term): void {
                $this->match($query, ['counterparty_name_snapshot', 'reference', 'xero_id'], $term);

                if (($number = $this->number($term)) !== null) {
                    $query->orWhere('number', $number);
                }
            })
            ->latest('id')
            ->limit(self::PER_GROUP_LIMIT)
            ->get(['id', 'family', 'number', 'counterparty_name_snapshot', 'reference', 'status'])
            ->map(fn (FinancialDocument $document): array => $this->item(
                'financial_document',
                $document->id,
                $document->label(),
                $this->join([$document->counterparty_name_snapshot, $document->reference]),
                $document->status,
                route('app.financial-documents.show', $document, false),
            ))->all();

        return $this->group('financial_documents', 'Invoices & Credit Notes', $items);
    }

    /** @return array{type: string, label: string, items: array<int, array<string, mixed>>} */
    private function users(User $requestingUser, string $term): array
    {
        $items = User::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->when(! $requestingUser->isSuperAdmin(), fn (Builder $query) => $query->where(function (Builder $query): void {
                $query->whereNull('permissions')->orWhereNotIn('permissions', ['super admin']);
            }))
            ->where(fn (Builder $query) => $this->match($query, ['name', 'first_name', 'last_name', 'email', 'permissions', 'type'], $term))
            ->latest('id')
            ->limit(self::PER_GROUP_LIMIT)
            ->get(['id', 'name', 'email', 'permissions', 'type', 'status'])
            ->map(fn (User $user): array => $this->item(
                'user',
                $user->id,
                $user->name,
                $user->email,
                $user->accessLevel(),
                route('app.users.edit', $user, false),
            ))->all();

        return $this->group('users', 'Users', $items);
    }

    private function match(Builder $query, array $columns, string $term): void
    {
        $tokens = preg_split('/\s+/', trim($term)) ?: [];

        foreach ($tokens as $token) {
            $query->where(function (Builder $query) use ($columns, $token): void {
                foreach ($columns as $index => $column) {
                    $method = $index === 0 ? 'where' : 'orWhere';
                    $query->{$method}($column, 'like', "%{$token}%");
                }
            });
        }
    }

    private function number(string $term): ?int
    {
        if (! preg_match('/(?:^|[^0-9])0*([0-9]+)$/', $term, $matches)) {
            return null;
        }

        return (int) $matches[1];
    }

    /** @param array<int, string|null> $parts */
    private function join(array $parts): string
    {
        return collect($parts)
            ->filter(fn (mixed $part): bool => filled($part))
            ->implode(' · ');
    }

    /** @return array<string, mixed> */
    private function item(string $type, int $id, string $title, string $subtitle, ?string $meta, string $url): array
    {
        return [
            'id' => "{$type}-{$id}",
            'type' => $type,
            'title' => $title,
            'subtitle' => $subtitle,
            'meta' => $meta ? ucwords(str_replace('_', ' ', $meta)) : null,
            'url' => $url,
        ];
    }

    /** @param array<int, array<string, mixed>> $items */
    private function group(string $type, string $label, array $items): array
    {
        return compact('type', 'label', 'items');
    }

    /**
     * @param  array<int, array{type: string, label: string, items: array<int, array<string, mixed>>}>  $groups
     * @return array{query: string, groups: array<int, array{type: string, label: string, items: array<int, array<string, mixed>>}>, total: int}
     */
    private function response(string $term, array $groups): array
    {
        $groups = array_values(array_filter($groups, fn (array $group): bool => $group['items'] !== []));

        return [
            'query' => $term,
            'groups' => $groups,
            'total' => array_sum(array_map(fn (array $group): int => count($group['items']), $groups)),
        ];
    }
}
