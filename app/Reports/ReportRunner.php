<?php

namespace App\Reports;

use App\Analytics\DateRange;
use App\Models\Report;
use App\Sales\Financials\MoneyBreakdown;
use App\Vehicles\VehicleWorkshopCosts;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Illuminate\Validation\ValidationException;
use PDO;

final class ReportRunner
{
    public function __construct(
        private readonly ReportCatalog $catalog,
        private readonly SpecialReportData $special,
        private readonly ReportSummary $summaries,
    ) {}

    /** @return array<string, mixed> */
    public function run(Report $report, int $page = 1, int $perPage = 50, ?string $from = null, ?string $to = null, ?string $sort = null): array
    {
        if ($sort !== null) {
            $report->setAttribute('_sort', $sort);
        }
        $section = ReportSection::from($report->section);
        $rules = new ReportRules($report);
        [$columns, $unmappedFields] = $this->selectedFields($report, $section);
        $range = $this->dateRange($rules, $section, $from, $to);
        [$query, $unmappedRules] = $this->reportQuery($section, $report, $range, $rules, $from, $to);
        $summary = $this->summary($query, $section, (int) $report->dealer_id, $range, $rules);
        $calculatedSort = $this->calculatedSort($report, $section);
        if ($calculatedSort) {
            $total = (clone $query)->reorder()->count();
            if ($total > 5000) {
                throw ValidationException::withMessages(['sort' => 'Sorting calculated columns on screen is limited to 5,000 rows. Use the CSV export or narrow the date range.']);
            }
            [$field, $direction] = $calculatedSort;
            $rows = $this->exportRows($report, $section, $range, $rules, $columns, false, 5000, $from, $to);
            $items = ReportRowSort::rows($rows, $field, $direction)->skip(($page - 1) * $perPage)->take($perPage)->collect();
            $paginator = new LengthAwarePaginator($items, $total, $perPage, $page, ['path' => request()->url(), 'query' => request()->query()]);
        } else {
            $paginator = $query->paginate($perPage, ['*'], 'page', $page)->withQueryString();
            $paginator->setCollection(in_array($section, [ReportSection::Attendance, ReportSection::Tax], true)
                ? $this->selectValues($paginator->getCollection()->map(fn (object $row): array => (array) $row), $columns)
                : $this->transform($paginator->getCollection(), $columns, $section, (int) $report->dealer_id));
        }

        return [
            'columns' => array_map(fn (array $field): array => $this->publicField($field), $columns),
            'rows' => $paginator,
            'range' => $range->data(),
            'unmapped_fields' => $unmappedFields,
            'unmapped_rules' => $unmappedRules,
            'summary' => $summary,
        ];
    }

    /** Rows are read and transformed in bounded batches, only when iterated. */
    public function export(Report $report, ?string $from = null, ?string $to = null, bool $includeAllValues = false, int $maxRows = 100000, ?int $maxCells = null, ?DateRange $fixedRange = null, ?string $sort = null): array
    {
        if ($sort !== null) {
            $report->setAttribute('_sort', $sort);
        }
        $section = ReportSection::from($report->section);
        $rules = new ReportRules($report);
        [$columns, $unmappedFields] = $this->selectedFields($report, $section);
        $range = $fixedRange ?? $this->dateRange($rules, $section, $from, $to);
        [$query, $unmappedRules] = $this->reportQuery($section, $report, $range, $rules, $from, $to);
        $maxRows = max(1, min(100000, $maxRows));
        if ($maxCells !== null) {
            $maxRows = min($maxRows, max(1, intdiv($maxCells, max(1, count($columns)))));
        }
        $total = (clone $query)->reorder()->count();
        $summary = $this->summary($query, $section, (int) $report->dealer_id, $range, $rules);
        $rows = $this->exportRows($report, $section, $range, $rules, $columns, $includeAllValues, $maxRows, $from, $to);
        if ($calculatedSort = $this->calculatedSort($report, $section)) {
            [$field, $direction] = $calculatedSort;
            $rows = ReportRowSort::rows($rows, $field, $direction);
        }

        return [
            'columns' => array_map(fn (array $field): array => $this->publicField($field), $columns),
            'rows' => $rows,
            'range' => $range->data(),
            'unmapped_fields' => $unmappedFields,
            'unmapped_rules' => $unmappedRules,
            'truncated' => $total > $maxRows,
            'total' => $total,
            'row_limit' => $maxRows,
            'summary' => $summary,
        ];
    }

    public function rangeFor(Report $report, ?string $from, ?string $to): DateRange
    {
        return $this->dateRange(new ReportRules($report), ReportSection::from($report->section), $from, $to);
    }

    private function reportQuery(ReportSection $section, Report $report, DateRange $range, ReportRules $rules, ?string $from, ?string $to): array
    {
        if ($section === ReportSection::Attendance) {
            return [$this->special->attendance((int) $report->dealer_id, $range, $rules), []];
        }
        if ($section === ReportSection::Tax) {
            return [$this->special->tax((int) $report->dealer_id, $range, $rules), []];
        }
        $query = $this->query($section, $report, $range);
        $unmappedRules = $this->applyRules($query, $report, $section);
        $this->applyOverrideRange($query, $section, $from, $to);
        $selectedSort = $report->getAttribute('_sort');
        if ($selectedSort) {
            [$key, $direction] = array_pad(explode(':', $selectedSort), 2, '');
            $field = $this->catalog->resolve($section, (int) $report->dealer_id, $key);
            $selected = collect($report->fields ?? [])->contains(fn ($name) => ($this->catalog->resolve($section, (int) $report->dealer_id, $name)['key'] ?? null) === $key);
            if (! $field || ! in_array($direction, ['asc', 'desc'], true) || ! $selected) {
                throw ValidationException::withMessages(['sort' => 'Choose a sortable report column.']);
            }
            if ($field['filter']) {
                $expression = $field['key'] === 'vehicle_type_id' ? 'vt.name' : $field['filter'];
                $query->selectRaw("({$expression}) as _sort_value");
            }
        }
        $this->sort($query, $section);

        $query = $this->uniqueContacts($query, $section);
        if ($selectedSort && $field['filter']) {
            $query->reorder()->orderByRaw('CASE WHEN _sort_value IS NULL THEN 1 ELSE 0 END')->orderBy('_sort_value', $direction)->orderBy('record_id');
        }

        return [$query, $unmappedRules];
    }

    private function exportRows(Report $report, ReportSection $section, DateRange $range, ReportRules $rules, array $columns, bool $allValues, int $limit, ?string $from, ?string $to): LazyCollection
    {
        return LazyCollection::make(function () use ($report, $section, $range, $rules, $columns, $allValues, $limit, $from, $to): \Generator {
            $connection = DB::connection();
            $name = null;
            $cursor = null;
            try {
                if ($connection->getDriverName() === 'mysql') {
                    // A separate connection lets financial lookups run while this unbuffered SELECT is open.
                    $name = 'report-export-'.bin2hex(random_bytes(8));
                    $config = $connection->getConfig();
                    $config['name'] = $name;
                    $config['options'][PDO::MYSQL_ATTR_USE_BUFFERED_QUERY] = false;
                    DB::connectUsing($name, $config);
                }
                [$query] = DB::usingConnection($name ?? DB::getDefaultConnection(), fn () => $this->reportQuery($section, $report, $range, $rules, $from, $to));
                $cursor = $query->limit($limit)->cursor();
                $batch = [];
                foreach ($cursor as $row) {
                    $batch[] = $row;
                    if (count($batch) === 200) {
                        yield from $this->exportBatch(collect($batch), $columns, $section, (int) $report->dealer_id, $allValues);
                        $batch = [];
                    }
                }
                if ($batch !== []) {
                    yield from $this->exportBatch(collect($batch), $columns, $section, (int) $report->dealer_id, $allValues);
                }
            } finally {
                unset($cursor);
                if ($name !== null) {
                    DB::purge($name);
                }
            }
        })->values();
    }

    private function exportBatch(Collection $rows, array $columns, ReportSection $section, int $dealerId, bool $allValues): Collection
    {
        return in_array($section, [ReportSection::Attendance, ReportSection::Tax], true)
            ? $this->selectValues($rows->map(fn (object $row): array => (array) $row), $columns)
            : $this->transform($rows, $columns, $section, $dealerId, $allValues);
    }

    private function uniqueContacts(Builder $query, ReportSection $section): Builder
    {
        if ($section !== ReportSection::SalesDatabase) {
            return $query;
        }
        $ranked = (clone $query)->reorder()->selectRaw('ROW_NUMBER() OVER (PARTITION BY c.id ORDER BY s.date DESC, s.id DESC) AS _contact_rank');

        return DB::query()->fromSub($ranked, 'selected_contacts')->where('_contact_rank', 1)
            ->orderByDesc('sale_date')->orderByDesc('sale_id');
    }

    private function summary(Builder $query, ReportSection $section, int $dealerId, DateRange $range, ReportRules $rules): array
    {
        $rows = $section === ReportSection::Stock
            ? DB::query()->fromSub((clone $query)->reorder(), 'stock_summary')
                ->select(['vehicle_id', 'vehicle_type_id', 'purchase_gross', 'purchase_vat', 'date_purchased', '_sold_date', '_historical_as_of'])
                ->orderBy('vehicle_id')->lazy(200)->chunk(200)->flatMap(
                    fn ($batch) => $this->transform(collect($batch->all()), [], $section, $dealerId, true),
                )
            : $query;

        return $this->summaries->build($section, $dealerId, $rows, $range, $rules);
    }

    private function query(ReportSection $section, Report $report, DateRange $range): Builder
    {
        $dealerId = (int) $report->dealer_id;
        $rules = new ReportRules($report);

        return match ($section) {
            ReportSection::SoldVehicles => $this->soldVehiclesQuery($dealerId),
            ReportSection::Stock => $this->stockQuery($dealerId, $rules),
            ReportSection::StockNumber => $this->stockNumberQuery($dealerId, $range, $rules),
            ReportSection::JobCards => $this->jobCardsQuery($dealerId, $rules),
            ReportSection::Parts => $this->partsQuery($dealerId, $range, $rules),
            ReportSection::Contacts => $this->contactsQuery($dealerId),
            ReportSection::SalesDatabase => $this->salesDatabaseQuery($dealerId, $range),
            ReportSection::AfterSalesDatabase => $this->afterSalesDatabaseQuery($dealerId, $range, $rules),
            default => throw new \LogicException("{$section->value} uses a specialised report provider."),
        };
    }

