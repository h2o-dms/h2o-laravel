<?php

namespace App\Reports;

use App\Models\Cost;
use App\Models\CustomField;
use Illuminate\Support\Str;

final class ReportCatalog
{
    /** @var array<string, array<int, array<string, mixed>>> */
    private array $fieldCache = [];

    /** @return array<int, array<string, mixed>> */
    public function fields(ReportSection $section, int $dealerId): array
    {
        $cacheKey = $dealerId.'|'.$section->value;
        if (isset($this->fieldCache[$cacheKey])) {
            return $this->fieldCache[$cacheKey];
        }

        $fields = match ($section) {
            ReportSection::SoldVehicles => $this->soldVehicleFields(),
            ReportSection::Stock => $this->stockFields(),
            ReportSection::StockNumber => $this->stockNumberFields(),
            ReportSection::JobCards => $this->jobCardFields(),
            ReportSection::Parts => $this->partFields(),
            ReportSection::Contacts => $this->contactFields(),
            ReportSection::SalesDatabase => $this->salesDatabaseFields(),
            ReportSection::AfterSalesDatabase => $this->afterSalesDatabaseFields(),
            ReportSection::Attendance => $this->attendanceFields(),
            ReportSection::Tax => $this->taxFields(),
        };

        if (in_array($section, [ReportSection::Stock, ReportSection::SoldVehicles], true)) {
            $fields = [...$fields, ...$this->costFields($dealerId), ...$this->customFields($section, $dealerId)];
        }

        if ($section === ReportSection::JobCards) {
            $fields = [...$fields, ...$this->jobCardCostFields($dealerId)];
        }

        if (in_array($section, [ReportSection::Contacts, ReportSection::SalesDatabase, ReportSection::AfterSalesDatabase, ReportSection::Parts], true)) {
            $fields = [...$fields, ...$this->customFields($section, $dealerId)];
        }

        return $this->fieldCache[$cacheKey] = collect($fields)->unique('key')->values()->all();
    }

    /** @return array<string, array<string, mixed>> */
    public function keyed(ReportSection $section, int $dealerId): array
    {
        return collect($this->fields($section, $dealerId))->keyBy('key')->all();
    }

    /** @return array<string, mixed>|null */
    public function resolve(ReportSection $section, int $dealerId, string $identifier): ?array
    {
        $fields = collect($this->fields($section, $dealerId));
        $exact = $fields->first(function (array $field) use ($identifier): bool {
            return collect([$field['key'], $field['label'], ...($field['aliases'] ?? [])])
                ->contains(fn (string $name): bool => $name === $identifier);
        });

        if ($exact) {
            return $exact;
        }

        $normalized = $this->normalize($identifier);

        return $fields->first(function (array $field) use ($normalized): bool {
            $names = [$field['key'], $field['label'], ...($field['aliases'] ?? [])];

            return collect($names)->contains(fn (string $name): bool => $this->normalize($name) === $normalized);
        });
    }

