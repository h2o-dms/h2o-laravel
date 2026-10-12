<?php

namespace App\Admin;

use App\Models\Dealer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class DealerUserActivity
{
    public const METRICS = [
        'vehicles' => ['label' => 'Vehicles added', 'description' => 'Vehicle records created, including trade-ins. Uses the creation date.'],
        'vehicle_invoices' => ['label' => 'Vehicles invoiced', 'description' => 'Completed vehicle sales by invoice date, attributed to the invoice issuer or legacy recorded-by user, not the assigned salesperson. Bookings and cancelled sales are excluded.'],
        'job_cards' => ['label' => 'Job cards created', 'description' => 'Job cards created in the period, including those later closed or archived.'],
        'part_sales' => ['label' => 'Parts sales invoices', 'description' => 'Posted counter parts invoices by document date. Quotes and credit notes are excluded. Counts documents, not quantities of parts.'],
        'part_purchases' => ['label' => 'Parts purchases', 'description' => 'Posted parts purchase invoices by document date. Credit notes are excluded.'],
        'applied_costs' => ['label' => 'Vehicle costs added', 'description' => 'Cost records applied to vehicles, by their original creation date.'],
        'parts' => ['label' => 'Parts registered', 'description' => 'New catalogue parts. Legacy parts without a creation date cannot be included.'],
        'costs' => ['label' => 'Costs registered', 'description' => 'New catalogue costs. Legacy costs without a creation date cannot be included. Creator tracking starts with this feature.'],
        'contacts' => ['label' => 'Contacts created', 'description' => 'Contacts created in the period. Historical contacts without recorded authors appear under Unattributed / system.'],
        'leads' => ['label' => 'Leads created', 'description' => 'Leads created in the period. Assigned salespeople are not treated as creators.'],
        'quotes' => ['label' => 'Quotes created', 'description' => 'Lead quotes created in the period.'],
        'validation_errors' => ['label' => 'Validation errors', 'description' => 'Requests rejected with HTTP 422. One failed submission counts once, regardless of the number of fields.'],
        'system_errors' => ['label' => 'System errors', 'description' => 'Requests that failed with HTTP 500 or higher. These describe system failures experienced by the user, not mistakes made by them.'],
        'request_errors' => ['label' => 'Other request errors', 'description' => 'Other failed requests, such as access denied or a missing record.'],
    ];

    public function build(Dealer $dealer, string $from, string $to, ?int $userId): array
    {
        $timezone = config('h2o.display_timezone', 'Europe/Dublin');
        $start = CarbonImmutable::parse($from, $timezone)->startOfDay()->utc()->toDateTimeString();
        $end = CarbonImmutable::parse($to, $timezone)->addDay()->startOfDay()->utc()->toDateTimeString();
        $users = User::query()->where('dealer_id', $dealer->id)->orderBy('name')
            ->get(['id', 'name', 'email', 'status']);
        $names = $users->groupBy(fn (User $user): string => mb_strtolower(trim($user->name)));
        $rows = $users->mapWithKeys(fn (User $user): array => [$user->id => [
            'id' => $user->id, 'name' => $user->name, 'email' => $user->email,
            'status' => $user->status, 'counts' => array_fill_keys(array_keys(self::METRICS), 0),
        ]])->all();
        $rows[0] = ['id' => 0, 'name' => 'Unattributed / system', 'email' => null, 'status' => null,
            'counts' => array_fill_keys(array_keys(self::METRICS), 0)];

        $add = function (string $metric, Collection $groups) use (&$rows, $names): void {
            foreach ($groups as $group) {
                $id = $this->resolveActor($group->actor_id, $group->actor_name, $rows, $names);
                $rows[$id]['counts'][$metric] += (int) $group->aggregate;
            }
        };

        foreach ([
            'vehicles' => ['vehicles', 'created_date', null, 'added_by'],
            'job_cards' => ['job_cards', 'created_date', null, 'created_by'],
            'parts' => ['parts', 'created_at', null, null],
            'costs' => ['costs', 'created_at', null, null],
            'applied_costs' => ['applied_costs', 'date_applied', 'created_by_user_id', 'applied_by'],
            'contacts' => ['contacts', 'created_date', null, null],
            'leads' => ['leads', 'created_date', null, null],
            'quotes' => ['quotes', 'created_at', 'created_by_user_id', null],
        ] as $metric => [$table, $date, $actorId, $actorName]) {
            $query = DB::table($table.' as r')->where('r.dealer_id', $dealer->id)
                ->leftJoin('dealer_record_creators as c', function ($join) use ($metric, $dealer): void {
                    $join->on('c.record_id', '=', 'r.id')->where('c.module', $metric)->where('c.dealer_id', $dealer->id);
                });
            $dateExpression = $date ? 'COALESCE(c.created_at, r.'.$date.')' : 'c.created_at';
            $idExpression = $actorId ? 'COALESCE(c.user_id, r.'.$actorId.')' : 'c.user_id';
            $add($metric, $this->grouped($query, $dateExpression, $start, $end,
                $idExpression, $actorName ? 'r.'.$actorName : 'NULL'));
        }

        $sales = DB::table('sales as r')->where('r.dealer_id', $dealer->id)->where('r.status', 'sold')
            ->leftJoin('sales_extras as e', 'e.id', '=', 'r.id')
            ->leftJoin('financial_documents as f', function ($join) use ($dealer): void {
                $join->on('f.id', '=', 'r.financial_document_id')->where('f.dealer_id', $dealer->id);
            });
        $add('vehicle_invoices', $this->grouped($sales, 'r.date', $start, $end, 'f.posted_by_user_id', 'e.recorded_by'));

        foreach (['part_sales' => 'parts_sales', 'part_purchases' => 'parts_purchases'] as $metric => $table) {
            $query = DB::table($table.' as r')->where('r.dealer_id', $dealer->id)->where('r.status', 'posted')
                ->where($metric === 'part_sales' ? 'r.document_type' : 'r.type', 'invoice');
            $add($metric, $this->grouped($query, 'r.document_date', $from, CarbonImmutable::parse($to)->addDay()->toDateString(),
                'r.posted_by_user_id', 'r.added_by'));
        }

        $errors = DB::table('error_logs as r')->where('r.dealer_id', $dealer->id);
        foreach (['validation_errors' => [422, 422], 'system_errors' => [500, 599], 'request_errors' => [400, 499]] as $metric => [$min, $max]) {
            $query = (clone $errors)->whereBetween('r.code', [$min, $max]);
            if ($metric === 'request_errors') {
                $query->where('r.code', '!=', 422);
            }
            $add($metric, $this->grouped($query, 'r.date', $start, $end, 'r.user_id', 'r.user_name'));
        }

        $visibleRows = collect($rows)->when($userId !== null, fn (Collection $items): Collection => $items->filter(fn (array $row): bool => $row['id'] === $userId));
        $totals = collect(array_keys(self::METRICS))->mapWithKeys(fn (string $metric): array => [$metric => $visibleRows->sum('counts.'.$metric)])->all();
        $recentErrors = (clone $errors)->where('r.date', '>=', $start)->where('r.date', '<', $end)
            ->where('r.code', '>=', 400)->orderByDesc('r.date')->orderByDesc('r.id')
            ->select(['r.id', 'r.date', 'r.code', 'r.user_id', 'r.user_name', 'r.subsection', 'r.uri']);
        if ($userId !== null) {
            // Resolve historical names the same way as the totals, including ambiguous names.
            $identities = (clone $errors)->where('r.date', '>=', $start)->where('r.date', '<', $end)
                ->select('r.user_id', 'r.user_name')->distinct()->get()
                ->filter(fn ($error): bool => $this->resolveActor($error->user_id, $error->user_name, $rows, $names) === $userId);
            $recentErrors->where(function (Builder $query) use ($identities): void {
                $query->whereRaw('1 = 0');
                foreach ($identities as $identity) {
                    $query->orWhere(fn (Builder $match) => $match->where('r.user_id', $identity->user_id)->where('r.user_name', $identity->user_name));
                }
            });
        }

        return [
            'metrics' => collect(self::METRICS)->map(fn (array $metric, string $key): array => ['key' => $key, ...$metric])->values()->all(),
            'users' => $users->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name, 'status' => $user->status])->all(),
            'rows' => $visibleRows->values()->all(), 'totals' => $totals,
            'recent_errors' => $recentErrors->limit(20)->get()->map(function ($error) use ($rows, $names, $timezone): array {
                $actor = $this->resolveActor($error->user_id, $error->user_name, $rows, $names);

                return ['id' => $error->id, 'date' => CarbonImmutable::parse($error->date, 'UTC')->setTimezone($timezone)->format('d/m/Y H:i'),
                    'user' => $rows[$actor]['name'], 'code' => (int) $error->code,
                    'type' => (int) $error->code === 422 ? 'Validation' : ((int) $error->code >= 500 ? 'System' : 'Request'),
                    'screen' => $error->subsection ?: strtok((string) $error->uri, '?')];
            })->all(),
        ];
    }

    private function grouped(Builder $query, string $date, string $start, string $end, string $actorId, string $actorName): Collection
    {
        return $query->whereRaw($date.' >= ?', [$start])->whereRaw($date.' < ?', [$end])
            ->selectRaw($actorId.' as actor_id, '.$actorName.' as actor_name, COUNT(*) as aggregate')
            ->groupByRaw($actorId.', '.$actorName)->get();
    }

    private function resolveActor(mixed $id, ?string $name, array $rows, Collection $names): int
    {
        if ((int) $id > 0) {
            // A known ID always takes precedence; never reassign a foreign/deleted ID by name.
            return isset($rows[(int) $id]) ? (int) $id : 0;
        }
        $name = trim((string) $name);
        if (ctype_digit($name)) {
            return isset($rows[(int) $name]) ? (int) $name : 0;
        }
        $matches = $names->get(mb_strtolower($name));

        return $matches?->count() === 1 ? (int) $matches->first()->id : 0;
    }
}