    private function soldVehiclesQuery(int $dealerId): Builder
    {
        return DB::table('sales as s')->join('vehicles as v', 'v.id', '=', 's.vehicle_id')
            ->leftJoin('vehicle_extras as ve', 've.id', '=', 'v.id')
            ->leftJoin('sales_extras as se', 'se.id', '=', 's.id')
            ->leftJoin('sale_financials as sf', 'sf.sale_id', '=', 's.id')
            ->leftJoin('users as u', 'u.id', '=', 's.salesperson_id')
            ->leftJoin('contacts as customer', 'customer.id', '=', 's.customer_id')
            ->leftJoin('vehicle_types as vt', fn ($join) => $join->on('vt.id', '=', 'v.type_id')->where('vt.dealer_id', $dealerId))
            ->leftJoin('categories as cat', 'cat.id', '=', 'v.category_id')
            ->leftJoin('payment_partners as pp', 'pp.id', '=', 's.payment_partner_id')
            ->leftJoin('vehicles as trade_vehicle', 'trade_vehicle.id', '=', 'se.trade_vehicle_id')
            ->leftJoin('vat_types as purchase_vat', 'purchase_vat.id', '=', 'v.vat_type_id')
            ->leftJoin('vat_types as sale_vat', function ($join): void {
                $join->on('sale_vat.id', '=', DB::raw('COALESCE(sf.vat_type_id, se.vat_type_id)'));
            })
            ->where('s.dealer_id', $dealerId)->whereIn('s.status', ['sold', 'credited'])
            ->select([
                's.id as record_id', 's.id as sale_id', 's.date as sale_date', 's.status as sale_status',
                's.expected_date as delivery_date', DB::raw('COALESCE(u.name, s.salesperson_name) salesperson'),
                's.customer_name as customer', 'customer.first_name as customer_first_name',
                'customer.last_name as customer_last_name', 'customer.email as customer_email',
                'customer.mobile as customer_mobile', 'customer.address as _customer_address',
                'v.id as vehicle_id', 'v.stock_number', 'v.registration', 'v.chassis', 'v.reg_book', 'v.make_name as make',
                'v.model_name as model', 'v.trim as derivative', 'v.type_id as vehicle_type_id', 'vt.name as vehicle_type',
                'v.status as vehicle_status', 'v.sticker_price', 'v.ready_for_sale',
                'cat.name as stock_list', 've.year as vehicle_year', 've.first_reg as first_registration_date',
                've.fuel as fuel_type', 've.engine as engine_cc', 've.emissions', 've.body as body_type',
                've.transmission', 've.colour', 've.odometer', 've.nct_expiry', 've.last_check', 've.imported',
                've.key_location_text as key_location',
                'v.date_bought as date_purchased', 'v.supplier_name as supplier', 'v.supplier_reference', 'purchase_vat.name as purchase_vat_type',
                DB::raw('COALESCE(sf.purchase_net, v.purchase_price - v.vat) purchase_net'),
                DB::raw('COALESCE(sf.purchase_vat, v.vat) purchase_vat'),
                DB::raw('COALESCE(sf.purchase_gross, v.purchase_price) purchase_gross'),
                DB::raw('COALESCE(sf.warranty_cost_net, 0) warranty_cost_net'),
                DB::raw('COALESCE(sf.administration_cost_net, 0) administration_cost_net'),
                DB::raw('COALESCE(sf.reconditioning_cost_net, 0) reconditioning_cost_net'),
                DB::raw('COALESCE(sf.aftersales_cost_net, 0) aftersales_cost_net'),
                DB::raw('COALESCE(sf.parts_cost_net, s.parts) parts_cost_net'),
                DB::raw('COALESCE(sf.parts_cost_gross, s.parts + s.parts_vat) parts_cost_gross'),
                DB::raw('COALESCE(sf.taxes_and_charges_net, 0) taxes_and_charges_net'),
                DB::raw('COALESCE(sf.taxes_and_charges_gross, 0) taxes_and_charges_gross'),
                DB::raw('COALESCE(sf.other_cost_net, 0) other_cost_net'),
                DB::raw('COALESCE(sf.total_cost_net, s.costs + s.parts) total_cost_net'),
                DB::raw('COALESCE(sf.total_cost_vat, s.costs_vat + s.parts_vat) total_cost_vat'),
                DB::raw('COALESCE(sf.total_cost_gross, s.costs + s.parts + s.costs_vat + s.parts_vat) total_cost_gross'),
                DB::raw('COALESCE(sf.sale_charges_net, 0) sale_charges_net'),
                DB::raw('COALESCE(sf.sale_charges_vat, 0) sale_charges_vat'),
                DB::raw('COALESCE(sf.sale_charges_gross, 0) sale_charges_gross'),
                DB::raw('COALESCE(sf.invoice_net, s.net_invoice) invoice_net'),
                DB::raw('COALESCE(sf.invoice_vat, s.vat) invoice_vat'),
                DB::raw('COALESCE(sf.invoice_gross, s.net_invoice + s.vat, s.retail_price) invoice_gross'),
                'se.warranty_expiry', 'se.company as company_location',
                DB::raw('COALESCE(sf.vat_scheme, se.vat_scheme) vat_scheme'),
                DB::raw('COALESCE(sf.sale_vat_rate, sale_vat.rate) sale_vat_rate'),
                'sale_vat.name as sale_vat_type', 'sf.margin_vat_rate',
                'sf.vehicle_output_vat as accounting_vat_payable',
                DB::raw('COALESCE(sf.accounting_gross_profit, s.gross_profit) accounting_gross_profit'),
                DB::raw('COALESCE(sf.accounting_net_profit, s.gross_net_profit) accounting_net_profit'),
                DB::raw('COALESCE(sf.actual_net_profit, s.net_profit) actual_net_profit'),
                DB::raw('COALESCE(sf.finance_subsidy, s.finance_subsidy) finance_subsidy'),
                DB::raw('COALESCE(sf.profit_including_finance_subsidy, s.net_profit + s.finance_subsidy) profit_including_finance_subsidy'),
                's.days as days_in_stock', 's.discount',
                'pp.name as payment_method', 's.xero_id', 'se.custom_fields as _custom',
                's.finance_details as _finance_details', 'se.invoiced_method as _legacy_finance_details',
                'se.deposit_payments as _deposit_payments', 've.import_data as _import_data',
                'trade_vehicle.purchase_price as _trade_in_value', 'trade_vehicle.registration as trade_in',
                'trade_vehicle.make_name as trade_in_make', 'trade_vehicle.model_name as trade_in_model',
                'trade_vehicle.registration as trade_in_registration',
                'trade_vehicle.purchase_price as trade_in_purchase_price',
                'trade_vehicle.stock_number as trade_in_stock_number',
            ]);
    }

