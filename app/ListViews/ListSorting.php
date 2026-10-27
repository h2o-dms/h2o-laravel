<?php

namespace App\ListViews;

use App\Models\CustomField;
use App\Models\JobCard;
use App\Models\PartPurchase;
use App\Models\PartSale;
use App\Models\Quote;
use App\Models\Sale;
use App\Tenancy\DealerContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class ListSorting
{
    public function __construct(private readonly ListViewRegistry $registry, private readonly DealerListViewColumns $columns, private readonly DealerContext $context) {}

    public function rule(string $listing, array $legacy = []): mixed
    {
        $keys = $this->registry->exists($listing)
            ? [...array_column($this->columns->available($this->context->id(), $listing), 'key'), ...$this->extraKeys($listing)]
            : $this->extraKeys($listing);

        return Rule::in([...$legacy, ...array_merge(...array_map(fn ($key) => ["{$key}:asc", "{$key}:desc"], $keys))]);
    }

    public function apply(Builder $query, string $listing, mixed $sort, array $computedValues = []): bool
    {
        if (! is_string($sort) || ! preg_match('/^([a-zA-Z0-9_]+):(asc|desc)$/D', $sort, $matches)) {
            return false;
        }
        [, $key, $direction] = $matches;
        $values = $computedValues + $this->values($query, $listing);
        $value = $values[$key] ?? $this->customValue($query, $listing, $key);
        if ($value === null) {
            return false;
        }
        $query->reorder();
        foreach (is_array($value) ? $value : [$value] as $expression) {
            $query->orderByRaw($expression->sql.' '.$direction, $expression->bindings);
        }
        $query->orderBy($query->getModel()->getQualifiedKeyName(), $direction);

        return true;
    }

    /** @return array<string, SortValue|array<SortValue>> */
    public function values(Builder $query, string $listing): array
    {
        $c = fn (string $name) => SortValue::column($query, $name);
        $r = fn (string $path, string $name) => SortValue::relation($query, $path, $name);
        $co = fn (SortValue ...$values) => SortValue::coalesce(...$values);
        $name = $co($c('name')->nonempty(), SortValue::join($query, $c('first_name'), $c('last_name'))->nonempty());
        $json = fn (string $column, string $key) => $c($column)->json($query, $key);

        if ($listing === 'invoice_sources') {
            $base = match (true) {
                $query->getModel() instanceof Sale => $this->values($query, 'sold_vehicles'),
                $query->getModel() instanceof JobCard => $this->values($query, 'job_cards'),
                $query->getModel() instanceof Quote => $this->values($query, 'quotes'),
                $query->getModel() instanceof PartSale => $this->values($query, 'part_sales'),
                $query->getModel() instanceof PartPurchase => $this->values($query, 'part_purchases'),
            };
            $common = [
                'record' => $base['document'] ?? $base['number'] ?? $c('id'),
                'name' => $base['customer'] ?? $base['contact'] ?? $base['lead'] ?? $base['supplier'],
                'date' => $base['date_sold'] ?? $base['date'] ?? $base['document_date'],
                'amount' => $base['invoice_price'] ?? $base['gross_total'] ?? $co($c('closure_gross_total'), $c('total')),
                'xero' => $c('xero_id'), 'status' => $c('status')->text(),
            ];
            if ($query->getModel() instanceof Sale || $query->getModel() instanceof JobCard) {
                return [...$common, 'make' => $base['make'], 'model' => $base['model'], 'registration' => $base['registration'],
                    'completed_by' => $base['salesperson'] ?? $c('created_by')];
            }
            if ($query->getModel() instanceof Quote) {
                return [...$common, 'line_count' => new SortValue('quote_lines_count'), 'completed_by' => $base['salesperson'], 'completed_date' => $c('update_date')];
            }
            $type = $query->getModel() instanceof PartPurchase ? 'type' : 'document_type';

            return [...$common, 'reference' => $base['reference'] ?? $base['supplier_reference'], 'line_count' => new SortValue('lines_count'),
                'amount' => new SortValue("CASE WHEN {$type} = 'credit_note' THEN -ABS(gross_total) ELSE gross_total END"),
                'status' => new SortValue($type === 'type' ? "CASE WHEN type = 'credit_note' THEN 'credit note' ELSE 'purchase invoice' END" : "CASE WHEN document_type = 'credit_note' THEN 'credited' WHEN document_type = 'quote' THEN 'quoted' ELSE 'invoiced' END"),
                'completed_by' => $c('added_by'),
                'completed_date' => $query->getModel() instanceof PartPurchase ? $co($c('legacy_updated_at'), $c('posted_at'), $c('document_date')) : $co($c('posted_at'), $c('document_date'))];
        }

        return match ($listing) {
            'vehicles' => [
                'vehicle' => [$c('make_name'), $c('model_name'), $c('trim')],
                'stock_number' => $c('stock_number'), 'registration' => $c('registration'), 'chassis' => $c('chassis'),
                'make' => $c('make_name'), 'model' => $c('model_name'), 'trim' => $c('trim'),
                'year' => $r('extra', 'year')->number(), 'status' => $c('status')->text(), 'price_checker' => $r('extra', 'price_check'),
                'category' => $r('category', 'name'), 'stock_list' => $r('vehicleType', 'name'),
                'colour' => $r('extra', 'colour'), 'fuel' => $r('extra', 'fuel'), 'mileage' => $r('extra', 'odometer')->number(),
                'ready_for_sale' => $c('ready_for_sale'), 'advertise' => $r('extra', 'advertise'),
                'retail_price' => $c('sticker_price')->number(), 'purchase_price' => $c('purchase_price')->number(),
                'vat' => $c('vat')->number(), 'total_cost' => $c('total_cost')->number(),
                'supplier' => $co($r('supplier', 'name')->nonempty(), SortValue::join($query, $r('supplier', 'first_name'), $r('supplier', 'last_name'))->nonempty(), $c('supplier_name')), 'purchased' => $c('date_bought'), 'supplier_reference' => $c('supplier_reference'),
                'days_in_stock' => SortValue::days($query, $c('date_bought'), new SortValue('CURRENT_TIMESTAMP')),
                'key_location' => [$co($r('extra', 'key_location_text')->nonempty(), $r('extra.keyboard', 'name')->nonempty(), $r('extra', 'key_location')->text()), $r('extra', 'key_position')->number()],
            ],
            'sold_vehicles' => [
                'vehicle' => [$r('vehicle', 'make_name'), $r('vehicle', 'model_name'), $r('vehicle', 'trim')],
                'stock_number' => $r('vehicle', 'stock_number'), 'registration' => $r('vehicle', 'registration'),
                'make' => $r('vehicle', 'make_name'), 'model' => $r('vehicle', 'model_name'), 'date_sold' => $c('date'),
                'customer' => $c('customer_name'), 'invoice_price' => $co($r('financial', 'invoice_gross'), $c('retail_price'))->number(),
                'vat' => $co($r('financial', 'invoice_vat'), $c('vat'))->number(), 'discount' => $c('discount')->number(),
                'net_profit' => $co($r('financial', 'actual_net_profit'), $c('net_profit'))->number(),
                'gross_profit' => $co($r('financial', 'accounting_gross_profit'), $c('gross_profit'))->number(),
                'salesperson' => $co($r('salesperson', 'name')->nonempty(), $c('salesperson_name')),
                'payment_method' => $co($r('paymentPartner', 'name')->nonempty(), $r('extra', 'payment_method')),
                'days_in_stock' => SortValue::days($query, $r('vehicle', 'date_bought'), $c('date')),
            ],
            'contacts' => [
                'contact' => $name, 'kind' => $c('kind')->text(), 'role' => $c('type')->text(), 'status' => $c('status')->text(),
                'first_name' => $c('first_name'), 'last_name' => $c('last_name'), 'email' => $c('email'), 'alt_email' => $c('alt_email'),
                'phone' => $co($c('mobile')->nonempty(), $c('phone_number')), 'mobile' => $c('mobile'),
                'address' => [$json('address', 'address line 1'), $json('address', 'town'), $json('address', 'county')],
                'location' => [$json('address', 'town'), $json('address', 'county')], 'county' => $json('address', 'county'), 'created_at' => $c('created_date'),
            ],
            'leads' => [
                'lead' => $co($r('customer', 'name')->nonempty(), SortValue::join($query, $r('customer', 'first_name'), $r('customer', 'last_name'))->nonempty(), SortValue::join($query, $c('first_name'), $c('last_name'))),
                'first_name' => $co($r('customer', 'first_name'), $c('first_name')), 'last_name' => $co($r('customer', 'last_name'), $c('last_name')),
                'email' => $co($r('customer', 'email'), $c('email')), 'mobile' => $co($r('customer', 'mobile')->nonempty(), $c('mobile_number')),
                'phone' => $co($r('customer', 'phone_number'), $c('phone_number')),
                'address' => $co($r('customer', 'address'), $c('address'))->json($query, 'address line 1'),
                'status' => $c('status')->text(), 'source' => $c('source'), 'salesperson' => $r('salesperson', 'name'),
                'existing_contact' => $co($r('customer', 'name')->nonempty(), SortValue::join($query, $r('customer', 'first_name'), $r('customer', 'last_name'))->nonempty()),
                'viewed_vehicles' => new SortValue('lead_vehicles_count'), 'notes' => new SortValue('notes_count'), 'created_at' => $c('created_date'),
            ],
            'parts' => [
                'bin' => $r('extra', 'bin_number'), 'code' => $c('code'), 'description' => $c('name'), 'stock' => $c('stock')->number(),
                'cost_price' => $r('extra', 'cost_price')->number(), 'retail_price' => $r('extra', 'price')->number(),
                'last_supplier' => $r('lastSupplier', 'name'), 'last_order' => $c('last_bought'), 'last_sale' => $c('last_sold'), 'rep_code' => $r('extra', 'replacement_code'),
            ],
            'part_purchases' => [
                'document' => $c('id'), 'document_date' => $c('document_date'), 'type' => $c('type')->text(), 'supplier' => $c('supplier_name_snapshot'),
                'supplier_reference' => $c('supplier_reference'), 'line_count' => new SortValue('lines_count'),
                'net_total' => $c('net_total')->number(), 'vat_total' => $c('vat_total')->number(), 'gross_total' => $c('gross_total')->number(),
                'xero_status' => new SortValue('CASE WHEN '.$c('xero_id')->sql." IS NULL THEN 'not_synced' ELSE 'synced' END"), 'status' => $c('status')->text(),
            ],
            'part_sales' => [
                'document' => $co($c('legacy_document_number')->nonempty(), $c('id'))->number(), 'document_date' => $c('document_date'),
                'type' => $c('document_type'), 'customer' => $c('customer_name_snapshot'), 'reference' => $c('reference'), 'line_count' => new SortValue('lines_count'),
                'net_total' => $c('net_total')->number(), 'vat_total' => $c('vat_total')->number(), 'gross_total' => $c('gross_total')->number(),
                'xero_status' => new SortValue('CASE WHEN '.$c('xero_id')->sql." IS NULL THEN 'not_synced' ELSE 'synced' END"), 'status' => $c('status')->text(),
            ],
            'quotes' => [
                'document' => $co($c('xero_id')->nonempty(), new SortValue($query->getConnection()->getDriverName() === 'mysql'
                    ? "CONCAT('QUOTE-', LPAD(CAST(quotes.number AS CHAR), GREATEST(4, CHAR_LENGTH(quotes.number)), '0'), CASE WHEN quotes.version > 1 THEN CONCAT('-V', quotes.version) ELSE '' END)"
                    : "printf('QUOTE-%04d', quotes.number) || CASE WHEN quotes.version > 1 THEN printf('-V%d', quotes.version) ELSE '' END")), 'document_date' => $co($c('document_date'), $c('date')), 'lead' => $c('lead_name'), 'status' => $c('status')->text(),
                'reference' => $c('reference'), 'line_count' => new SortValue('quote_lines_count'), 'document_count' => new SortValue('documents_count'),
                'net_total' => $c('net_total')->number(), 'vat_total' => $c('vat_total')->number(), 'gross_total' => $c('gross_total')->number(),
                'salesperson' => $co($r('createdBy', 'name')->nonempty(), $c('added_by')),
            ],
            'users' => [
                'user' => $c('name'), 'email' => $c('email'), 'operational_role' => $c('type')->text(), 'access_level' => $c('permissions'), 'status' => $c('status')->text(),
                'pin' => $c('pin'), 'admin_access' => $c('can_access_admin'), 'display_order' => $c('display_order'), 'created_at' => $c('created_at'),
            ],
            'payment_partners' => [
                'payment_partner' => $c('name'), 'capability' => new SortValue("CASE WHEN supports_sales_finance = 1 AND supports_warranty_claims = 1 THEN 'Sales finance & warranty' WHEN supports_sales_finance = 1 THEN 'Sales finance' WHEN supports_warranty_claims = 1 THEN 'Warranty claims' ELSE 'Standard payment method' END"),
                'email' => $c('email'), 'phone_number' => $c('phone_number'), 'supports_sales_finance' => $c('supports_sales_finance'), 'supports_warranty_claims' => $c('supports_warranty_claims'),
                'xero_status' => new SortValue("CASE WHEN xero_contact_id IS NULL OR xero_contact_id = '' THEN 'not_linked' ELSE 'linked' END"),
                'warranty_job_cards' => new SortValue('job_cards_as_warranty_provider_count'), 'status' => $c('status')->text(),
            ],
            'vat_rates' => $this->vatValues($query),
            'job_card_pipelines' => [
                'pipeline' => $c('name'), 'job_status' => $c('job_status'), 'is_default' => $c('is_default'), 'status' => $c('status')->text(),
                'job_cards' => new SortValue('job_cards_count'), 'created_by' => $r('user', 'name'),
            ],
            'job_cards' => [
                'status' => $c('status')->text(), 'number' => $c('number')->number(), 'pipeline' => $r('pipeline', 'name'), 'date' => $c('date'),
                'contact' => $co($r('contact', 'name')->nonempty(), $c('contact_name')), 'reg_name' => [$c('registration'), $c('contact_name')],
                'customer_phone' => $c('contact_phone'), 'registration' => $co($c('registration')->nonempty(), $r('vehicle', 'registration')),
                'vehicle' => [$co($c('vehicle_make')->nonempty(), $r('vehicle', 'make_name')), $co($c('vehicle_model')->nonempty(), $r('vehicle', 'model_name')), $co($c('vehicle_trim')->nonempty(), $r('vehicle', 'trim'))],
                'make' => $co($c('vehicle_make')->nonempty(), $r('vehicle', 'make_name')), 'model' => $co($c('vehicle_model')->nonempty(), $r('vehicle', 'model_name')),
                'technician' => $co($r('extra.technician', 'name')->nonempty(), $r('extra', 'technician_name')), 'priority' => $c('priority')->number(),
                'reference' => $r('extra', 'reference'), 'odometer' => $r('extra', 'odometer')->number(), 'cost' => $c('total')->number(),
                'chassis' => $c('vehicle_vin'), 'derivative' => $c('vehicle_trim'), 'engine_cc' => $c('vehicle_engine')->number(), 'work_category' => $r('workCategory', 'name'),
                'type' => new SortValue("CASE WHEN contact_id > 0 THEN 'Customer' ELSE 'Stock' END"),
            ],
            'costs' => ['name' => $c('name'), 'category' => $c('category'), 'default_amount' => $c('default_amount')->number(), 'vat_rate' => $co($r('purchaseVatType', 'rate'), $r('salesVatType', 'rate'), $r('overheadVatType', 'rate'), $c('vat_rate'))->number(), 'xero_code' => $c('xero_code'), 'status' => $c('status')->text(), 'usage_count' => new SortValue('applied_costs_count')],
            'overheads' => ['document' => $c('id'), 'contact' => $c('contact_name'), 'date' => $c('date'), 'net_total' => $c('net_total')->number(), 'vat_total' => $c('vat_total')->number(), 'gross_total' => $c('gross_total')->number(), 'status' => $c('status')->text(), 'xero' => $c('xero_sync_status'), 'reference' => $c('reference')],
            'financial_documents' => ['document' => $c('number')->number(), 'counterparty' => $c('counterparty_name_snapshot'), 'source' => $c('source_type'), 'document_date' => $c('document_date'), 'net_total' => $c('net_total')->number(), 'vat_total' => $c('vat_total')->number(), 'gross_total' => $c('gross_total')->number(), 'xero_status' => $c('xero_sync_status')],
            'admin_dealers' => ['dealer' => $c('name'), 'plan' => $co($r('subscription.plan', 'nickname'), $r('subscription.plan', 'product')), 'subscription' => $r('subscription', 'status'), 'users' => new SortValue('users_count'), 'status' => $c('status')->text()],
            'admin_models' => ['model' => [$c('make'), $c('name')], 'motorcheck' => [$c('motorcheck_make'), $c('motorcheck_model')], 'vehicles' => new SortValue('vehicles_count'), 'status' => $c('status')->text()],
            'uploader' => ['vehicle' => [$c('make_name'), $c('model_name'), $c('registration')], 'colour' => [$r('extra', 'colour'), $c('trim')], 'odometer' => $r('extra', 'odometer')->number(), 'retail_price' => $c('sticker_price')->number(), 'key_location' => [$co($r('extra', 'key_location_text')->nonempty(), $r('extra.keyboard', 'name')->nonempty(), $r('extra', 'key_location')->text()), $r('extra', 'key_position')->number()], 'advertise' => $r('extra', 'advertise')],
            default => [],
        };
    }

    private function vatValues(Builder $query): array
    {
        $c = fn ($key) => SortValue::column($query, $key);
        $relations = ['vehicles', 'purchaseCosts', 'salesCosts', 'overheadCosts', 'appliedCosts', 'partRetailExtras', 'partServiceExtras', 'partPurchaseLines', 'partSaleLines', 'jobCardLines', 'quoteLines', 'saleExtras', 'saleCharges', 'saleFinancials', 'overheadTransactionLines'];
        $usage = implode(' + ', array_map(fn ($key) => Str::snake($key).'_count', $relations));

        return ['vat_rate' => $c('name'), 'type' => $c('type')->text(), 'scheme' => $c('scheme'), 'rate' => $c('rate')->number(),
            'parts' => new SortValue("CASE WHEN parts = 0 THEN 'No' WHEN parts_type = 'service' THEN 'Job Cards' WHEN parts_type = 'retail' THEN 'Retail' ELSE 'Parts' END"),
            'include_in_tax_report' => $c('include_in_tax_report'), 'status' => $c('status')->text(), 'usage_count' => new SortValue($usage), 'locked' => new SortValue('('.$usage.') > 0')];
    }

    private function customValue(Builder $query, string $listing, string $key): ?SortValue
    {
        if (! preg_match('/^custom_field_(\d+)$/D', $key, $matches) || ! $this->registry->exists($listing)) {
            return null;
        }
        $field = CustomField::query()->where('dealer_id', $this->context->id())->where('status', 'active')->find($matches[1]);
        if (! $field || $this->registry->canonicalKey($field->section) !== $listing) {
            return null;
        }
        $value = match ($listing) {
            'vehicles', 'parts' => SortValue::relation($query, 'extra', 'custom'),
            'contacts', 'leads' => SortValue::column($query, 'custom'),
            default => new SortValue('NULL'),
        };
        $value = $value?->json($query, $field->name);

        return $value && in_array($field->type, ['number', 'numeric'], true) ? $value->number() : $value;
    }

    private function extraKeys(string $listing): array
    {
        return match ($listing) {
            'job_cards' => ['wip'],
            'costs' => ['name', 'category', 'default_amount', 'vat_rate', 'xero_code', 'status', 'usage_count'],
            'overheads' => ['document', 'contact', 'date', 'net_total', 'vat_total', 'gross_total', 'status', 'xero', 'reference'],
            'financial_documents' => ['document', 'counterparty', 'source', 'document_date', 'net_total', 'vat_total', 'gross_total', 'xero_status'],
            'invoice_sources' => ['record', 'document', 'name', 'registration', 'make', 'model', 'reference', 'date', 'amount', 'status', 'completed_by', 'completed_date', 'xero', 'line_count'],
            'admin_dealers' => ['dealer', 'plan', 'subscription', 'users', 'status'],
            'admin_models' => ['model', 'motorcheck', 'vehicles', 'status'],
            'uploader' => ['vehicle', 'colour', 'odometer', 'retail_price', 'key_location', 'advertise'],
            'reports' => ['title', 'section_label', 'created_by', 'status'],
            default => [],
        };
    }
}