    /** @return array<int, array<string, mixed>> */
    private function soldVehicleFields(): array
    {
        return [
            $this->field('sale_date', 'Date Sold', 'Sale', 'date', 's.date', ['Sale Date']),
            $this->field('sale_status', 'Sale Status', 'Sale', 'text', 's.status', ['Status']),
            $this->field('delivery_date', 'Delivery Date', 'Sale', 'date', 's.expected_date'),
            $this->field('salesperson', 'Salesperson', 'Sale', 'text', 's.salesperson_id', ['Sales Person']),
            $this->field('customer', 'Customer', 'Customer', 'text', 's.customer_name', ['Name', 'Name/Company']),
            $this->field('customer_first_name', 'First Name', 'Customer', 'text', 'customer.first_name'),
            $this->field('customer_last_name', 'Last Name', 'Customer', 'text', 'customer.last_name'),
            $this->field('customer_email', 'Customer Email', 'Customer', 'text', 'customer.email', ['Email']),
            $this->field('customer_mobile', 'Customer Mobile', 'Customer', 'text', 'customer.mobile', ['Mobile', 'Mobile Number', 'Phone Number']),
            $this->field('customer_address', 'Address', 'Customer', 'text'),
            $this->field('customer_address_line_1', 'Address Line 1', 'Customer', 'text'),
            $this->field('customer_address_line_2', 'Address Line 2', 'Customer', 'text'),
            $this->field('customer_county', 'County', 'Customer', 'text'),
            $this->field('customer_postcode', 'Postcode', 'Customer', 'text'),
            $this->field('company_location', 'Company Location', 'Customer', 'text', 'se.company'),
            $this->field('stock_number', 'Vehicle Stock Number', 'Vehicle Details', 'number', 'v.stock_number', ['Stock Number']),
            $this->field('registration', 'Vehicle Registration Number', 'Vehicle Details', 'text', 'v.registration', ['Registration']),
            $this->field('original_registration', 'Original Registration', 'Vehicle Details', 'text', null, ['original registration']),
            $this->field('chassis', 'Chassis', 'Vehicle Details', 'text', 'v.chassis'),
            $this->field('reg_book', 'Reg Book Number', 'Vehicle Details', 'text', 'v.reg_book'),
            $this->field('make', 'Make', 'Vehicle Details', 'text', 'v.make_name'),
            $this->field('model', 'Model', 'Vehicle Details', 'text', 'v.model_name'),
            $this->field('derivative', 'Derivative', 'Vehicle Details', 'text', 'v.trim', ['Trim']),
            $this->field('vehicle_type', 'Vehicle Type', 'Vehicle Details', 'text', 'vt.name', ['Type']),
            $this->field('vehicle_type_id', 'Vehicle Category', 'Vehicle Details', 'number', 'v.type_id'),
            $this->field('stock_list', 'Stock List', 'Vehicle Details', 'text', 'cat.name'),
            $this->field('vehicle_year', 'Car Year', 'Vehicle Details', 'number', 've.year', ['Year', 'Year (Vehicle)']),
            $this->field('first_registration_date', 'Date of First Reg', 'Vehicle Details', 'date', 've.first_reg'),
            $this->field('fuel_type', 'Fuel Type', 'Vehicle Details', 'text', 've.fuel', ['Fuel Type (Web)']),
            $this->field('engine_cc', 'Engine CC', 'Vehicle Details', 'text', 've.engine'),
            $this->field('emissions', 'Co2 Emissions', 'Vehicle Details', 'text', 've.emissions'),
            $this->field('body_type', 'Body Type', 'Vehicle Details', 'text', 've.body'),
            $this->field('transmission', 'Transmission', 'Vehicle Details', 'text', 've.transmission'),
            $this->field('colour', 'Colour', 'Vehicle Details', 'text', 've.colour'),
            $this->field('odometer', 'Odometer', 'Vehicle Details', 'number', 've.odometer'),
            $this->field('nct_expiry', 'NCT Expiry', 'Vehicle Details', 'date', 've.nct_expiry'),
            $this->field('price_checker_days', 'Price Checker Days', 'Vehicle Details', 'number', null),
            $this->field('imported', 'Imported', 'Vehicle Details', 'boolean', 've.imported'),
            $this->field('vehicle_status', 'Vehicle Status', 'Vehicle Details', 'text', 'v.status', ['Status (Vehicle)']),
            $this->field('sticker_price', 'Retail Price (Vehicle)', 'Vehicle Details', 'money', 'v.sticker_price', ['Retail Price']),
            $this->field('ready_for_sale', 'Ready for Sale', 'Vehicle Details', 'boolean', 'v.ready_for_sale'),
            $this->field('key_location', 'Key Location', 'Vehicle Details', 'text', 've.key_location_text'),
            $this->field('date_purchased', 'Date Purchased', 'Purchase & Cost Details', 'date', 'v.date_bought', ['Purchase Date', 'Date Purchased (Vehicle)']),
            $this->field('supplier', 'Supplier', 'Purchase & Cost Details', 'text', 'v.supplier_name'),
            $this->field('purchase_net', 'Purchase Price Excluding VAT', 'Purchase & Cost Details', 'money', 'COALESCE(sf.purchase_net, v.purchase_price - v.vat)', ['Cost of vehicle Excluding Taxes', 'Purchase Price Excluding VAT (Purchase & Costs)']),
            $this->field('purchase_vat', 'Purchase VAT', 'Purchase & Cost Details', 'money', 'COALESCE(sf.purchase_vat, v.vat)', ['Purchase VAT Content', 'Purchase VAT Content (Accounting Details)']),
            $this->field('purchase_gross', 'Purchase Price Including VAT', 'Purchase & Cost Details', 'money', 'COALESCE(sf.purchase_gross, v.purchase_price)', ['Cost of vehicle Including Taxes', 'Purchase Price Including VAT (Purchase & Costs)']),
            $this->field('purchase_vat_type', 'Purchase VAT Type', 'Purchase & Cost Details', 'text', 'purchase_vat.name', ['Purchase Vat type']),
            $this->field('warranty_cost_net', 'Warranty Cost Excluding VAT', 'Purchase & Cost Details', 'money', 'COALESCE(sf.warranty_cost_net, 0)', ['Warranty']),
            $this->field('administration_cost_net', 'Administration Cost Excluding VAT', 'Purchase & Cost Details', 'money', 'COALESCE(sf.administration_cost_net, 0)', ['Administration']),
            $this->field('reconditioning_cost_net', 'Reconditioning Cost Excluding VAT', 'Purchase & Cost Details', 'money', 'COALESCE(sf.reconditioning_cost_net, 0)', ['Reconditioning']),
            $this->field('aftersales_cost_net', 'Service Aftersales Cost Excluding VAT', 'Purchase & Cost Details', 'money', 'COALESCE(sf.aftersales_cost_net, 0)', ['Service Aftersales']),
            $this->field('parts_cost_net', 'Parts Cost Excluding VAT', 'Purchase & Cost Details', 'money', 'COALESCE(sf.parts_cost_net, s.parts)', ['Parts Excl VAT']),
            $this->field('parts_cost_gross', 'Parts Cost Including VAT', 'Purchase & Cost Details', 'money', 'COALESCE(sf.parts_cost_gross, s.parts + s.parts_vat)', ['Parts Incl VAT']),
            $this->field('taxes_and_charges_net', 'Taxes and Charges Excluding VAT', 'Purchase & Cost Details', 'money', 'COALESCE(sf.taxes_and_charges_net, 0)', ['Taxes', 'Taxes & Charges', 'Taxes &amp; Charges']),
            $this->field('other_cost_net', 'Other Cost Excluding VAT', 'Purchase & Cost Details', 'money', 'COALESCE(sf.other_cost_net, 0)', ['Other Costs']),
            $this->field('total_cost_net', 'Total Cost Excluding VAT', 'Purchase & Cost Details', 'money', 'COALESCE(sf.total_cost_net, s.costs + s.parts)', ['Total Costs Ex VAT', 'Costs']),
            $this->field('total_cost_vat', 'Total Cost VAT', 'Purchase & Cost Details', 'money', 'COALESCE(sf.total_cost_vat, s.costs_vat + s.parts_vat)', ['VAT Content in Costs']),
            $this->field('total_cost_gross', 'Total Cost Including VAT', 'Purchase & Cost Details', 'money', 'COALESCE(sf.total_cost_gross, s.costs + s.parts + s.costs_vat + s.parts_vat)', ['Total Costs Inc VAT & Taxes', 'Total Inc Tax & Charges', 'Vehicle Costs total including VAT']),
            $this->field('sale_charges_net', 'Sale Additions Excluding VAT', 'Invoice Details', 'money', 'COALESCE(sf.sale_charges_net, 0)'),
            $this->field('sale_charges_vat', 'Sale Additions VAT', 'Invoice Details', 'money', 'COALESCE(sf.sale_charges_vat, 0)'),
            $this->field('sale_charges_gross', 'Sale Additions Including VAT', 'Invoice Details', 'money', 'COALESCE(sf.sale_charges_gross, 0)'),
            $this->field('invoice_net', 'Invoice Price Ex Tax', 'Invoice Details', 'money', 'COALESCE(sf.invoice_net, s.net_invoice)', ['Invoice Price Ex Tax (Invoice Details)']),
            $this->field('invoice_vat', 'Invoice VAT', 'Invoice Details', 'money', 'COALESCE(sf.invoice_vat, s.vat)'),
            $this->field('invoice_gross', 'Invoice Price', 'Invoice Details', 'money', 'COALESCE(sf.invoice_gross, s.net_invoice + s.vat, s.retail_price)', ['Sale Price']),
            $this->field('warranty_expiry', 'Warranty Date', 'Invoice Details', 'date', 'se.warranty_expiry'),
            $this->field('vat_scheme', 'VAT Scheme', 'Invoice Details', 'text', 'COALESCE(sf.vat_scheme, se.vat_scheme)'),
            $this->field('sale_vat_rate', 'Sale VAT Rate', 'Invoice Details', 'percentage', 'sf.sale_vat_rate'),
            $this->field('sale_vat_type', 'Sale VAT Type', 'Invoice Details', 'text', 'sale_vat.name'),
            $this->field('margin_vat_rate', 'Margin VAT Rate', 'Invoice Details', 'percentage', 'sf.margin_vat_rate'),
            $this->field('accounting_vat_payable', 'Accounting VAT Payable', 'Accounting Details', 'money', 'sf.vehicle_output_vat', ['Accounting VAT Payable (Accounting Details)']),
            $this->field('accounting_gross_profit', 'Accounting Gross Profit', 'Accounting Details', 'money', 'COALESCE(sf.accounting_gross_profit, s.gross_profit)', ['Gross Profit', 'Accounting Gross Profit (Accounting Details)']),
            $this->field('accounting_gross_profit_percent', 'Accounting Gross Profit %', 'Accounting Details', 'percentage'),
            $this->field('accounting_net_profit', 'Accounting Net Profit', 'Accounting Details', 'money', 'COALESCE(sf.accounting_net_profit, s.gross_net_profit)', ['Net Profit', 'Accounting Net profit (Accounting Details)']),
            $this->field('accounting_net_profit_percent', 'Accounting Net Profit %', 'Accounting Details', 'percentage'),
            $this->field('actual_net_profit', 'Actual Net Profit', 'Accounting Details', 'money', 'COALESCE(sf.actual_net_profit, s.net_profit)', ['Actual Net Profit (Invoice Details)']),
            $this->field('actual_net_profit_percent', 'Actual Net Profit %', 'Accounting Details', 'percentage', null),
            $this->field('finance_subsidy', 'Finance Subsidy', 'Accounting Details', 'money', 'COALESCE(sf.finance_subsidy, s.finance_subsidy)'),
            $this->field('profit_including_finance_subsidy', 'Profit Including Finance Subsidy', 'Accounting Details', 'money', 'COALESCE(sf.profit_including_finance_subsidy, s.net_profit + s.finance_subsidy)'),
            $this->field('discount', 'Discount', 'Invoice Details', 'money', 's.discount'),
            $this->field('trade_in', 'Trade In', 'Invoice Details', 'text'),
            $this->field('trade_in_make', 'Trade In Make', 'Trade In Details', 'text'),
            $this->field('trade_in_model', 'Trade In Model', 'Trade In Details', 'text'),
            $this->field('trade_in_registration', 'Trade In Registration Number', 'Trade In Details', 'text'),
            $this->field('trade_in_purchase_price', 'Trade In Purchase Price', 'Trade In Details', 'money'),
            $this->field('trade_in_stock_number', 'Trade In Stock Number', 'Trade In Details', 'number'),
            $this->field('days_in_stock', 'Days In Stock', 'Accounting Details', 'number', 's.days', ['Days In Stock (Vehicle)']),
            $this->field('total_excluding_taxes', 'Total Excl Tax & Charges', 'Purchase & Cost Details', 'money'),
            $this->field('payment_method', 'Payment Method', 'Finance', 'text', 'pp.name'),
            $this->field('total_payment_amount', 'Total Payment Amount', 'Finance', 'money', null),
            $this->field('balance_due', 'Balance Due', 'Finance', 'money', null),
            $this->field('repayment', 'Repayment', 'Finance', 'money', null),
            $this->field('term', 'Term', 'Finance', 'text', null),
            $this->field('settlement', 'Settlement', 'Finance', 'money', null),
            $this->field('settlement_notes', 'Settlement Notes', 'Finance', 'text', null),
            $this->field('finance_type', 'Finance Type', 'Finance', 'text', null),
            $this->field('apr', 'APR %', 'Finance', 'percentage', null),
            $this->field('buy_back', 'Buy Back', 'Finance', 'money', null),
            $this->field('cash_deposit', 'Cash Deposit', 'Finance', 'money', null),
            $this->field('bank_reference_number', 'Bank Reference Number', 'Finance', 'text', null),
            $this->field('xero_id', 'Xero ID', 'Accounting Details', 'text', 's.xero_id'),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function stockFields(): array
    {
        return [
            $this->field('current_stock_date', 'Current Stock Date', 'Filters', 'date', null, [], ['selectable' => false, 'special_rule' => true]),
            $this->field('stock_number', 'Vehicle Stock Number', 'Vehicle Details', 'number', 'v.stock_number', ['Stock Number']),
            $this->field('registration', 'Vehicle Registration Number', 'Vehicle Details', 'text', 'v.registration', ['Registration']),
            $this->field('original_registration', 'Original Registration', 'Vehicle Details', 'text', null, ['original registration']),
            $this->field('chassis', 'Chassis', 'Vehicle Details', 'text', 'v.chassis'),
            $this->field('reg_book', 'Reg Book Number', 'Vehicle Details', 'text', 'v.reg_book'),
            $this->field('make', 'Make', 'Vehicle Details', 'text', 'v.make_name'),
            $this->field('model', 'Model', 'Vehicle Details', 'text', 'v.model_name'),
            $this->field('derivative', 'Derivative', 'Vehicle Details', 'text', 'v.trim', ['Trim']),
            $this->field('vehicle_status', 'Vehicle Status', 'Vehicle Details', 'text', 'v.status', ['Status', 'Status (Vehicle)'], ['special_rule' => true]),
            $this->field('vehicle_type', 'Vehicle Type', 'Vehicle Details', 'text', 'vt.name', ['Type']),
            $this->field('vehicle_type_id', 'Vehicle Category', 'Vehicle Details', 'number', 'v.type_id'),
            $this->field('stock_list', 'Stock List', 'Vehicle Details', 'text', 'cat.name'),
            $this->field('date_purchased', 'Date Purchased', 'Purchase & Cost Details', 'date', 'v.date_bought', ['Purchase Date', 'Date Purchased (Vehicle)']),
            $this->field('original_purchase_date', 'Original Purchase Date', 'Purchase & Cost Details', 'date'),
            $this->field('first_registration_date', 'Date of First Reg', 'Vehicle Details', 'date', 've.first_reg'),
            $this->field('vehicle_year', 'Car Year', 'Vehicle Details', 'number', 've.year', ['Year', 'Year (Vehicle)']),
            $this->field('colour', 'Colour', 'Vehicle Details', 'text', 've.colour'),
            $this->field('fuel_type', 'Fuel Type', 'Vehicle Details', 'text', 've.fuel'),
            $this->field('engine_cc', 'Engine CC', 'Vehicle Details', 'text', 've.engine'),
            $this->field('emissions', 'Co2 Emissions', 'Vehicle Details', 'text', 've.emissions'),
            $this->field('body_type', 'Body Type', 'Vehicle Details', 'text', 've.body'),
            $this->field('transmission', 'Transmission', 'Vehicle Details', 'text', 've.transmission'),
            $this->field('odometer', 'Odometer', 'Vehicle Details', 'number', 've.odometer'),
            $this->field('odometer_unit', 'Odometer Unit', 'Vehicle Details', 'text', 've.odometer_type'),
            $this->field('nct_expiry', 'NCT Expiry', 'Vehicle Details', 'date', 've.nct_expiry'),
            $this->field('trade_in', 'Trade In', 'Vehicle Details', 'boolean', 've.trade_in'),
            $this->field('supplier', 'Supplier', 'Purchase & Cost Details', 'text', 'v.supplier_name'),
            $this->field('purchase_net', 'Purchase Price Excluding VAT', 'Purchase & Cost Details', 'money', null, ['Cost of vehicle Excluding Taxes', 'Purchase Price Excluding VAT (Purchase & Costs)', 'Purchase Price Excl Cat', 'Purchase price excl Vat']),
            $this->field('purchase_vat', 'Purchase VAT Content', 'Purchase & Cost Details', 'money', 'v.vat', ['Purchase VAT', 'VAT Content in Purchase', 'Purchase VAT Content (Accounting Details)']),
            $this->field('purchase_vat_type', 'Purchase VAT Type', 'Purchase & Cost Details', 'text', 'purchase_vat.name', ['Purchase Vat type']),
            $this->field('purchase_gross', 'Purchase Price Including VAT', 'Purchase & Cost Details', 'money', 'v.purchase_price', ['Purchase Price', 'Cost of vehicle Including Taxes', 'Purchase Price Including VAT (Purchase & Costs)', 'Purchase price in vat']),
            $this->field('total_cost_net', 'Total Costs Ex VAT', 'Purchase & Cost Details', 'money', 'v.total_cost', ['Total Cost Excluding VAT']),
            $this->field('total_cost_vat', 'VAT Content in Costs', 'Purchase & Cost Details', 'money'),
            $this->field('total_cost_gross', 'Total Costs Inc VAT & Taxes', 'Purchase & Cost Details', 'money', 'v.total_cost_inc_vat', ['Vehicle Costs total including VAT']),
            $this->field('taxes_and_charges_net', 'Taxes and Charges Excluding VAT', 'Purchase & Cost Details', 'money', null, ['Taxes & Charges', 'Taxes &amp; Charges']),
            $this->field('total_excluding_taxes', 'Total Excl Tax & Charges', 'Purchase & Cost Details', 'money'),
            $this->field('total_including_taxes', 'Total Inc Tax & Charges', 'Purchase & Cost Details', 'money'),
            $this->field('warranty_cost_net', 'Warranty Cost Excluding VAT', 'Purchase & Cost Details', 'money', null, ['Warranty']),
            $this->field('administration_cost_net', 'Administration Cost Excluding VAT', 'Purchase & Cost Details', 'money', null, ['Administration']),
            $this->field('reconditioning_cost_net', 'Reconditioning Cost Excluding VAT', 'Purchase & Cost Details', 'money', null, ['Reconditioning']),
            $this->field('aftersales_cost_net', 'Service Aftersales Cost Excluding VAT', 'Purchase & Cost Details', 'money', null, ['Service Aftersales']),
            $this->field('parts_cost_net', 'Parts Cost Excluding VAT', 'Purchase & Cost Details', 'money', null, ['Parts Excl VAT']),
            $this->field('parts_cost_gross', 'Parts Cost Including VAT', 'Purchase & Cost Details', 'money', null, ['Parts Incl VAT']),
            $this->field('vehicle_equity', 'Vehicle Equity', 'Purchase & Cost Details', 'money'),
            $this->field('margin', 'Margin', 'Purchase & Cost Details', 'money'),
            $this->field('sticker_price', 'Retail Price (Vehicle)', 'Sale Details', 'money', 'v.sticker_price', ['Sticker Price', 'Current Retail Price', 'Retail Price']),
            $this->field('current_retail_price_date', 'Current Retail Price Date', 'Sale Details', 'date'),
            $this->field('last_retail_price', 'Last Retail Price', 'Sale Details', 'money'),
            $this->field('last_retail_price_date', 'Last Retail Price Date', 'Sale Details', 'date'),
            $this->field('original_retail_price', 'Original Retail Price', 'Sale Details', 'money'),
            $this->field('original_retail_price_date', 'Original Retail Price Date', 'Sale Details', 'date'),
            $this->field('salesperson', 'Selling Staff Member', 'Sale Details', 'text', 'u.name', ['Salesperson']),
            $this->field('potential_customer', 'Potential Customer Name', 'Sale Details', 'text', 'pending_sale.customer_name', ['Customer Name']),
            $this->field('delivery_date', 'Delivery Date', 'Sale Details', 'date', 'pending_sale.expected_date'),
            $this->field('payment_method', 'Payment Method', 'Sale Details', 'text', 'pending_payment.name'),
            $this->field('ready_for_sale', 'Ready for Sale', 'Sale Details', 'boolean', 'v.ready_for_sale', ['Marked Ready for Sale']),
            $this->field('advertised', 'Advertised', 'Sale Details', 'boolean', 've.advertise'),
            $this->field('price_checker', 'Price Checker', 'Sale Details', 'text', 've.price_check'),
            $this->field('price_checker_days', 'Price Checker Days', 'Sale Details', 'number'),
            $this->field('days_in_stock', 'Days In Stock', 'Sale Details', 'number', null, ['Days In Stock (Vehicle)']),
            $this->field('stocking_balance', 'Stocking Balance', 'Purchase & Cost Details', 'money', 've.stocking_balance'),
            $this->field('key_location', 'Key Location', 'Vehicle Details', 'text', 've.key_location_text'),
            $this->field('imported', 'Imported', 'Vehicle Details', 'boolean', 've.imported'),
            $this->field('xero_id', 'Xero ID', 'Accounting Details', 'text', 'v.xero_id'),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function stockNumberFields(): array
    {
        return [
            $this->field('purchase_date_range', 'Purchase Date - Vehicle', 'Filters', 'date', null, [], ['selectable' => false, 'special_rule' => true]),
            $this->field('stock_number', 'Stock Number', 'Vehicle', 'number', 'v.stock_number', ['Vehicle Stock Number']),
            $this->field('registration', 'Registration Number', 'Vehicle', 'text', 'v.registration', ['Vehicle Registration Number', 'Registration']),
            $this->field('original_registration', 'Original Registration', 'Vehicle', 'text', null, ['original registration']),
            $this->field('chassis', 'Chassis', 'Vehicle', 'text', 'v.chassis'),
            $this->field('colour', 'Colour', 'Vehicle', 'text', 've.colour'),
            $this->field('make', 'Make', 'Vehicle', 'text', 'v.make_name'),
            $this->field('model', 'Model', 'Vehicle', 'text', 'v.model_name'),
            $this->field('derivative', 'Derivative', 'Vehicle', 'text', 'v.trim'),
            $this->field('vehicle_year', 'Car Year', 'Vehicle', 'number', 've.year', ['Year']),
            $this->field('vehicle_type', 'Vehicle Type', 'Vehicle', 'text', 'vt.name'),
            $this->field('vehicle_type_id', 'Vehicle Category', 'Vehicle', 'number', 'v.type_id'),
            $this->field('vehicle_status', 'Vehicle Status', 'Vehicle', 'text', null, ['Status (Vehicle)'], ['special_rule' => true]),
            $this->field('date_purchased', 'Date Purchased', 'Purchase', 'date', 'v.date_bought', ['Purchase Date']),
            $this->field('original_purchase_date', 'Original Purchase Date', 'Purchase', 'date', null),
            $this->field('days_in_stock', 'Days In Stock', 'Purchase', 'number'),
            $this->field('imported', 'Imported', 'Purchase', 'boolean', 've.imported'),
            $this->field('supplier', 'Supplier', 'Purchase', 'text', 'v.supplier_name'),
            $this->field('purchase_vat_type', 'Purchase VAT Type', 'Purchase', 'text', 'purchase_vat.name', ['Purchase Vat type']),
            $this->field('purchase_net', 'Purchase Price Excluding VAT', 'Purchase', 'money', null, ['Purchase price excl Vat', 'Purchase Price Excl Cat']),
            $this->field('purchase_gross', 'Purchase Price Including VAT', 'Purchase', 'money', 'v.purchase_price', ['Purchase price in vat']),
            $this->field('vehicle_equity', 'Vehicle Equity', 'Purchase', 'money'),
            $this->field('sale_date', 'Date Sold', 'Sale', 'date', 's.date'),
            $this->field('invoice_net', 'Invoice Price Ex Tax', 'Sale', 'money', null, ['Invoice price ex vat']),
            $this->field('invoice_gross', 'Invoice Price', 'Sale', 'money', null, ['Invoice price']),
            $this->field('customer', 'Name/Company', 'Sale', 'text', 's.customer_name', ['Customer']),
            $this->field('salesperson', 'Sales Person', 'Sale', 'text', null, ['Salesperson']),
            $this->field('sale_vat_type', 'Sales VAT Type', 'Sale', 'text', 'sale_vat.name', ['Sales Vat type']),
            $this->field('xero_invoice_number', 'Xero Invoice Number', 'Sale', 'text', 's.xero_id', ['Xero Invoice number']),
            $this->field('price_checker_days', 'Price Checker Days', 'Vehicle', 'number'),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function jobCardFields(): array
    {
        return [
            $this->field('job_number', 'Job Card Number', 'Job Card', 'number', 'j.number', ['Job Number', 'Job Card No.', 'Number (Jobcard)']),
            $this->field('job_date', 'Job Date', 'Job Card', 'date', 'j.date', ['Date', 'Date (Jobcard)']),
            $this->field('job_status', 'Job Status', 'Job Card', 'text', 'j.status', ['Status', 'Status (Jobcard)']),
            $this->field('work_category', 'Closed Pipeline', 'Job Card', 'text', 'wc.name', ['Job Type', 'Type', 'Type (Jobcard)'], ['special_rule' => true]),
            $this->field('pipeline', 'Pipeline', 'Job Card', 'text', 'p.name', ['Pipeline (Jobcard)']),
            $this->field('technician', 'Technician', 'Job Card', 'text', null, [], ['special_rule' => true]),
            $this->field('created_by', 'Created By', 'Job Card', 'text', 'j.created_by', ['Created by']),
            $this->field('approved_by', 'Approved By', 'Job Card', 'text', 'approved.name'),
            $this->field('submitted_by', 'Sent to Approval By', 'Job Card', 'text', 'submitted.name', ['Sent to approval by']),
            $this->field('priority', 'Priority', 'Job Card', 'number', 'j.priority'),
            $this->field('reference', 'Reference', 'Job Card', 'text', 'je.reference'),
            $this->field('customer', 'Customer', 'Customer', 'text', 'j.contact_name', ['Name', 'Name (Contact)', 'Reg/Name', 'Reg/Name (Contact)']),
            $this->field('customer_email', 'Customer Email', 'Customer', 'text', 'j.contact_email'),
            $this->field('customer_phone', 'Customer Phone', 'Customer', 'text', 'j.contact_phone', ['Customer Phone Number', 'Phone Number']),
            $this->field('registration', 'Vehicle Registration Number', 'Vehicle', 'text', 'j.registration', ['Registration', 'Registration (Jobcard)']),
            $this->field('make', 'Make', 'Vehicle', 'text', 'j.vehicle_make'),
            $this->field('model', 'Model', 'Vehicle', 'text', 'j.vehicle_model'),
            $this->field('derivative', 'Derivative', 'Vehicle', 'text', 'j.vehicle_trim'),
            $this->field('chassis', 'Chassis', 'Vehicle', 'text', 'j.vehicle_vin'),
            $this->field('engine_cc', 'Engine CC', 'Vehicle', 'text', 'j.vehicle_engine'),
            $this->field('fuel_type', 'Fuel Type', 'Vehicle', 'text', 'j.vehicle_fuel'),
            $this->field('date_first_registered', 'Date First Registered', 'Vehicle', 'date', 'j.date_first_reg'),
            $this->field('odometer', 'Odometer', 'Vehicle', 'number', 'je.odometer'),
            $this->field('instructions', 'Customer Instructions', 'Job Card', 'text', 'je.instructions'),
            $this->field('labour_net', 'Labour Ex VAT', 'Totals', 'money', null, ['Service Aftersales']),
            $this->field('parts_net', 'Parts Ex VAT', 'Totals', 'money', null, ['Parts ExVat', 'Part']),
            $this->field('administration_net', 'Administration', 'Cost Categories', 'money'),
            $this->field('reconditioning_net', 'Reconditioning', 'Cost Categories', 'money'),
            $this->field('warranty_net', 'Warranty', 'Cost Categories', 'money'),
            $this->field('taxes_and_charges_net', 'Taxes & Charges', 'Cost Categories', 'money', null, ['Taxes &amp; Charges']),
            $this->field('hours_sold', 'Hours Sold', 'Totals', 'hours', null, ['Quantity', 'Time (Jobcard)']),
            $this->field('hours_clocked', 'Hours Clocked', 'Totals', 'hours'),
            $this->field('productivity', 'Productivity', 'Totals', 'percentage'),
            $this->field('net_total', 'Net Total', 'Totals', 'money', null, ['Cost ExVAT', 'Cost (Jobcard)']),
            $this->field('vat_total', 'VAT Total', 'Totals', 'money', null),
            $this->field('gross_total', 'Gross Total', 'Totals', 'money', null, ['Total']),
            $this->field('xero_id', 'Xero ID', 'Accounting', 'text', 'j.xero_id', ['Xero Invoice']),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function partFields(): array
    {
        return [
            $this->field('parts_sale_date', 'Parts Sale Date', 'Filters', 'date', null, [], ['selectable' => false, 'special_rule' => true]),
            $this->field('closed_pipeline', 'Closed Pipeline', 'Filters', 'text', null, [], ['selectable' => false, 'special_rule' => true]),
            $this->field('parts_mode', 'Status parts', 'Filters', 'text', null, ['Parts Status'], ['selectable' => false, 'special_rule' => true]),
            $this->field('code', 'Part Code', 'Part', 'text', 'p.code', ['Code']),
            $this->field('name', 'Description', 'Part', 'text', 'p.name', ['Part Name', 'Name']),
            $this->field('status', 'Status', 'Part', 'text', 'p.status'),
            $this->field('stock', 'Current Stock', 'Inventory', 'number', 'p.stock', ['Stock']),
            $this->field('replacement_code', 'Replacement Code', 'Part', 'text', 'pe.replacement_code', ['Rep Code']),
            $this->field('bin_number', 'Bin', 'Inventory', 'text', 'pe.bin_number', ['Bin Number']),
            $this->field('cost_price', 'Cost Price Ex VAT', 'Pricing', 'money', 'pe.cost_price', ['Cost Price', 'Cost Price inc VAT']),
            $this->field('service_price', 'Retail Price Ex VAT', 'Pricing', 'money', 'pe.price', ['Service Price']),
            $this->field('retail_price', 'Retail Price Inc VAT', 'Pricing', 'money', 'pe.retail_price', ['Retail Price']),
            $this->field('service_vat', 'Service VAT Rate', 'Pricing', 'percentage', 'pe.service_vat', ['Service VAT']),
            $this->field('retail_vat', 'Retail VAT Rate', 'Pricing', 'percentage', 'pe.retail_vat', ['Retail VAT']),
            $this->field('xero_purchase_code', 'Xero Purchase Code', 'Accounting', 'text', 'pe.xero_p_code'),
            $this->field('xero_job_card_code', 'Xero Job Card Code', 'Accounting', 'text', 'pe.xero_s_code'),
            $this->field('xero_counter_code', 'Xero Counter Code', 'Accounting', 'text', 'pe.xero_c_code'),
            $this->field('last_sale', 'Last Sale', 'History', 'date', 'p.last_sold'),
            $this->field('last_purchase', 'Last Order', 'History', 'date', 'p.last_bought', ['Last Purchase']),
            $this->field('last_supplier', 'Last Supplier', 'History', 'text', 'supplier.name'),
            $this->field('stock_value', 'Total Current Stock Value', 'Inventory', 'money', null, ['Stock Value', 'Total Stock Value']),
            $this->field('total_sold_quantity', 'Total Sold Quantity', 'Sales History', 'number'),
            $this->field('total_sold_value', 'Total Sold Value', 'Sales History', 'money'),
            $this->field('historic_sold_quantity', 'Total Historic Sold Quantity', 'Sales History', 'number'),
            $this->field('historic_sold_value', 'Total Historic Sold Value', 'Sales History', 'money'),
            $this->field('historic_purchase_quantity', 'Total Historic Purchases Quantity', 'Purchase History', 'number', null, ['Total Purchases Quantity']),
            $this->field('historic_purchase_value', 'Total Historic Purchases Value', 'Purchase History', 'money', null, ['Total Purchases Value']),
            $this->field('booked_stock', 'Booked Stock', 'Job Cards', 'number'),
            $this->field('booked_history', 'Booked History', 'Job Cards', 'number'),
            $this->field('depreciation_rate', 'Depreciation Rate', 'Inventory', 'percentage'),
            $this->field('depreciation_cost', 'Depreciation Cost', 'Inventory', 'money'),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function contactFields(): array
    {
        return [
            $this->field('contact_id', 'Contact ID', 'Contact', 'number', 'c.id'),
            $this->field('status', 'Status', 'Contact', 'text', 'c.status', ['Contact Status']),
            $this->field('kind', 'Kind', 'Contact', 'text', 'c.kind'),
            $this->field('type', 'Type', 'Contact', 'text', 'c.type', ['Contact Type']),
            $this->field('name_company', 'Name/Company', 'Contact', 'text', null, ['Name']),
            $this->field('company', 'Company', 'Contact', 'text', 'c.name'),
            $this->field('first_name', 'First Name', 'Contact', 'text', 'c.first_name'),
            $this->field('last_name', 'Last Name', 'Contact', 'text', 'c.last_name'),
            $this->field('email', 'Email', 'Contact', 'text', 'c.email'),
            $this->field('alt_email', 'Alternate Email', 'Contact', 'text', 'c.alt_email'),
            $this->field('mobile', 'Mobile', 'Contact', 'text', 'c.mobile', ['Mobile Number']),
            $this->field('phone', 'Phone Number', 'Contact', 'text', 'c.phone_number'),
            $this->field('address', 'Address', 'Address', 'text', null),
            $this->field('address_line_1', 'Address Line 1', 'Address', 'text', null),
            $this->field('address_line_2', 'Address Line 2', 'Address', 'text', null),
            $this->field('town', 'Town', 'Address', 'text', null),
            $this->field('county', 'County', 'Address', 'text', null),
            $this->field('postcode', 'Postcode', 'Address', 'text', null),
            $this->field('country', 'Country', 'Address', 'text', null),
            $this->field('created_date', 'Created Date', 'History', 'date', 'c.created_date'),
            $this->field('last_customer_service_date', 'Last Customer Service Date', 'History', 'date', 'service.last_service_date'),
            $this->field('last_vehicle_purchase_date', 'Last Vehicle Purchase Date', 'History', 'date', 'vehicle_sale.last_vehicle_purchase_date'),
            $this->field('last_parts_purchase_date', 'Last Parts Purchase Date', 'History', 'date', 'part_sale.last_parts_purchase_date'),
            $this->field('make', 'Make', 'Latest Vehicle', 'text', 'latest_vehicle.make_name', ['Make - Customer']),
            $this->field('model', 'Model', 'Latest Vehicle', 'text', 'latest_vehicle.model_name', ['Vehicle Model']),
            $this->field('registration', 'Vehicle Registration Number', 'Latest Vehicle', 'text', 'latest_vehicle.registration'),
            $this->field('xero_id', 'Xero ID', 'Accounting', 'text', 'c.xero_id'),
            $this->field('dealer_comms', 'Dealer Communications', 'Consent', 'boolean', null, ['dealer comms']),
            $this->field('dealer_courtesy', 'Dealer Courtesy', 'Consent', 'boolean', null, ['dealer courtesy']),
            $this->field('dealer_marketing', 'Dealer Marketing', 'Consent', 'boolean', null, ['dealer marketing']),
            $this->field('dealer_promo', 'Dealer Promotions', 'Consent', 'boolean', null, ['dealer promo']),
            $this->field('dealer_sales', 'Dealer Sales', 'Consent', 'boolean', null, ['dealer sales']),
            $this->field('dealer_service', 'Dealer Service', 'Consent', 'boolean', null, ['dealer service']),
            $this->field('dealer_survey', 'Dealer Survey', 'Consent', 'boolean', null, ['dealer survey']),
            $this->field('manufacturer_comms', 'Manufacturer Communications', 'Consent', 'boolean', null, ['manufacturer comms']),
            $this->field('manufacturer_survey', 'Manufacturer Survey', 'Consent', 'boolean', null, ['manufacturer survey']),
            $this->field('manufacturer_marketing', 'Manufacturer Marketing', 'Consent', 'boolean', null, ['manufacturing marketing', 'manufacturer marketing']),
            $this->field('consent_phone', 'Phone Consent', 'Consent', 'boolean', null, ['phone']),
            $this->field('consent_post', 'Post Consent', 'Consent', 'boolean', null, ['post']),
            $this->field('consent_sms', 'SMS Consent', 'Consent', 'boolean', null, ['sms']),
            $this->field('consent_email', 'Email Consent', 'Consent', 'boolean', null, ['email']),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function salesDatabaseFields(): array
    {
        return [
            $this->field('sales_database_date', 'Sales Database Date', 'Filters', 'date', null, [], ['selectable' => false, 'special_rule' => true]),
            ...array_values(array_filter($this->contactFields(), fn (array $field): bool => ! in_array($field['key'], ['make', 'model', 'registration'], true))),
            $this->field('sale_date', 'Date Sold', 'Invoice Details', 'date', 's.date'),
            $this->field('salesperson', 'Salesperson', 'Invoice Details', 'text', 's.salesperson_id'),
            $this->field('payment_method', 'Payment Method', 'Payment Details', 'text', 'payment.name'),
            $this->field('sale_vat_type', 'Sale VAT Type', 'Invoice Details', 'text', 'sale_vat.name'),
            $this->field('vat_scheme', 'VAT Scheme', 'Invoice Details', 'text', 'COALESCE(sf.vat_scheme, se.vat_scheme)'),
            $this->field('warranty_expiry', 'Warranty Date', 'Invoice Details', 'date', 'se.warranty_expiry'),
            $this->field('invoice_net', 'Invoice Price Ex Tax', 'Invoice Details', 'money', 'COALESCE(sf.invoice_net, s.net_invoice)'),
            $this->field('invoice_gross', 'Invoice Price', 'Invoice Details', 'money', 'COALESCE(sf.invoice_gross, s.net_invoice + s.vat)'),
            $this->field('actual_net_profit', 'Actual Net Profit', 'Invoice Details', 'money', 'COALESCE(sf.actual_net_profit, s.net_profit)'),
            $this->field('finance_subsidy', 'Finance Subsidy', 'Payment Details', 'money', 'COALESCE(sf.finance_subsidy, s.finance_subsidy)'),
            $this->field('balance_due', 'Balance Due', 'Payment Details', 'money'),
            $this->field('total_payment_amount', 'Total Payment Amount', 'Payment Details', 'money'),
            $this->field('repayment', 'Repayment', 'Payment Details', 'money'),
            $this->field('term', 'Term', 'Payment Details', 'text'),
            $this->field('settlement', 'Settlement', 'Payment Details', 'money'),
            $this->field('settlement_notes', 'Settlement Notes', 'Payment Details', 'text'),
            $this->field('cash_deposit', 'Cash Deposit', 'Payment Details', 'money'),
            $this->field('bank_reference_number', 'Bank Reference Number', 'Payment Details', 'text'),
            $this->field('stock_number', 'Vehicle Stock Number', 'Vehicle Details', 'number', 'v.stock_number'),
            $this->field('stock_list', 'Stock List', 'Vehicle Details', 'text', 'cat.name'),
            $this->field('days_in_stock', 'Days In Stock', 'Vehicle Details', 'number', 's.days'),
            $this->field('chassis', 'Chassis', 'Vehicle Details', 'text', 'v.chassis'),
            $this->field('first_registration_date', 'Date of First Reg', 'Vehicle Details', 'date', 've.first_reg'),
            $this->field('original_registration', 'Original Registration', 'Vehicle Details', 'text', null, ['original registration']),
            $this->field('odometer', 'Odometer', 'Vehicle Details', 'number', 've.odometer'),
            $this->field('colour', 'Colour', 'Vehicle Details', 'text', 've.colour'),
            $this->field('fuel_type', 'Fuel Type', 'Vehicle Details', 'text', 've.fuel'),
            $this->field('engine_cc', 'Engine CC', 'Vehicle Details', 'text', 've.engine'),
            $this->field('emissions', 'Co2 Emissions', 'Vehicle Details', 'text', 've.emissions'),
            $this->field('vehicle_type', 'Vehicle Category', 'Vehicle Details', 'text', 'vt.name'),
            $this->field('body_type', 'Body Type', 'Vehicle Details', 'text', 've.body'),
            $this->field('transmission', 'Transmission', 'Vehicle Details', 'text', 've.transmission'),
            $this->field('advertised', 'Advertised', 'Vehicle Details', 'boolean', 've.advertise'),
            $this->field('reg_book', 'Reg Book Number', 'Vehicle Details', 'text', 'v.reg_book'),
            $this->field('imported', 'Imported', 'Vehicle Details', 'boolean', 've.imported'),
            $this->field('derivative', 'Derivative', 'Vehicle Details', 'text', 'v.trim'),
            $this->field('make', 'Make', 'Vehicle Details', 'text', 'v.make_name', ['Make - Customer']),
            $this->field('model', 'Model', 'Vehicle Details', 'text', 'v.model_name', ['Vehicle Model']),
            $this->field('registration', 'Vehicle Registration Number', 'Vehicle Details', 'text', 'v.registration'),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function afterSalesDatabaseFields(): array
    {
        return [
            $this->field('service_date_range', 'Date Range', 'Filters', 'date', null, [], ['selectable' => false, 'special_rule' => true]),
            $this->field('next_service_date_range', 'Next Service Due Date', 'Filters', 'date', null, [], ['selectable' => false, 'special_rule' => true]),
            $this->field('service_activity', 'Service Activity', 'Filters', 'text', null, [], ['selectable' => false, 'special_rule' => true]),
            ...array_values(array_filter($this->contactFields(), fn (array $field): bool => ! in_array($field['key'], ['make', 'model', 'registration'], true))),
            $this->field('job_number', 'Job Card Number', 'Latest Job Card', 'number', 'j.number', ['Job Card No.']),
            $this->field('job_date', 'Job Date', 'Latest Job Card', 'date', 'j.date', ['Date']),
            $this->field('job_status', 'Job Status', 'Latest Job Card', 'text', 'j.status'),
            $this->field('work_category', 'Closed Pipeline', 'Latest Job Card', 'text', 'wc.name', [], ['special_rule' => true]),
            $this->field('pipeline', 'Pipeline', 'Latest Job Card', 'text', 'pipeline.name'),
            $this->field('technician', 'Technician', 'Latest Job Card', 'text', 'tech.name'),
            $this->field('registration', 'Vehicle Registration Number', 'Latest Job Card', 'text', 'j.registration', ['Registration']),
            $this->field('make', 'Make', 'Latest Job Card', 'text', 'j.vehicle_make', ['Make - Customer']),
            $this->field('model', 'Model', 'Latest Job Card', 'text', 'j.vehicle_model', ['Vehicle Model']),
            $this->field('derivative', 'Derivative', 'Latest Job Card', 'text', 'j.vehicle_trim'),
            $this->field('chassis', 'Chassis', 'Latest Job Card', 'text', 'j.vehicle_vin'),
            $this->field('odometer', 'Odometer', 'Latest Job Card', 'number', 'je.odometer'),
            $this->field('next_service_due', 'Next Service Due', 'Latest Job Card', 'date', 'je.next_service'),
            $this->field('next_service_odometer', 'Next Service Odometer', 'Latest Job Card', 'number', 'je.next_service_odometer'),
            $this->field('reference', 'Reference', 'Latest Job Card', 'text', 'je.reference'),
            $this->field('xero_id', 'Xero Invoice', 'Latest Job Card', 'text', 'j.xero_id'),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function attendanceFields(): array
    {
        return [
            $this->field('date_range', 'Date Range', 'Filters', 'date', null, ['Job Date'], ['selectable' => false, 'special_rule' => true]),
            $this->field('job_status_filter', 'Job Status', 'Filters', 'text', null, [], ['selectable' => false, 'special_rule' => true]),
            $this->field('closed_pipeline_filter', 'Closed Pipeline', 'Filters', 'text', null, [], ['selectable' => false, 'special_rule' => true]),
            $this->field('technician', 'Technician', 'Attendance', 'text', null, [], ['special_rule' => true]),
            $this->field('hours_attended', 'Hours Attended', 'Attendance', 'hours'),
            $this->field('hours_available', 'Hours Available', 'Attendance', 'hours'),
            $this->field('holiday_hours', 'Holiday Hours', 'Attendance', 'hours'),
            $this->field('unavailable_hours', 'Unavailable Hours', 'Attendance', 'hours'),
            $this->field('hours_clocked', 'Hours Clocked', 'Performance', 'hours'),
            $this->field('hours_sold', 'Hours Sold', 'Performance', 'hours'),
            $this->field('parts_sold', 'Parts Sold', 'Parts Sold', 'money'),
            $this->field('parts_per_hour', 'Parts per Hour', 'Performance', 'money'),
            $this->field('parts_per_job_card', 'Parts per Job Card', 'Parts Sold', 'money'),
            $this->field('efficiency', 'Efficiency', 'Performance', 'percentage'),
            $this->field('utilisation', 'Utilisation', 'Performance', 'percentage'),
            $this->field('productivity', 'Productivity', 'Performance', 'percentage'),
            $this->field('opportunity_lost', 'Lost Opportunity', 'Performance', 'money', null, ['Opportunity Lost']),
            $this->field('capacity_utilisation', 'Capacity Utilisation', 'Performance', 'percentage'),
            $this->field('idle_time', 'Idle Time', 'Performance', 'hours'),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function taxFields(): array
    {
        return [
            $this->field('tax_period', 'Tax Period', 'Filters', 'date', null, ['Date Range'], ['selectable' => false, 'special_rule' => true]),
            $this->field('department_filter', 'Department', 'Filters', 'text', null, [], ['selectable' => false, 'special_rule' => true]),
            $this->field('vat_type', 'VAT Type', 'Tax Audit', 'text'),
            $this->field('transaction_date', 'Transaction Date', 'Tax Audit', 'date'),
            $this->field('reference', 'Invoice / Purchase Number', 'Tax Audit', 'text'),
            $this->field('contact', 'Contact Details', 'Tax Audit', 'text'),
            $this->field('net_amount', 'Ex Tax Amount', 'Tax Audit', 'money', null, ['Ex Tax Amount ']),
            $this->field('vat_amount', 'Tax Amount', 'Tax Audit', 'money'),
            $this->field('gross_amount', 'Inc Tax Amount', 'Tax Audit', 'money'),
            $this->field('operation', 'Business Operation', 'Tax Audit', 'text'),
            $this->field('description', 'Description', 'Tax Audit', 'text'),
            $this->field('vat_rate', 'VAT Rate', 'Tax Audit', 'percentage'),
            $this->field('included_in_tax_report', 'Included in VAT Total', 'Tax Audit', 'boolean'),
            $this->field('vehicle_category', 'Vehicle Category', 'Vehicle Details', 'text'),
            $this->field('vehicle_type', 'Vehicle Type', 'Vehicle Details', 'text'),
            $this->field('make', 'Make', 'Vehicle Details', 'text'),
            $this->field('model', 'Model', 'Vehicle Details', 'text'),
            $this->field('registration', 'Vehicle Registration Number', 'Vehicle Details', 'text'),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function costFields(int $dealerId): array
    {
        return Cost::query()->where('dealer_id', $dealerId)
            ->orderBy('category')->orderBy('name')->get()
            ->groupBy(fn (Cost $cost): string => $this->normalize((string) $cost->name).'|'.$this->normalize((string) $cost->category))
            ->map(function ($costs): array {
                /** @var Cost $cost */
                $cost = $costs->first();

                return $this->field(
                    'cost:'.$cost->getKey(),
                    $cost->name,
                    'Cost: '.($cost->category ?: 'Other'),
                    'money',
                    null,
                    $costs->pluck('description')->filter()->push($cost->name)
                        ->merge($this->legacyCostAliases($cost))->unique()->values()->all(),
                    [
                        'dynamic' => 'cost',
                        'cost_ids' => $costs->modelKeys(),
                        'selectable' => $costs->contains(fn (Cost $item): bool => $item->status !== 'deleted'),
                    ],
                );
            })->values()->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function jobCardCostFields(int $dealerId): array
    {
        return Cost::query()->where('dealer_id', $dealerId)
            ->whereNotIn('category_key', ['administration', 'warranty', 'taxes_and_charges', 'overhead', 'quote_add_on'])
            ->orderBy('category')->orderBy('name')->get()
            ->groupBy(fn (Cost $cost): string => $this->normalize((string) $cost->name).'|'.$this->normalize((string) $cost->category))
            ->map(function ($costs): array {
                /** @var Cost $cost */
                $cost = $costs->first();

                return $this->field(
                    'job_cost:'.$cost->getKey(),
                    $cost->name,
                    'Cost: '.($cost->category ?: 'Other'),
                    'money',
                    null,
                    $costs->pluck('description')->filter()->push($cost->name)
                        ->merge($this->legacyCostAliases($cost))->unique()->values()->all(),
                    [
                        'dynamic' => 'job_cost',
                        'cost_ids' => $costs->modelKeys(),
                        'selectable' => $costs->contains(fn (Cost $item): bool => $item->status !== 'deleted'),
                    ],
                );
            })->values()->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function customFields(ReportSection $section, int $dealerId): array
    {
        $sections = match ($section) {
            ReportSection::SoldVehicles => ['current stock', 'sold cars'],
            ReportSection::Stock => ['current stock'],
            ReportSection::Contacts, ReportSection::SalesDatabase, ReportSection::AfterSalesDatabase => ['contacts'],
            ReportSection::Parts => ['parts'],
            default => [],
        };

        return CustomField::query()->where('dealer_id', $dealerId)->whereIn('section', $sections)
            ->where('status', '!=', 'deleted')->orderBy('category')->orderBy('name')->get()
            ->groupBy(fn (CustomField $field): string => $this->normalize((string) $field->name))
            ->map(function ($fields): array {
                /** @var CustomField $field */
                $field = $fields->first();

                return $this->field(
                    'custom:'.$field->getKey(),
                    $field->name,
                    'Custom Fields: '.($field->category ?: 'Other'),
                    $field->type === 'date' ? 'date' : 'text',
                    null,
                    [],
                    ['dynamic' => 'custom', 'custom_name' => $field->name],
                );
            })->values()->all();
    }

    /** @return array<string, mixed> */
    private function field(
        string $key,
        string $label,
        string $group,
        string $type,
        ?string $filter = null,
        array $aliases = [],
        array $extra = [],
    ): array {
        return [
            'key' => $key,
            'label' => $label,
            'group' => $group,
            'type' => $type,
            'filter' => $filter,
            'aliases' => array_values(array_filter($aliases)),
            ...$extra,
        ];
    }

    private function normalize(string $value): string
    {
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = str_replace(['â‚¬', 'Ã¢â€šÂ¬'], '€', $value);

        return Str::of($value)->lower()->replace(['&', '%'], ['and', 'percent'])
            ->replaceMatches('/[^a-z0-9]+/', ' ')->squish()->toString();
    }

    /** @return array<int, string> */
    private function legacyCostAliases(Cost $cost): array
    {
        return match (((int) $cost->dealer_id).'|'.$this->normalize((string) $cost->name)) {
            '11|1 manufacturer support' => ['2025 Manufacturer Support'],
            '11|pdi new vehicle' => ['PDI + KEC Valeting', 'PDI  + KEC Valeting'],
            '11|74 84 labour' => ['â‚¬69.30 Labour', '€69.30 Labour'],
            '67|pdi charge sz vitara' => ['PDI Charge - SZ PRE-DELIVERY INSPECT'],
            '67|pdi charge pre delivery inspect' => ['PDI Charge - Swift - PRE-DELIVERY INSPECT'],
            default => [],
        };
    }
}