    private function stockQuery(int $dealerId, ReportRules $rules): Builder
    {
        $historical = $rules->has('Current Stock Date');
        $asOf = $historical
            ? $rules->dateRange('Current Stock Date', fallback: DateRange::make())->to->toDateString()
            : null;
        $soldDates = DB::table('sales')->where('dealer_id', $dealerId)
            ->whereIn('status', ['sold', 'credited'])
            ->selectRaw('vehicle_id, MIN(date) sold_date')->groupBy('vehicle_id');
        $pendingSales = DB::table('sales')->where('dealer_id', $dealerId)
            ->whereIn('status', ['booked', 'awaiting invoice', 'awaiting approval'])
            ->selectRaw('vehicle_id, MAX(id) pending_sale_id')->groupBy('vehicle_id');

        $query = DB::table('vehicles as v')->leftJoin('vehicle_extras as ve', 've.id', '=', 'v.id')
            ->leftJoin('vehicle_types as vt', fn ($join) => $join->on('vt.id', '=', 'v.type_id')->where('vt.dealer_id', $dealerId))
            ->leftJoin('categories as cat', 'cat.id', '=', 'v.category_id')
            ->leftJoin('users as u', 'u.id', '=', 'v.salesperson_id')
            ->leftJoin('vat_types as purchase_vat', 'purchase_vat.id', '=', 'v.vat_type_id')
            ->leftJoinSub($soldDates, 'sold_dates', 'sold_dates.vehicle_id', '=', 'v.id')
            ->leftJoinSub($pendingSales, 'pending_sales', 'pending_sales.vehicle_id', '=', 'v.id')
            ->leftJoin('sales as pending_sale', 'pending_sale.id', '=', 'pending_sales.pending_sale_id')
            ->leftJoin('payment_partners as pending_payment', 'pending_payment.id', '=', 'pending_sale.payment_partner_id')
            ->where('v.dealer_id', $dealerId)->where('v.status', '!=', 'deleted');

        $requestedStatuses = collect($rules->values('Vehicle Status'))->flatten()->map(
            fn (mixed $status): string => $this->vehicleStatusValue((string) $status),
        )->filter()->unique()->values();

        if ($historical && $asOf) {
            $query->whereDate('v.date_bought', '<=', $asOf)
                ->where(fn (Builder $query) => $query->whereNull('sold_dates.sold_date')->orWhereDate('sold_dates.sold_date', '>', $asOf));
            if ($requestedStatuses->isNotEmpty() && ! $requestedStatuses->intersect(['stock', 'awaiting invoice', 'awaiting approval'])->count()) {
                $query->whereRaw('1 = 0');
            }
        } else {
            $query->whereIn('v.status', $requestedStatuses->isNotEmpty()
                ? $requestedStatuses->all()
                : ['stock', 'awaiting invoice', 'awaiting approval']);
        }

        $query->select([
            'v.id as record_id', 'v.id as vehicle_id', 'v.stock_number', 'v.registration', 'v.chassis', 'v.reg_book',
            'v.make_name as make', 'v.model_name as model', 'v.trim as derivative',
            $historical ? DB::raw("'stock' as vehicle_status") : 'v.status as vehicle_status',
            'v.type_id as vehicle_type_id', 'vt.name as vehicle_type', 'cat.name as stock_list',
            'v.date_bought as date_purchased', 've.first_reg as first_registration_date', 've.year as vehicle_year',
            've.colour', 've.fuel as fuel_type', 've.engine as engine_cc', 've.emissions', 've.body as body_type',
            've.transmission', 've.odometer', 've.odometer_type as odometer_unit', 've.nct_expiry', 've.trade_in',
            'v.supplier_name as supplier', 'v.supplier_reference', 'v.vat as purchase_vat', 'purchase_vat.name as purchase_vat_type',
            'v.total_cost as total_cost_net', 'v.total_cost_inc_vat as total_cost_gross',
            'u.name as salesperson', 'pending_sale.customer_name as potential_customer',
            'pending_sale.expected_date as delivery_date', 'pending_payment.name as payment_method', 'v.ready_for_sale',
            've.advertise as advertised', 've.price_check as price_checker', 've.last_check', 've.stocking_balance',
            've.key_location_text as key_location', 've.imported', 'v.xero_id', 've.custom as _custom',
            've.import_data as _import_data', 'sold_dates.sold_date as _sold_date',
            DB::raw($asOf ? DB::getPdo()->quote($asOf).' as _historical_as_of' : 'NULL as _historical_as_of'),
        ]);

        if ($historical && $asOf) {
            $end = $asOf.' 23:59:59';
            $query->selectRaw("COALESCE((SELECT NULLIF(vl.old_data, '') FROM vehicle_logs vl
                WHERE vl.vehicle_id = v.id AND vl.field = 'vehiclePurchasePrice' AND vl.date > ?
                ORDER BY vl.date ASC, vl.id ASC LIMIT 1), v.purchase_price) purchase_gross", [$end]);
            $query->selectRaw("COALESCE((SELECT NULLIF(vl.old_data, '') FROM vehicle_logs vl
                WHERE vl.vehicle_id = v.id AND vl.field = 'vehicleStickerPrice' AND vl.date > ?
                ORDER BY vl.date ASC, vl.id ASC LIMIT 1), v.sticker_price) sticker_price", [$end]);
        } else {
            $query->addSelect(['v.purchase_price as purchase_gross', 'v.sticker_price']);
        }

        $query->selectRaw("COALESCE((SELECT NULLIF(vl.old_data, '') FROM vehicle_logs vl
            WHERE vl.vehicle_id = v.id AND vl.field = 'vehicleDateBought'
            ORDER BY vl.date ASC, vl.id ASC LIMIT 1), v.date_bought) original_purchase_date");

        return $query;
    }

    private function stockNumberQuery(int $dealerId, DateRange $range, ReportRules $rules): Builder
    {
        $latestSales = DB::table('sales')->where('dealer_id', $dealerId)
            ->whereIn('status', ['sold', 'credited', 'booked', 'awaiting invoice', 'awaiting approval'])
            ->selectRaw('vehicle_id, MAX(id) latest_sale_id')->groupBy('vehicle_id');
        $query = DB::table('vehicles as v')
            ->leftJoin('vehicle_extras as ve', 've.id', '=', 'v.id')
            ->leftJoin('vehicle_types as vt', fn ($join) => $join->on('vt.id', '=', 'v.type_id')->where('vt.dealer_id', $dealerId))
            ->leftJoin('vat_types as purchase_vat', 'purchase_vat.id', '=', 'v.vat_type_id')
            ->leftJoinSub($latestSales, 'latest_sales', 'latest_sales.vehicle_id', '=', 'v.id')
            ->leftJoin('sales as s', 's.id', '=', 'latest_sales.latest_sale_id')
            ->leftJoin('sales_extras as se', 'se.id', '=', 's.id')
            ->leftJoin('sale_financials as sf', 'sf.sale_id', '=', 's.id')
            ->leftJoin('vat_types as sale_vat', function ($join): void {
                $join->on('sale_vat.id', '=', DB::raw('COALESCE(sf.vat_type_id, se.vat_type_id)'));
            })
            ->leftJoin('users as salesperson', 'salesperson.id', '=', 's.salesperson_id')
            ->where('v.dealer_id', $dealerId)->where('v.status', '!=', 'deleted')
            ->whereIn('v.status', ['stock', 'booked', 'awaiting invoice', 'awaiting approval', 'sold', 'credited'])
            ->where('v.date_bought', '<=', $range->endUtc())
            ->where(function (Builder $query) use ($range): void {
                $query->whereNull('s.date')->orWhere('s.date', '>=', $range->startUtc())
                    ->orWhereNotIn('s.status', ['sold', 'credited']);
            });

        $effectiveStatus = "CASE WHEN s.date <= '".$range->endUtc()->format('Y-m-d H:i:s')."' THEN s.status WHEN v.status IN ('sold', 'credited') THEN 'stock' ELSE v.status END";

        $statuses = collect($rules->values('Vehicle Status'))->flatten()->map(
            fn (mixed $status): string => $this->vehicleStatusValue((string) $status),
        )->filter()->unique()->values()->all();
        if ($statuses !== []) {
            $query->whereIn(DB::raw($effectiveStatus), $statuses);
        }

        return $query->select([
            'v.id as record_id', 'v.id as vehicle_id', 'v.stock_number', 'v.registration', 'v.chassis',
            'v.make_name as make', 'v.model_name as model', 'v.trim as derivative', DB::raw("({$effectiveStatus}) _vehicle_status"), 's.status as _sale_status',
            'v.type_id as vehicle_type_id', 'vt.name as vehicle_type', 've.colour', 've.year as vehicle_year',
            've.imported', 've.last_check', 've.stocking_balance', 've.import_data as _import_data', 'v.date_bought as date_purchased',
            'v.supplier_name as supplier', 'v.supplier_reference', 'purchase_vat.name as purchase_vat_type', 'v.purchase_price as purchase_gross',
            DB::raw('(v.purchase_price - v.vat) purchase_net'),
            DB::raw("CASE WHEN s.date <= '".$range->endUtc()->format('Y-m-d H:i:s')."' THEN s.date ELSE NULL END sale_date"), DB::raw('COALESCE(sf.invoice_net, s.net_invoice) invoice_net'),
            DB::raw('COALESCE(sf.invoice_gross, s.net_invoice + s.vat) invoice_gross'),
            's.customer_name as customer', DB::raw('COALESCE(salesperson.name, s.salesperson_name) salesperson'),
            'sale_vat.name as sale_vat_type', 's.xero_id as xero_invoice_number',
            's.finance_details as _finance_details', 'se.invoiced_method as _legacy_finance_details',
            DB::raw("COALESCE((SELECT NULLIF(vl.old_data, '') FROM vehicle_logs vl
                WHERE vl.vehicle_id = v.id AND vl.field = 'vehicleDateBought'
                ORDER BY vl.date ASC, vl.id ASC LIMIT 1), v.date_bought) original_purchase_date"),
        ]);
    }

    private function jobCardsQuery(int $dealerId, ReportRules $rules): Builder
    {
        $dealerJobs = DB::table('job_cards')->where('dealer_id', $dealerId)->select('id');
        $lineType = 'COALESCE(report_line.legacy_item_type, report_line.item_type)';
        $totals = DB::table('job_cards_lines as report_line')
            ->whereIn('report_line.job_card_id', $dealerJobs)
            ->leftJoin('costs as report_cost', function ($join) use ($lineType): void {
                $join->on('report_cost.id', '=', 'report_line.item_id')
                    ->whereRaw($lineType.' = ?', ['cost']);
            })->selectRaw("report_line.job_card_id,
                SUM(CASE WHEN {$lineType} = 'cost' THEN COALESCE(report_line.net_amount_snapshot, report_line.total, 0) ELSE 0 END) labour_net,
                SUM(CASE WHEN {$lineType} = 'part' THEN COALESCE(report_line.net_amount_snapshot, report_line.total, 0) ELSE 0 END) parts_net,
                SUM(CASE WHEN {$lineType} = 'cost' THEN report_line.qty ELSE 0 END) hours_sold,
                SUM(CASE WHEN report_cost.category_key = 'service_aftersales' THEN report_line.qty ELSE 0 END) aftersales_hours,
                SUM(CASE WHEN report_cost.category_key = 'service_aftersales' THEN COALESCE(report_line.net_amount_snapshot, report_line.total, 0) ELSE 0 END) aftersales_labour,
                SUM(CASE WHEN report_cost.category_key = 'administration' THEN COALESCE(report_line.net_amount_snapshot, report_line.total, 0) ELSE 0 END) administration_net,
                SUM(CASE WHEN report_cost.category_key = 'reconditioning' THEN COALESCE(report_line.net_amount_snapshot, report_line.total, 0) ELSE 0 END) reconditioning_net,
                SUM(CASE WHEN report_cost.category_key = 'warranty' THEN COALESCE(report_line.net_amount_snapshot, report_line.total, 0) ELSE 0 END) warranty_net,
                SUM(CASE WHEN report_cost.category_key = 'taxes_and_charges' THEN COALESCE(report_line.net_amount_snapshot, report_line.total, 0) ELSE 0 END) taxes_and_charges_net,
                SUM(COALESCE(report_line.net_amount_snapshot, report_line.total, 0)) line_net,
                SUM(COALESCE(report_line.vat_amount_snapshot, COALESCE(report_line.total, 0) * COALESCE(report_line.vat, 0) / 100)) line_vat")
            ->groupBy('report_line.job_card_id');
        $sqlite = DB::connection()->getDriverName() === 'sqlite';
        $clocked = DB::table('schedule_time_logs')->whereNotNull('end')
            ->whereIn('job_card_id', $dealerJobs)
            ->selectRaw($sqlite ? 'job_card_id, SUM((julianday(end) - julianday(start)) * 24) hours_clocked' : 'job_card_id, SUM(TIMESTAMPDIFF(SECOND, start, end)) / 3600 hours_clocked')
            ->groupBy('job_card_id');
        $scheduledTechnicians = DB::table('schedules as schedule')
            ->join('users as schedule_user', 'schedule_user.id', '=', 'schedule.user_id')
            ->where('schedule.dealer_id', $dealerId)->where('schedule.status', '!=', 'archived')
            ->selectRaw($sqlite ? 'schedule.job_id, GROUP_CONCAT(DISTINCT schedule_user.name) technician_names, GROUP_CONCAT(DISTINCT schedule.user_id) technician_ids' : "schedule.job_id, GROUP_CONCAT(DISTINCT schedule_user.name ORDER BY schedule_user.name SEPARATOR ', ') technician_names,
                GROUP_CONCAT(DISTINCT schedule.user_id ORDER BY schedule.user_id) technician_ids")
            ->groupBy('schedule.job_id');

        return DB::table('job_cards as j')->leftJoinSub($totals, 'totals', 'totals.job_card_id', '=', 'j.id')
            ->leftJoinSub($clocked, 'clocked', 'clocked.job_card_id', '=', 'j.id')
            ->leftJoinSub($scheduledTechnicians, 'scheduled_techs', 'scheduled_techs.job_id', '=', 'j.id')
            ->leftJoin('job_cards_extras as je', 'je.id', '=', 'j.id')
            ->leftJoin('users as tech', 'tech.id', '=', 'je.technician_id')
            ->leftJoin('users as approved', 'approved.id', '=', 'je.approved_by_id')
            ->leftJoin('users as submitted', 'submitted.id', '=', 'je.send_to_approval_by_id')
            ->leftJoin('job_card_work_categories as wc', 'wc.id', '=', 'j.job_card_work_category_id')
            ->leftJoin('job_card_pipelines as p', 'p.id', '=', 'j.job_card_pipeline_id')
            ->where('j.dealer_id', $dealerId)->where('j.status', '!=', 'archived')->where('j.archived', false)->where('j.total', '>', 0)
            ->when($rules->values('Technician'), function (Builder $query, array $values): void {
                $ids = collect($values)->map(fn (mixed $value): int => (int) $value)->unique()->values();
                $partsOnly = $ids->contains(0);
                $ids = $ids->filter()->all();
                $query->where(function (Builder $query) use ($ids, $partsOnly): void {
                    if ($ids !== []) {
                        $query->whereIn('je.technician_id', $ids)
                            ->orWhereExists(function (Builder $subquery) use ($ids): void {
                                $subquery->selectRaw('1')->from('schedules as technician_schedule')
                                    ->whereColumn('technician_schedule.job_id', 'j.id')
                                    ->whereIn('technician_schedule.user_id', $ids)
                                    ->where('technician_schedule.status', '!=', 'archived');
                            });
                    }
                    if ($partsOnly) {
                        $method = $ids === [] ? 'where' : 'orWhere';
                        $query->{$method}(function (Builder $query): void {
                            $query->where(fn (Builder $query) => $query->whereNull('je.technician_id')->orWhere('je.technician_id', 0))
                                ->whereNotExists(fn (Builder $subquery) => $subquery->selectRaw('1')->from('schedules as parts_schedule')
                                    ->whereColumn('parts_schedule.job_id', 'j.id')->where('parts_schedule.status', '!=', 'archived'));
                        });
                    }
                });
            })
            ->when($rules->values('Closed Pipeline'), function (Builder $query, array $values): void {
                $numeric = collect($values)->filter(fn (mixed $value): bool => is_numeric($value))->map(fn (mixed $value): int => (int) $value)->all();
                $names = collect($values)->reject(fn (mixed $value): bool => is_numeric($value))->map(fn (mixed $value): string => (string) $value)->all();
                $query->where(function (Builder $query) use ($numeric, $names): void {
                    if ($numeric !== []) {
                        $query->whereIn('j.job_card_work_category_id', $numeric);
                    }
                    if ($names !== []) {
                        ($numeric === [] ? $query->whereIn('wc.name', $names) : $query->orWhereIn('wc.name', $names));
                    }
                });
            })
            ->select([
                'j.id as record_id', 'j.number as job_number', 'j.date as job_date', 'j.status as job_status',
                'wc.name as work_category', 'p.name as pipeline',
                DB::raw('COALESCE(scheduled_techs.technician_names, tech.name, je.technician_name) technician'),
                'j.created_by', 'approved.name as approved_by', 'submitted.name as submitted_by',
                'j.priority', 'je.reference',
                'j.contact_name as customer', 'j.contact_email as customer_email', 'j.contact_phone as customer_phone',
                'j.registration', 'j.vehicle_make as make', 'j.vehicle_model as model', 'j.vehicle_trim as derivative',
                'j.vehicle_vin as chassis', 'j.vehicle_engine as engine_cc', 'j.vehicle_fuel as fuel_type',
                'j.date_first_reg as date_first_registered', 'je.odometer', 'je.instructions',
                DB::raw('COALESCE(totals.labour_net, 0) labour_net'),
                DB::raw('COALESCE(totals.parts_net, 0) parts_net'), DB::raw('COALESCE(totals.hours_sold, 0) hours_sold'),
                DB::raw('COALESCE(totals.aftersales_hours, 0) aftersales_hours'), DB::raw('COALESCE(totals.aftersales_labour, 0) aftersales_labour'),
                DB::raw('COALESCE(totals.administration_net, 0) administration_net'),
                DB::raw('COALESCE(totals.reconditioning_net, 0) reconditioning_net'),
                DB::raw('COALESCE(totals.warranty_net, 0) warranty_net'),
                DB::raw('COALESCE(totals.taxes_and_charges_net, 0) taxes_and_charges_net'),
                DB::raw('COALESCE(clocked.hours_clocked, 0) hours_clocked'),
                DB::raw('CASE WHEN COALESCE(clocked.hours_clocked, 0) > 0 THEN COALESCE(totals.hours_sold, 0) / clocked.hours_clocked * 100 ELSE 0 END productivity'),
                DB::raw('COALESCE(j.closure_net_total, totals.line_net, j.total, 0) net_total'),
                DB::raw('COALESCE(j.closure_vat_total, totals.line_vat, 0) vat_total'), 'j.xero_id',
            ]);
    }

    private function partsQuery(int $dealerId, DateRange $range, ReportRules $rules): Builder
    {
        $pipelines = collect($rules->values('Closed Pipeline'))->map(fn (mixed $value): int => (int) $value)->filter()->all();
        $jobLines = DB::table('job_cards as part_job')
            ->join('job_cards_lines as part_line', function ($join): void {
                $join->on('part_line.job_card_id', '=', 'part_job.id')->where('part_line.item_type', '=', 'part');
            })
            ->where('part_job.dealer_id', $dealerId)->where('part_job.status', 'closed')
            ->when($pipelines, fn (Builder $query) => $query->whereIn('part_job.job_card_work_category_id', $pipelines));
        $jobPeriod = (clone $jobLines)->whereBetween(
            DB::raw('COALESCE(part_job.closure_document_date, DATE(part_job.date))'),
            [$range->from->toDateString(), $range->to->toDateString()],
        )
            ->selectRaw('part_line.item_id part_id,
                SUM(CASE WHEN COALESCE(part_job.contact_id, 0) > 0 THEN part_line.qty ELSE 0 END) retail_qty,
                SUM(CASE WHEN COALESCE(part_job.contact_id, 0) > 0 THEN COALESCE(part_line.net_amount_snapshot, part_line.total, 0) ELSE 0 END) retail_value,
                SUM(CASE WHEN COALESCE(part_job.contact_id, 0) = 0 THEN part_line.qty ELSE 0 END) internal_qty,
                SUM(CASE WHEN COALESCE(part_job.contact_id, 0) = 0 THEN COALESCE(part_line.net_amount_snapshot, part_line.total, 0) ELSE 0 END) internal_value')
            ->groupBy('part_line.item_id');
        $jobHistoric = (clone $jobLines)->selectRaw('part_line.item_id part_id,
                SUM(part_line.qty) quantity, SUM(COALESCE(part_line.net_amount_snapshot, part_line.total, 0)) value')
            ->groupBy('part_line.item_id');
        $jobCredits = DB::table('job_card_credit_notes as job_credit')
            ->join('job_card_credit_note_lines as job_credit_line', 'job_credit_line.job_card_credit_note_id', '=', 'job_credit.id')
            ->join('job_cards_lines as credited_line', function ($join): void {
                $join->on('credited_line.id', '=', 'job_credit_line.job_card_line_id')
                    ->where('credited_line.item_type', '=', 'part');
            })
            ->join('job_cards as credited_job', 'credited_job.id', '=', 'job_credit.job_card_id')
            ->where('job_credit.dealer_id', $dealerId);
        $jobCreditPeriod = (clone $jobCredits)
            ->whereBetween('job_credit.document_date', [$range->from->toDateString(), $range->to->toDateString()])
            ->selectRaw('credited_line.item_id part_id,
                SUM(CASE WHEN COALESCE(credited_job.contact_id, 0) > 0 THEN job_credit_line.quantity ELSE 0 END) retail_qty,
                SUM(CASE WHEN COALESCE(credited_job.contact_id, 0) > 0 THEN job_credit_line.net_amount ELSE 0 END) retail_value,
                SUM(CASE WHEN COALESCE(credited_job.contact_id, 0) = 0 THEN job_credit_line.quantity ELSE 0 END) internal_qty,
                SUM(CASE WHEN COALESCE(credited_job.contact_id, 0) = 0 THEN job_credit_line.net_amount ELSE 0 END) internal_value')
            ->groupBy('credited_line.item_id');
        $jobCreditHistoric = (clone $jobCredits)->selectRaw('credited_line.item_id part_id,
                SUM(job_credit_line.quantity) quantity, SUM(job_credit_line.net_amount) value')
            ->groupBy('credited_line.item_id');

        $counterLines = DB::table('parts_sales as counter_sale')
            ->join('parts_sales_lines as counter_line', 'counter_line.part_sale_id', '=', 'counter_sale.id')
            ->where('counter_sale.dealer_id', $dealerId)->where('counter_sale.status', 'posted');
        $counterPeriod = (clone $counterLines)
            ->whereBetween('counter_sale.document_date', [$range->from->toDateString(), $range->to->toDateString()])
            ->selectRaw("counter_line.part_id,
                SUM((CASE WHEN counter_sale.document_type = 'credit_note' THEN -1 ELSE 1 END) * counter_line.quantity) quantity,
                SUM((CASE WHEN counter_sale.document_type = 'credit_note' THEN -1 ELSE 1 END) * counter_line.net_amount) value")
            ->groupBy('counter_line.part_id');
        $counterHistoric = (clone $counterLines)->selectRaw("counter_line.part_id,
                SUM((CASE WHEN counter_sale.document_type = 'credit_note' THEN -1 ELSE 1 END) * counter_line.quantity) quantity,
                SUM((CASE WHEN counter_sale.document_type = 'credit_note' THEN -1 ELSE 1 END) * counter_line.net_amount) value")
            ->groupBy('counter_line.part_id');

        $purchases = DB::table('parts_purchases as purchase')
            ->join('parts_purchases_lines as purchase_line', 'purchase_line.purchase_id', '=', 'purchase.id')
            ->where('purchase.dealer_id', $dealerId)->where('purchase.status', 'posted')
            ->selectRaw("purchase_line.part_id,
                SUM((CASE WHEN purchase.type = 'credit_note' THEN -1 ELSE 1 END) * ABS(purchase_line.qty)) quantity,
                SUM((CASE WHEN purchase.type = 'credit_note' THEN -1 ELSE 1 END) * ABS(purchase_line.net_amount)) value")
            ->groupBy('purchase_line.part_id');
        $bookings = DB::table('job_cards_lines as booked_line')
            ->join('job_cards as booked_job', 'booked_job.id', '=', 'booked_line.job_card_id')
            ->where('booked_job.dealer_id', $dealerId)->where('booked_line.item_type', 'part')
            ->selectRaw("booked_line.item_id part_id,
                SUM(CASE WHEN booked_job.status IN ('active', 'awaiting approval') THEN booked_line.qty ELSE 0 END) booked_stock,
                SUM(CASE WHEN booked_job.status = 'closed' THEN booked_line.qty ELSE 0 END) booked_history")
            ->groupBy('booked_line.item_id');

        $modes = collect($rules->values(['Status parts', 'parts_mode']))->map(fn (mixed $value): string => strtolower(trim((string) $value)));
        $currentStockOnly = $modes->contains('current stock');
        $retail = ! $currentStockOnly && ($modes->isEmpty() || $modes->contains('job card sold parts - retail'));
        $internal = ! $currentStockOnly && ($modes->isEmpty() || $modes->contains('job card sold parts - internal'));
        $counter = ! $currentStockOnly && ($modes->isEmpty() || $modes->contains('counter parts'));
        $quantityParts = array_filter([
            $retail ? '(COALESCE(job_period.retail_qty, 0) - COALESCE(job_credit_period.retail_qty, 0))' : null,
            $internal ? '(COALESCE(job_period.internal_qty, 0) - COALESCE(job_credit_period.internal_qty, 0))' : null,
            $counter ? 'COALESCE(counter_period.quantity, 0)' : null,
        ]);
        $valueParts = array_filter([
            $retail ? '(COALESCE(job_period.retail_value, 0) - COALESCE(job_credit_period.retail_value, 0))' : null,
            $internal ? '(COALESCE(job_period.internal_value, 0) - COALESCE(job_credit_period.internal_value, 0))' : null,
            $counter ? 'COALESCE(counter_period.value, 0)' : null,
        ]);
        $quantitySql = $quantityParts ? implode(' + ', $quantityParts) : '0';
        $valueSql = $valueParts ? implode(' + ', $valueParts) : '0';

        $query = DB::table('parts as p')->leftJoin('parts_extras as pe', 'pe.id', '=', 'p.id')
            ->leftJoin('contacts as supplier', 'supplier.id', '=', 'p.last_supplier_id')
            ->leftJoinSub($jobPeriod, 'job_period', 'job_period.part_id', '=', 'p.id')
            ->leftJoinSub($jobHistoric, 'job_historic', 'job_historic.part_id', '=', 'p.id')
            ->leftJoinSub($jobCreditPeriod, 'job_credit_period', 'job_credit_period.part_id', '=', 'p.id')
            ->leftJoinSub($jobCreditHistoric, 'job_credit_historic', 'job_credit_historic.part_id', '=', 'p.id')
            ->leftJoinSub($counterPeriod, 'counter_period', 'counter_period.part_id', '=', 'p.id')
            ->leftJoinSub($counterHistoric, 'counter_historic', 'counter_historic.part_id', '=', 'p.id')
            ->leftJoinSub($purchases, 'purchase_historic', 'purchase_historic.part_id', '=', 'p.id')
            ->leftJoinSub($bookings, 'bookings', 'bookings.part_id', '=', 'p.id')
            ->where('p.dealer_id', $dealerId)->where('p.status', '!=', 'deleted');

        if ($currentStockOnly) {
            $query->where('p.stock', '>', 0);
        } elseif ($modes->isNotEmpty()) {
            $query->whereRaw("({$quantitySql}) <> 0");
        }

        return $query->select([
            'p.id as record_id', 'p.id as part_id', 'p.code', 'p.name', 'p.status', 'p.stock', 'pe.replacement_code',
            'pe.bin_number', 'pe.cost_price', 'pe.price as service_price', 'pe.retail_price',
            'pe.service_vat', 'pe.retail_vat', 'pe.xero_p_code as xero_purchase_code',
            'pe.xero_s_code as xero_job_card_code', 'pe.xero_c_code as xero_counter_code',
            'p.last_sold as last_sale', 'p.last_bought as last_purchase',
            'supplier.name as _supplier_company', 'supplier.first_name as _supplier_first_name',
            'supplier.last_name as _supplier_last_name', 'pe.custom as _custom',
            DB::raw("({$quantitySql}) total_sold_quantity"), DB::raw("({$valueSql}) total_sold_value"),
            DB::raw(($retail ? '(COALESCE(job_period.retail_value, 0) - COALESCE(job_credit_period.retail_value, 0))' : '0').' retail_sold_value'),
            DB::raw(($internal ? '(COALESCE(job_period.internal_value, 0) - COALESCE(job_credit_period.internal_value, 0))' : '0').' internal_sold_value'),
            DB::raw(($counter ? 'COALESCE(counter_period.value, 0)' : '0').' counter_sold_value'),
            DB::raw(($retail ? '(COALESCE(job_period.retail_qty, 0) - COALESCE(job_credit_period.retail_qty, 0))' : '0').' retail_sold_quantity'),
            DB::raw(($internal ? '(COALESCE(job_period.internal_qty, 0) - COALESCE(job_credit_period.internal_qty, 0))' : '0').' internal_sold_quantity'),
            DB::raw(($counter ? 'COALESCE(counter_period.quantity, 0)' : '0').' counter_sold_quantity'),
            DB::raw('(COALESCE(job_historic.quantity, 0) - COALESCE(job_credit_historic.quantity, 0) + COALESCE(counter_historic.quantity, 0)) historic_sold_quantity'),
            DB::raw('(COALESCE(job_historic.value, 0) - COALESCE(job_credit_historic.value, 0) + COALESCE(counter_historic.value, 0)) historic_sold_value'),
            DB::raw('COALESCE(purchase_historic.quantity, 0) historic_purchase_quantity'),
            DB::raw('COALESCE(purchase_historic.value, 0) historic_purchase_value'),
            DB::raw('COALESCE(bookings.booked_stock, 0) booked_stock'),
            DB::raw('COALESCE(bookings.booked_history, 0) booked_history'),
        ]);
    }

    private function contactsQuery(int $dealerId): Builder
    {
        $service = DB::table('job_cards')->where('dealer_id', $dealerId)->where('status', 'closed')->where('archived', false)
            ->selectRaw('contact_id, MAX(date) last_service_date')->groupBy('contact_id');
        $vehicleSale = DB::table('sales')->where('dealer_id', $dealerId)->where('status', 'sold')
            ->selectRaw('customer_id, MAX(date) last_vehicle_purchase_date, MAX(id) latest_sale_id')
            ->groupBy('customer_id');
        $partSale = DB::table('parts_sales')->where('dealer_id', $dealerId)->where('status', 'posted')
            ->where('document_type', 'invoice')->selectRaw('customer_id, MAX(document_date) last_parts_purchase_date')
            ->groupBy('customer_id');

        return DB::table('contacts as c')->leftJoinSub($service, 'service', 'service.contact_id', '=', 'c.id')
            ->leftJoinSub($vehicleSale, 'vehicle_sale', 'vehicle_sale.customer_id', '=', 'c.id')
            ->leftJoinSub($partSale, 'part_sale', 'part_sale.customer_id', '=', 'c.id')
            ->leftJoin('sales as latest_sale', 'latest_sale.id', '=', 'vehicle_sale.latest_sale_id')
            ->leftJoin('vehicles as latest_vehicle', 'latest_vehicle.id', '=', 'latest_sale.vehicle_id')
            ->where('c.dealer_id', $dealerId)->where('c.status', '!=', 'deleted')
            ->select([
                'c.id as record_id', 'c.id as contact_id', 'c.status', 'c.kind', 'c.type', 'c.name as company',
                'c.first_name', 'c.last_name', 'c.email', 'c.alt_email', 'c.mobile', 'c.phone_number as phone',
                'c.created_date', 'service.last_service_date as last_customer_service_date',
                'vehicle_sale.last_vehicle_purchase_date', 'part_sale.last_parts_purchase_date',
                'latest_vehicle.make_name as make', 'latest_vehicle.model_name as model',
                'latest_vehicle.registration', 'c.xero_id', 'c.address as _address', 'c.comms as _comms',
                'c.custom as _custom',
            ]);
    }

    private function salesDatabaseQuery(int $dealerId, DateRange $range): Builder
    {
        $service = DB::table('job_cards')->where('dealer_id', $dealerId)->where('status', 'closed')->where('archived', false)
            ->selectRaw('contact_id, MAX(date) last_service_date')->groupBy('contact_id');
        $partSale = DB::table('parts_sales')->where('dealer_id', $dealerId)->where('status', 'posted')
            ->where('document_type', 'invoice')->selectRaw('customer_id, MAX(document_date) last_parts_purchase_date')
            ->groupBy('customer_id');

        return DB::table('sales as s')->join('contacts as c', 'c.id', '=', 's.customer_id')
            ->join('vehicles as v', 'v.id', '=', 's.vehicle_id')
            ->leftJoin('vehicle_extras as ve', 've.id', '=', 'v.id')
            ->leftJoin('sales_extras as se', 'se.id', '=', 's.id')
            ->leftJoin('sale_financials as sf', 'sf.sale_id', '=', 's.id')
            ->leftJoin('users as salesperson', 'salesperson.id', '=', 's.salesperson_id')
            ->leftJoin('payment_partners as payment', 'payment.id', '=', 's.payment_partner_id')
            ->leftJoin('vehicles as trade_vehicle', 'trade_vehicle.id', '=', 'se.trade_vehicle_id')
            ->leftJoin('vat_types as sale_vat', function ($join): void {
                $join->on('sale_vat.id', '=', DB::raw('COALESCE(sf.vat_type_id, se.vat_type_id)'));
            })
            ->leftJoin('vehicle_types as vt', 'vt.id', '=', 'v.type_id')
            ->leftJoin('categories as cat', 'cat.id', '=', 'v.category_id')
            ->leftJoinSub($service, 'service', 'service.contact_id', '=', 'c.id')
            ->leftJoinSub($partSale, 'part_sale', 'part_sale.customer_id', '=', 'c.id')
            ->where('s.dealer_id', $dealerId)
            ->whereIn('s.status', ['sold', 'booked', 'awaiting invoice', 'awaiting approval'])
            ->where('c.status', '!=', 'deleted')
            ->whereBetween('s.date', [$range->startUtc(), $range->endUtc()])
            ->select([
                'c.id as record_id', 'c.id as contact_id', 'c.status', 'c.kind', 'c.type', 'c.name as company',
                'c.first_name', 'c.last_name', 'c.email', 'c.alt_email', 'c.mobile', 'c.phone_number as phone', 'c.created_date',
                'service.last_service_date as last_customer_service_date', 's.date as last_vehicle_purchase_date',
                'part_sale.last_parts_purchase_date', 'c.xero_id', 'c.address as _address', 'c.comms as _comms',
                'c.custom as _custom', 's.id as sale_id', 's.date as sale_date',
                DB::raw('COALESCE(salesperson.name, s.salesperson_name) salesperson'), 'payment.name as payment_method',
                'sale_vat.name as sale_vat_type', DB::raw('COALESCE(sf.vat_scheme, se.vat_scheme) vat_scheme'),
                'se.warranty_expiry', DB::raw('COALESCE(sf.invoice_net, s.net_invoice) invoice_net'),
                DB::raw('COALESCE(sf.invoice_gross, s.net_invoice + s.vat) invoice_gross'),
                DB::raw('COALESCE(sf.actual_net_profit, s.net_profit) actual_net_profit'),
                DB::raw('COALESCE(sf.finance_subsidy, s.finance_subsidy) finance_subsidy'),
                'v.id as vehicle_id', 'v.stock_number', 'cat.name as stock_list', 's.days as days_in_stock',
                'v.chassis', 've.first_reg as first_registration_date', 've.odometer', 've.colour',
                've.fuel as fuel_type', 've.engine as engine_cc', 've.emissions', 'vt.name as vehicle_type',
                've.body as body_type', 've.transmission', 've.advertise as advertised', 'v.reg_book', 've.imported',
                'v.trim as derivative', 'v.make_name as make', 'v.model_name as model', 'v.registration',
                've.import_data as _import_data', 's.finance_details as _finance_details',
                'se.invoiced_method as _legacy_finance_details', 'se.deposit_payments as _deposit_payments',
                'trade_vehicle.purchase_price as _trade_in_value',
            ]);
    }

    private function afterSalesDatabaseQuery(int $dealerId, DateRange $range, ReportRules $rules): Builder
    {
        $pipelineIds = collect($rules->values('Closed Pipeline'))->map(fn (mixed $value): int => (int) $value)->filter()->all();
        $nextServiceRange = $rules->has('Next Service Due Date')
            ? $rules->dateRange('Next Service Due Date', fallback: $range)
            : null;
        $closedJobs = DB::table('job_cards as source_job')
            ->leftJoin('job_cards_extras as source_extra', 'source_extra.id', '=', 'source_job.id')
            ->where('source_job.dealer_id', $dealerId)->where('source_job.status', 'closed')
            ->whereNotNull('source_job.contact_id')
            ->when($pipelineIds, fn (Builder $query) => $query->whereIn('source_job.job_card_work_category_id', $pipelineIds));
        $matchingJobs = (clone $closedJobs)->when($nextServiceRange, fn (Builder $query, DateRange $nextRange) => $query
            ->whereBetween('source_extra.next_service', [$nextRange->startUtc(), $nextRange->endUtc()]));
        $periodContacts = (clone $matchingJobs)->whereBetween('source_job.date', [$range->startUtc(), $range->endUtc()])
            ->select('source_job.contact_id')->distinct();
        $futureContacts = (clone $closedJobs)->where('source_job.date', '>', $range->endUtc())
            ->select('source_job.contact_id')->distinct();
        $latestJobs = (clone $matchingJobs)->selectRaw('source_job.contact_id, MAX(source_job.id) latest_job_id')
            ->groupBy('source_job.contact_id');
        $service = DB::table('job_cards')->where('dealer_id', $dealerId)->where('status', 'closed')->where('archived', false)
            ->selectRaw('contact_id, MAX(date) last_service_date')->groupBy('contact_id');
        $vehicleSale = DB::table('sales')->where('dealer_id', $dealerId)->where('status', 'sold')
            ->selectRaw('customer_id, MAX(date) last_vehicle_purchase_date')->groupBy('customer_id');
        $partSale = DB::table('parts_sales')->where('dealer_id', $dealerId)->where('status', 'posted')
            ->where('document_type', 'invoice')->selectRaw('customer_id, MAX(document_date) last_parts_purchase_date')
            ->groupBy('customer_id');

        $query = DB::table('contacts as c')->leftJoinSub($latestJobs, 'latest_jobs', 'latest_jobs.contact_id', '=', 'c.id')
            ->leftJoin('job_cards as j', 'j.id', '=', 'latest_jobs.latest_job_id')
            ->leftJoin('job_cards_extras as je', 'je.id', '=', 'j.id')
            ->leftJoin('job_card_work_categories as wc', 'wc.id', '=', 'j.job_card_work_category_id')
            ->leftJoin('job_card_pipelines as pipeline', 'pipeline.id', '=', 'j.job_card_pipeline_id')
            ->leftJoin('users as tech', 'tech.id', '=', 'je.technician_id')
            ->leftJoinSub($service, 'service', 'service.contact_id', '=', 'c.id')
            ->leftJoinSub($vehicleSale, 'vehicle_sale', 'vehicle_sale.customer_id', '=', 'c.id')
            ->leftJoinSub($partSale, 'part_sale', 'part_sale.customer_id', '=', 'c.id')
            ->where('c.dealer_id', $dealerId)->where('c.status', '!=', 'deleted');

        $activities = collect($rules->values('Service Activity'))->map(fn (mixed $value): string => strtolower(trim((string) $value)))->unique();
        $query->where(function (Builder $query) use ($activities, $periodContacts, $futureContacts): void {
            if ($activities->isEmpty()) {
                $query->whereIn('c.id', $periodContacts);

                return;
            }
            foreach ($activities as $index => $activity) {
                $method = $index === 0 ? 'where' : 'orWhere';
                $query->{$method}(function (Builder $query) use ($activity, $periodContacts, $futureContacts): void {
                    if ($activity === 'did not visit in period') {
                        $query->whereNotIn('c.id', $periodContacts);
                    } elseif ($activity === 'has visited in period') {
                        $query->whereIn('c.id', $periodContacts);
                    } elseif ($activity === 'has not visited since period') {
                        $query->whereIn('c.id', $periodContacts)->whereNotIn('c.id', $futureContacts);
                    } else {
                        $query->whereRaw('1 = 0');
                    }
                });
            }
        });

        return $query->select([
            'c.id as record_id', 'c.id as contact_id', 'c.status', 'c.kind', 'c.type', 'c.name as company',
            'c.first_name', 'c.last_name', 'c.email', 'c.alt_email', 'c.mobile', 'c.phone_number as phone', 'c.created_date',
            'service.last_service_date as last_customer_service_date', 'vehicle_sale.last_vehicle_purchase_date',
            'part_sale.last_parts_purchase_date', 'c.address as _address', 'c.comms as _comms',
            'c.custom as _custom', 'j.number as job_number', 'j.date as job_date', 'j.status as job_status',
            'wc.name as work_category', 'pipeline.name as pipeline', DB::raw('COALESCE(tech.name, je.technician_name) technician'),
            'j.registration', 'j.vehicle_make as make', 'j.vehicle_model as model', 'j.vehicle_trim as derivative',
            'j.vehicle_vin as chassis', 'je.odometer', 'je.next_service as next_service_due',
            'je.next_service_odometer', 'je.reference', 'j.xero_id',
        ]);
    }

    private function selectedFields(Report $report, ReportSection $section): array
    {
        $identifiers = $this->arrayValue($report->fields);

        if ($identifiers === []) {
            $identifiers = $this->defaults($section);
        }

        $selected = [];
        $unmapped = [];
        foreach ($identifiers as $identifier) {
            if (! is_scalar($identifier)) {
                continue;
            }
            $field = $this->catalog->resolve($section, (int) $report->dealer_id, (string) $identifier);
            if (! $field) {
                $unmapped[] = (string) $identifier;

                continue;
            }
            $selected[$field['key']] = $field;
        }

        return [array_values($selected), array_values(array_unique($unmapped))];
    }

    private function applyRules(Builder $query, Report $report, ReportSection $section): array
    {
        $parts = [];
        $bindings = [];
        $unmapped = [];

        foreach ($this->arrayValue($report->rules) as $index => $rule) {
            if (! is_array($rule)) {
                continue;
            }
            $identifier = (string) ($rule['field'] ?? $rule['title'] ?? '');
            $field = $this->catalog->resolve($section, (int) $report->dealer_id, $identifier);
            if ($field && ($field['special_rule'] ?? false)) {
                continue;
            }
            if (! $field || blank($field['filter'] ?? null)) {
                $unmapped[] = $identifier ?: 'Rule '.($index + 1);

                continue;
            }
            $value = $rule['value'] ?? null;
            if ($section === ReportSection::SoldVehicles && ($field['key'] ?? null) === 'sale_status' && in_array('demo', (array) $value, true)) {
                $query->where('s.demo', ! in_array($rule['operator'] ?? $rule['option'] ?? '=', ['!=', 'not in'], true));
                $value = array_values(array_diff((array) $value, ['demo']));
                if ($value === []) {
                    continue;
                }
            }
            $condition = $this->conditionSql(
                $field['type'] === 'date' ? 'DATE('.$field['filter'].')' : (string) $field['filter'],
                (string) ($rule['operator'] ?? $rule['option'] ?? '='),
                $value,
                $bindings,
            );
            if (! $condition) {
                $unmapped[] = $identifier;

                continue;
            }
            if ($parts === []) {
                $parts[] = $condition;
            } else {
                $boolean = strtolower((string) ($rule['boolean'] ?? $rule['condition'] ?? 'and')) === 'or' ? 'OR' : 'AND';
                $previous = implode(' ', $parts);
                $parts = ["({$previous} {$boolean} {$condition})"];
            }
        }

        if ($parts !== []) {
            $query->whereRaw(implode(' ', $parts), $bindings);
        }

        return array_values(array_unique(array_filter($unmapped)));
    }

    private function conditionSql(string $column, string $operator, mixed $value, array &$bindings): ?string
    {
        $operator = strtolower(trim($operator));
        $values = is_array($value) ? array_values(array_filter($value, fn (mixed $item): bool => $item !== '')) : [$value];
        if ($values === [] || ($values[0] === null || $values[0] === '')) {
            return null;
        }
        if (in_array($operator, ['=', '!='], true) && count($values) > 1) {
            array_push($bindings, ...$values);
            $placeholders = implode(',', array_fill(0, count($values), '?'));

            return "{$column} ".($operator === '!=' ? 'NOT IN' : 'IN')." ({$placeholders})";
        }
        $value = $values[0];
        if (in_array($operator, ['like', 'contains', 'not like', 'not_contains'], true)) {
            $bindings[] = '%'.mb_strtolower((string) $value).'%';

            return 'LOWER('.$column.') '.(in_array($operator, ['not like', 'not_contains'], true) ? 'NOT LIKE' : 'LIKE').' ?';
        }
        if (! in_array($operator, ['=', '!=', '<', '<=', '>', '>='], true)) {
            return null;
        }
        $bindings[] = $this->ruleValue($value);

        return "{$column} {$operator} ?";
    }

    private function ruleValue(mixed $value): mixed
    {
        return match (strtolower(trim((string) $value))) {
            'advertised', 'yes', 'true' => 'yes',
            'not advertised', 'no', 'false' => 'no',
            default => $value,
        };
    }

    private function applyOverrideRange(Builder $query, ReportSection $section, ?string $from, ?string $to): void
    {
        $column = match ($section) {
            ReportSection::SoldVehicles => 's.date',
            ReportSection::JobCards => 'j.date',
            ReportSection::Contacts => 'c.created_date',
            default => null,
        };
        if (! $column) {
            return;
        }
        $query->when($from, fn (Builder $query, string $date) => $query->whereDate($column, '>=', $date))
            ->when($to, fn (Builder $query, string $date) => $query->whereDate($column, '<=', $date));
    }

    private function sort(Builder $query, ReportSection $section): void
    {
        match ($section) {
            ReportSection::SoldVehicles => $query->orderByDesc('s.date')->orderByDesc('s.id'),
            ReportSection::Stock, ReportSection::StockNumber => $query->orderByDesc('v.stock_number')->orderByDesc('v.id'),
            ReportSection::JobCards => $query->orderByDesc('j.date')->orderByDesc('j.id'),
            ReportSection::Parts => $query->orderBy('p.code')->orderBy('p.name')->orderBy('p.id'),
            ReportSection::SalesDatabase => $query->orderByDesc('s.date')->orderByDesc('s.id'),
            ReportSection::AfterSalesDatabase => $query->orderByDesc('j.date')->orderByDesc('c.id'),
            default => $query->orderBy('c.first_name')->orderBy('c.last_name')->orderBy('c.id'),
        };
    }

    private function transform(Collection $rows, array $columns, ReportSection $section, int $dealerId, bool $forSummary = false): Collection
    {
        $fields = collect($columns);
        $vehicleIds = $rows->pluck('vehicle_id')->filter()->map(fn (mixed $id): int => (int) $id)->unique()->values();
        $jobCardIds = $section === ReportSection::JobCards
            ? $rows->pluck('record_id')->filter()->map(fn (mixed $id): int => (int) $id)->unique()->values()
            : collect();
        $historicalAsOf = $rows->pluck('_historical_as_of')->filter()->first();

        $vehicleCosts = $vehicleIds->isEmpty()
            ? collect()
            : DB::table('applied_costs as ac')->leftJoin('costs as cost', 'cost.id', '=', 'ac.cost_id')
                ->where('ac.dealer_id', $dealerId)->where('ac.status', 'active')->whereIn('ac.vehicle_id', $vehicleIds)
                ->where(fn ($query) => $query->whereNull('ac.is_internal_warranty_snapshot')->orWhere('ac.is_internal_warranty_snapshot', false))
                ->when($historicalAsOf, fn (Builder $query, string $date) => $query->whereDate('ac.date_applied', '<=', $date))
                ->selectRaw("ac.vehicle_id, ac.cost_id,
                    CASE WHEN ac.is_internal_warranty_snapshot = 1 THEN 'warranty'
                        ELSE COALESCE(ac.cost_category_key_snapshot, cost.category_key, 'other') END category_key,
                    SUM(ac.amount) amount, SUM(ac.vat) vat,
                    SUM(COALESCE(ac.gross_amount, ac.amount + ac.vat)) gross_amount")
                ->groupBy(
                    'ac.vehicle_id',
                    'ac.cost_id',
                    'ac.is_internal_warranty_snapshot',
                    'ac.cost_category_key_snapshot',
                    'cost.category_key',
                )->get()->groupBy('vehicle_id');

        $vehicleParts = app(VehicleWorkshopCosts::class)->totals($dealerId, $vehicleIds->all(), $historicalAsOf);

        $jobCosts = $jobCardIds->isEmpty()
            ? collect()
            : DB::table('job_cards_lines')->whereIn('job_card_id', $jobCardIds)->where('item_type', 'cost')
                ->selectRaw('job_card_id, item_id cost_id, SUM(COALESCE(net_amount_snapshot, total, 0)) amount')
                ->groupBy('job_card_id', 'item_id')->get()->groupBy('job_card_id');

        $priceHistory = ($forSummary && $columns === []) || $vehicleIds->isEmpty()
            ? collect()
            : DB::table('vehicle_logs')->where('dealer_id', $dealerId)->whereIn('vehicle_id', $vehicleIds)
                ->where('field', 'vehicleStickerPrice')->orderByDesc('date')->orderByDesc('id')->get()
                ->groupBy('vehicle_id');

        $depreciation = $this->json(DB::table('dealers')->where('id', $dealerId)->value('parts_depreciation'));

        return $rows->map(function (object $row) use (
            $columns,
            $section,
            $vehicleCosts,
            $vehicleParts,
            $jobCosts,
            $priceHistory,
            $depreciation,
            $forSummary,
        ): array {
            $values = (array) $row;
            $values['_vehicle_type_id'] = $values['vehicle_type_id'] ?? null;
            if ($forSummary && $columns === [] && $section === ReportSection::Stock) {
                $costRows = $vehicleCosts->get((int) ($values['vehicle_id'] ?? 0), collect());
                $stockEnd = $values['_sold_date'] ?? $values['_historical_as_of'] ?? null;

                return [
                    '_vehicle_type_id' => $values['_vehicle_type_id'],
                    'days_in_stock' => empty($values['date_purchased']) ? 0 : Carbon::parse($values['date_purchased'])->diffInDays(
                        $stockEnd ? Carbon::parse($stockEnd) : now(config('h2o.display_timezone')),
                    ),
                    'purchase_net' => round((float) ($values['purchase_gross'] ?? 0) - (float) ($values['purchase_vat'] ?? 0), 2),
                    'warranty_cost_net' => round((float) $costRows->where('category_key', 'warranty')->sum('amount'), 2),
                    'administration_cost_net' => round((float) $costRows->where('category_key', 'administration')->sum('amount'), 2),
                    'aftersales_cost_net' => round((float) $costRows->where('category_key', 'service_aftersales')->sum('amount'), 2),
                    'reconditioning_cost_net' => round((float) $costRows->where('category_key', 'reconditioning')->sum('amount'), 2),
                    'parts_cost_net' => (float) $vehicleParts->get((int) ($values['vehicle_id'] ?? 0), MoneyBreakdown::zero())->net,
                ];
            }
            if (array_key_exists('vehicle_type_id', $values)) {
                $values['vehicle_type_id'] = $values['vehicle_type'] ?? null;
            }
            $custom = $this->json($values['_custom'] ?? null);
            $address = $this->json($values['_address'] ?? null);
            $customerAddress = $this->json($values['_customer_address'] ?? null);
            $comms = $this->json($values['_comms'] ?? null);
            $import = $this->json($values['_import_data'] ?? null);
            $legacyFinance = $this->firstJsonObject($this->json($values['_legacy_finance_details'] ?? null));
            $finance = array_replace($legacyFinance, $this->firstJsonObject($this->json($values['_finance_details'] ?? null)));
            $payments = $this->jsonList($values['_deposit_payments'] ?? null);
            $costRows = $vehicleCosts->get((int) ($values['vehicle_id'] ?? 0), collect());
            $costNet = (float) $costRows->sum('amount');
            $costVat = (float) $costRows->sum('vat');
            $costGross = (float) $costRows->sum('gross_amount');
            $taxNet = (float) $costRows->where('category_key', 'taxes_and_charges')->sum('amount');
            $taxGross = (float) $costRows->where('category_key', 'taxes_and_charges')->sum('gross_amount');
            $parts = $vehicleParts->get((int) ($values['vehicle_id'] ?? 0), MoneyBreakdown::zero());
            $partsNet = (float) $parts->net;
            $partsVat = (float) $parts->vat;
            $partsGross = (float) $parts->gross;

            $values['purchase_net'] ??= round((float) ($values['purchase_gross'] ?? 0) - (float) ($values['purchase_vat'] ?? 0), 2);
            $stockEnd = $values['sale_date'] ?? $values['_sold_date'] ?? $values['_historical_as_of'] ?? null;
            $values['days_in_stock'] ??= ! empty($values['date_purchased'])
                ? Carbon::parse($values['date_purchased'])->diffInDays(
                    $stockEnd ? Carbon::parse($stockEnd) : now(config('h2o.display_timezone')),
                )
                : null;
            $values['gross_total'] = round((float) ($values['net_total'] ?? 0) + (float) ($values['vat_total'] ?? 0), 2);
            $values['stock_value'] = round((float) ($values['stock'] ?? 0) * (float) ($values['cost_price'] ?? 0), 2);
            $values['last_supplier'] = trim((string) ($values['_supplier_company'] ?? ''))
                ?: trim((string) ($values['_supplier_first_name'] ?? '').' '.(string) ($values['_supplier_last_name'] ?? ''));
            $values['name_company'] = trim((string) ($values['company'] ?? ''))
                ?: trim((string) ($values['first_name'] ?? '').' '.(string) ($values['last_name'] ?? ''));
            $values['original_registration'] = $this->lookup($import, ['original registration', 'original_registration']);
            $values['address'] = implode(', ', array_filter([
                $this->lookup($address, ['address line 1', 'address_line_1', 'line1']),
                $this->lookup($address, ['address line 2', 'address_line_2', 'line2']),
                $this->lookup($address, ['town', 'city']),
                $this->lookup($address, ['county']),
                $this->lookup($address, ['postcode', 'eircode']),
                $this->lookup($address, ['country']),
            ], fn (mixed $value): bool => filled($value)));
            $values['customer_address'] = implode(', ', array_filter([
                $this->lookup($customerAddress, ['address line 1', 'address_line_1', 'line1']),
                $this->lookup($customerAddress, ['address line 2', 'address_line_2', 'line2']),
                $this->lookup($customerAddress, ['town', 'city']),
                $this->lookup($customerAddress, ['county']),
                $this->lookup($customerAddress, ['postcode', 'eircode']),
                $this->lookup($customerAddress, ['country']),
            ], fn (mixed $value): bool => filled($value)));
            $values['customer_address_line_1'] = $this->lookup($customerAddress, ['address line 1', 'address_line_1', 'line1']);
            $values['customer_address_line_2'] = $this->lookup($customerAddress, ['address line 2', 'address_line_2', 'line2']);
            $values['customer_county'] = $this->lookup($customerAddress, ['county']);
            $values['customer_postcode'] = $this->lookup($customerAddress, ['postcode', 'eircode']);

            if ($section === ReportSection::Stock) {
                $purchaseGross = (float) ($values['purchase_gross'] ?? 0);
                $purchaseNet = (float) ($values['purchase_net'] ?? 0);
                $purchaseVat = (float) ($values['purchase_vat'] ?? 0);
                $values['total_cost_net'] = round($purchaseNet + $costNet + $partsNet, 2);
                $values['total_cost_vat'] = round($purchaseVat + $costVat + $partsVat, 2);
                $values['total_cost_gross'] = round($purchaseGross + $costGross + $partsGross, 2);
                $values['taxes_and_charges_net'] = round($taxNet, 2);
                $values['total_excluding_taxes'] = round($purchaseGross + $costGross + $partsGross - $taxGross, 2);
                $values['total_including_taxes'] = round($purchaseGross + $costGross + $partsGross, 2);
                $values['warranty_cost_net'] = round((float) $costRows->where('category_key', 'warranty')->sum('amount'), 2);
                $values['administration_cost_net'] = round((float) $costRows->where('category_key', 'administration')->sum('amount'), 2);
                $values['reconditioning_cost_net'] = round((float) $costRows->where('category_key', 'reconditioning')->sum('amount'), 2);
                $values['aftersales_cost_net'] = round((float) $costRows->where('category_key', 'service_aftersales')->sum('amount'), 2);
                $values['parts_cost_net'] = round($partsNet, 2);
                $values['parts_cost_gross'] = round($partsGross, 2);
                $values['vehicle_equity'] = round($values['total_cost_gross'] - (float) ($values['stocking_balance'] ?? 0), 2);
                $values['margin'] = round((float) ($values['sticker_price'] ?? 0) - $values['total_cost_gross'], 2);
            } elseif ($section === ReportSection::SoldVehicles) {
                $values['total_excluding_taxes'] = round(
                    (float) ($values['total_cost_gross'] ?? 0) - (float) ($values['taxes_and_charges_gross'] ?? 0),
                    2,
                );
            } elseif ($section === ReportSection::StockNumber) {
                $values['vehicle_equity'] = round((float) ($values['purchase_gross'] ?? 0) + $costGross + $partsGross - (float) ($values['stocking_balance'] ?? 0), 2);
                $values['vehicle_status'] = $this->vehicleStatusLabel((string) ($values['_vehicle_status'] ?? ''));
            }

            $lastCheck = $values['last_check'] ?? null;
            $values['price_checker_days'] = $lastCheck
                ? Carbon::parse($lastCheck)->diffInDays(now(config('h2o.display_timezone')))
                : null;

            $history = $this->priceHistory($priceHistory->get((int) ($values['vehicle_id'] ?? 0), collect()), $values['sticker_price'] ?? null);
            $values = array_replace($values, $history);

            $paymentTotal = round((float) collect($payments)->sum(fn (array $payment): float => $this->number(
                $this->lookup($payment, ['payment', 'amount']),
            )), 2);
            $settlement = $this->number($this->lookup($finance, ['settlement']));
            $cashDeposit = $this->number($this->lookup($finance, ['cash deposit', 'cash_deposit']));
            $values['total_payment_amount'] = $paymentTotal;
            $values['repayment'] = $this->number($this->lookup($finance, ['repayment']));
            $values['term'] = $this->lookup($finance, ['term']);
            $values['settlement'] = $settlement;
            $values['settlement_notes'] = $this->lookup($finance, ['settlement notes', 'settlement_notes']);
            $values['finance_type'] = $this->lookup($finance, ['financeType', 'finance type', 'finance_type']);
            $values['apr'] = $this->number($this->lookup($finance, ['apr']));
            $values['buy_back'] = $this->number($this->lookup($finance, ['buyBack', 'buy back', 'buy_back']));
            $values['cash_deposit'] = $cashDeposit;
            $values['bank_reference_number'] = $this->lookup($finance, ['bank reference number', 'bank_reference_number']);
            $values['balance_due'] = round(
                (float) ($values['invoice_gross'] ?? 0) + $settlement - $paymentTotal - $cashDeposit
                - (float) ($values['_trade_in_value'] ?? 0),
                2,
            );

            [$depreciationRate, $depreciatedCost] = $this->partDepreciation(
                $depreciation,
                $values['last_purchase'] ?? null,
                (float) ($values['stock'] ?? 0),
                (float) ($values['cost_price'] ?? 0),
            );
            $values['depreciation_rate'] = $depreciationRate;
            $values['depreciation_cost'] = $depreciatedCost;

            $invoiceNet = (float) ($values['invoice_net'] ?? 0);
            $values['actual_net_profit_percent'] = $invoiceNet != 0
                ? round(((float) ($values['actual_net_profit'] ?? 0) / $invoiceNet) * 100, 2)
                : 0;
            $values['accounting_gross_profit_percent'] = $invoiceNet != 0
                ? round(((float) ($values['accounting_gross_profit'] ?? 0) / $invoiceNet) * 100, 2)
                : 0;
            $values['accounting_net_profit_percent'] = $invoiceNet != 0
                ? round(((float) ($values['accounting_net_profit'] ?? 0) / $invoiceNet) * 100, 2)
                : 0;
            foreach (['address_line_1', 'address_line_2', 'town', 'county', 'postcode', 'country'] as $key) {
                $values[$key] = $this->lookup($address, [str_replace('_', ' ', $key), $key]);
            }
            foreach (['dealer_comms', 'dealer_courtesy', 'dealer_marketing', 'dealer_promo', 'dealer_sales', 'dealer_service', 'dealer_survey', 'manufacturer_comms', 'manufacturer_survey', 'manufacturer_marketing', 'consent_phone', 'consent_post', 'consent_sms', 'consent_email'] as $key) {
                $lookup = str_replace(['consent_', 'manufacturer_marketing'], ['', 'manufacturing marketing'], $key);
                $values[$key] = $this->lookup($comms, [str_replace('_', ' ', $lookup), $lookup]);
            }
            if ($forSummary) {
                return $values;
            }
            $output = [];
            foreach ($columns as $column) {
                $key = $column['key'];
                if (($column['dynamic'] ?? null) === 'cost') {
                    $value = $costRows->whereIn('cost_id', $column['cost_ids'])->sum('amount');
                } elseif (($column['dynamic'] ?? null) === 'job_cost') {
                    $value = $jobCosts->get((int) ($values['record_id'] ?? 0), collect())
                        ->whereIn('cost_id', $column['cost_ids'])->sum('amount');
                } elseif (($column['dynamic'] ?? null) === 'custom') {
                    $value = $this->lookup($custom, [$column['custom_name']]);
                } else {
                    $value = $values[$key] ?? null;
                }
                $output[$key] = $this->displayValue($value, $column['type']);
            }

            return $output;
        });
    }

    private function priceHistory(Collection $logs, mixed $currentPrice): array
    {
        if ($logs->isEmpty()) {
            return [
                'current_retail_price_date' => null,
                'last_retail_price' => null,
                'last_retail_price_date' => null,
                'original_retail_price' => null,
                'original_retail_price_date' => null,
            ];
        }

        $nonZero = $logs->filter(fn (object $log): bool => abs($this->number($log->new_value ?? $log->new_data ?? null)) > 0.004)->values();
        $latest = $logs->first();
        $previous = $nonZero->get(1);
        $oldest = $nonZero->last();
        $original = $oldest
            ? ($oldest->event === 'created'
                ? $this->number($oldest->new_value ?? $oldest->new_data)
                : ($this->number($oldest->old_value ?? $oldest->old_data) ?: $this->number($oldest->new_value ?? $oldest->new_data)))
            : null;

        return [
            'sticker_price' => $currentPrice,
            'current_retail_price_date' => $latest?->date,
            'last_retail_price' => $previous ? $this->number($previous->new_value ?? $previous->new_data) : null,
            'last_retail_price_date' => $previous?->date,
            'original_retail_price' => $original,
            'original_retail_price_date' => $oldest?->date,
        ];
    }

    private function partDepreciation(array $settings, mixed $lastPurchase, float $stock, float $cost): array
    {
        return ReportSql::partDepreciation($settings, $lastPurchase, $stock, $cost);
    }

    private function selectValues(Collection $rows, array $columns): Collection
    {
        return $rows->map(function (array $row) use ($columns): array {
            return collect($columns)->mapWithKeys(fn (array $column): array => [
                $column['key'] => $this->displayValue($column['key'] === 'description'
                    ? trim(strip_tags((string) ($row[$column['key']] ?? '')))
                    : ($row[$column['key']] ?? null), $column['type']),
            ])->all();
        });
    }

    private function displayValue(mixed $value, string $type): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($type === 'date') {
            try {
                return Carbon::parse($value)->setTimezone(config('h2o.display_timezone'))->toDateString();
            } catch (\Throwable) {
                return (string) $value;
            }
        }
        if (in_array($type, ['money', 'number', 'hours', 'percentage'], true)) {
            return round((float) $value, 2);
        }
        if ($type === 'boolean') {
            return in_array(strtolower((string) $value), ['1', 'yes', 'true', 'on'], true) ? 'Yes' : 'No';
        }

        return is_scalar($value) ? (string) $value : json_encode($value);
    }

    private function dateRange(ReportRules $rules, ReportSection $section, ?string $from, ?string $to): DateRange
    {
        $names = match ($section) {
            ReportSection::SoldVehicles => ['Sale Date', 'Date Sold'],
            ReportSection::Stock => ['Current Stock Date'],
            ReportSection::StockNumber => ['Purchase Date - Vehicle', 'Date Purchased'],
            ReportSection::JobCards => ['Job Date', 'Date Range'],
            ReportSection::Parts => ['Parts Sale Date'],
            ReportSection::SalesDatabase => ['Sales Database Date'],
            ReportSection::AfterSalesDatabase, ReportSection::Attendance => ['Date Range', 'Job Date'],
            ReportSection::Tax => ['Tax Period', 'Date Range'],
            ReportSection::Contacts => ['Created Date'],
        };

        return $rules->dateRange($names, $from, $to, DateRange::make());
    }

    private function arrayValue(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (! is_string($value) || trim($value) === '') {
            return [];
        }
        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function json(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (! is_string($value) || trim($value) === '') {
            return [];
        }
        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function firstJsonObject(array $value): array
    {
        if (isset($value[0]) && is_array($value[0])) {
            return $value[0];
        }

        return $value;
    }

    private function jsonList(mixed $value): array
    {
        return collect($this->json($value))->filter(fn (mixed $item): bool => is_array($item))->values()->all();
    }

    private function lookup(array $values, array $keys): mixed
    {
        $normalized = collect($values)->mapWithKeys(fn (mixed $value, mixed $key): array => [
            $this->normalizeKey((string) $key) => $value,
        ]);

        foreach ($keys as $key) {
            $value = $normalized->get($this->normalizeKey((string) $key));
            if ($value !== null && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    private function normalizeKey(string $value): string
    {
        $value = preg_replace('/([a-z])([A-Z])/', '$1 $2', $value) ?? $value;
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower($value)));
    }

    private function number(mixed $value): float
    {
        if (is_numeric($value)) {
            return (float) $value;
        }

        if (! is_string($value)) {
            return 0.0;
        }

        $normalized = preg_replace('/[^0-9.\-]/', '', str_replace(',', '', $value));

        return is_numeric($normalized) ? (float) $normalized : 0.0;
    }

    private function vehicleStatusValue(string $value): string
    {
        return match ($this->normalizeKey($value)) {
            'current stock', 'in stock', 'stock' => 'stock',
            'sold stock', 'sold' => 'sold',
            'booked', 'awaiting invoice' => 'awaiting invoice',
            'awaiting approval' => 'awaiting approval',
            'trade in', 'tradein' => 'tradein',
            'archived', 'archive' => 'archived',
            default => strtolower(trim($value)),
        };
    }

    private function vehicleStatusLabel(string $value): string
    {
        return match ($this->vehicleStatusValue($value)) {
            'stock' => 'Current Stock',
            'sold' => 'Sold Stock',
            'awaiting invoice' => 'Awaiting Invoice',
            'awaiting approval' => 'Awaiting Approval',
            'tradein' => 'Trade In',
            'archived' => 'Archived',
            default => ucfirst(trim($value)),
        };
    }

    private function defaults(ReportSection $section): array
    {
        return match ($section) {
            ReportSection::SoldVehicles => ['Date Sold', 'Vehicle Stock Number', 'Vehicle Registration Number', 'Make', 'Model', 'Customer', 'Salesperson', 'Invoice Price', 'Actual Net Profit'],
            ReportSection::Stock => ['Vehicle Stock Number', 'Vehicle Registration Number', 'Make', 'Model', 'Vehicle Status', 'Date Purchased', 'Purchase Price Including VAT', 'Days In Stock'],
            ReportSection::StockNumber => ['Stock Number', 'Registration Number', 'Make', 'Model', 'Vehicle Status', 'Date Purchased', 'Date Sold', 'Purchase Price Excluding VAT', 'Invoice Price Ex Tax'],
            ReportSection::JobCards => ['Job Card Number', 'Job Date', 'Job Status', 'Customer', 'Vehicle Registration Number', 'Technician', 'Net Total', 'VAT Total', 'Gross Total'],
            ReportSection::Parts => ['Part Code', 'Description', 'Current Stock', 'Cost Price Ex VAT', 'Retail Price Ex VAT', 'Total Current Stock Value', 'Total Sold Quantity', 'Total Sold Value'],
            ReportSection::Contacts, ReportSection::SalesDatabase, ReportSection::AfterSalesDatabase => ['First Name', 'Last Name', 'Company', 'Email', 'Mobile', 'Status'],
            ReportSection::Attendance => ['Technician', 'Hours Attended', 'Hours Clocked', 'Hours Sold', 'Productivity', 'Efficiency', 'Utilisation'],
            ReportSection::Tax => ['Transaction Date', 'Invoice / Purchase Number', 'Contact Details', 'Ex Tax Amount', 'Tax Amount', 'Inc Tax Amount', 'Business Operation', 'Description', 'VAT Type'],
        };
    }

    private function calculatedSort(Report $report, ReportSection $section): ?array
    {
        $sort = $report->getAttribute('_sort');
        if (! $sort) {
            return null;
        }
        [$key, $direction] = array_pad(explode(':', $sort), 2, '');
        $field = $this->catalog->resolve($section, (int) $report->dealer_id, $key);
        [$columns] = $this->selectedFields($report, $section);
        if (! $field || ! in_array($key, array_column($columns, 'key'), true) || ! in_array($direction, ['asc', 'desc'], true)) {
            throw ValidationException::withMessages(['sort' => 'Choose a sortable report column.']);
        }

        return ! $field['filter'] || in_array($section, [ReportSection::Attendance, ReportSection::Tax], true) ? [$field, $direction] : null;
    }

    private function publicField(array $field): array
    {
        return ['key' => $field['key'], 'label' => $field['label'], 'type' => $field['type'], 'group' => $field['group'], 'sortable' => true];
    }
}
