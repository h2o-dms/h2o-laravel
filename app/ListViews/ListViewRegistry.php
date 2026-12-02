<?php

namespace App\ListViews;

use Illuminate\Support\Str;
use InvalidArgumentException;

final class ListViewRegistry
{
    /**
     * @return array<string, array{
     *     label:string,
     *     default_columns:array<int, string>,
     *     columns:array<int, array{key:string, label:string, group:string, aliases?:array<int, string>}>
     * }>
     */
    public function definitions(): array
    {
        return [
            'vehicles' => [
                'label' => 'Current Stock',
                'default_columns' => ['vehicle', 'status', 'price_checker', 'category', 'mileage', 'retail_price', 'purchased'],
                'columns' => [
                    $this->column('vehicle', 'Vehicle', 'Vehicle'),
                    $this->column('stock_number', 'Stock number', 'Vehicle', ['Stock', 'Vehicle Stock Number']),
                    $this->column('registration', 'Registration', 'Vehicle', ['Vehicle Registration Number']),
                    $this->column('chassis', 'Chassis', 'Vehicle'),
                    $this->column('make', 'Make', 'Vehicle'),
                    $this->column('model', 'Model', 'Vehicle'),
                    $this->column('trim', 'Derivative', 'Vehicle', ['Trim']),
                    $this->column('year', 'Year', 'Vehicle', ['Car Year']),
                    $this->column('status', 'Status', 'Stock', ['Status (Vehicle)']),
                    $this->column('price_checker', 'Price checker', 'Stock', ['Price Checker']),
                    $this->column('category', 'Vehicle category', 'Stock', ['Vehicle Category']),
                    $this->column('stock_list', 'Stock list', 'Stock', ['Stock List']),
                    $this->column('colour', 'Colour', 'Vehicle'),
                    $this->column('fuel', 'Fuel', 'Vehicle'),
                    $this->column('mileage', 'Mileage', 'Vehicle', ['Odometer']),
                    $this->column('ready_for_sale', 'Ready for sale', 'Stock', ['Ready For Sale']),
                    $this->column('advertise', 'Advertised', 'Stock', ['Advertisement']),
                    $this->column('retail_price', 'Retail price', 'Financial', ['Retail Price (Vehicle)']),
                    $this->column('purchase_price', 'Purchase price', 'Financial', ['Price']),
                    $this->column('vat', 'VAT', 'Financial'),
                    $this->column('total_cost', 'Total cost', 'Financial', ['All Costs']),
                    $this->column('supplier', 'Supplier', 'Purchase'),
                    $this->column('supplier_reference', 'Supplier Reference', 'Purchase', ['vehicleSupplierReference']),
                    $this->column('purchased', 'Date purchased', 'Purchase', ['Date Bought', 'Date Purchased (Vehicle)']),
                    $this->column('days_in_stock', 'Days in stock', 'Stock', ['Days', 'Days In Stock (Vehicle)']),
                    $this->column('key_location', 'Key location', 'Stock', ['Key Loc']),
                ],
            ],
            'sold_vehicles' => [
                'label' => 'Sold Stock',
                'default_columns' => ['vehicle', 'date_sold', 'customer', 'invoice_price', 'salesperson'],
                'columns' => [
                    $this->column('vehicle', 'Vehicle', 'Vehicle'),
                    $this->column('stock_number', 'Stock number', 'Vehicle', ['Stock', 'Vehicle Stock Number']),
                    $this->column('registration', 'Registration', 'Vehicle', ['Vehicle Registration Number']),
                    $this->column('make', 'Make', 'Vehicle'),
                    $this->column('model', 'Model', 'Vehicle'),
                    $this->column('date_sold', 'Date sold', 'Sale'),
                    $this->column('customer', 'Customer', 'Sale', ['Name']),
                    $this->column('invoice_price', 'Invoice price', 'Financial'),
                    $this->column('balance_due', 'Balance due', 'Financial', ['saleBalanceDue']),
                    $this->column('vat', 'VAT', 'Financial'),
                    $this->column('discount', 'Discount', 'Financial'),
                    $this->column('net_profit', 'Net profit', 'Financial'),
                    $this->column('gross_profit', 'Gross profit', 'Financial'),
                    $this->column('salesperson', 'Salesperson', 'Sale', ['Staff Member']),
                    $this->column('payment_method', 'Payment method', 'Sale'),
                    $this->column('days_in_stock', 'Days in stock', 'Sale', ['Days', 'Days In Stock (Vehicle)']),
                ],
            ],
            'leads' => [
                'label' => 'Lead Stream',
                'default_columns' => ['lead', 'status', 'source', 'salesperson', 'mobile', 'viewed_vehicles', 'created_at'],
                'columns' => [
                    $this->column('lead', 'Lead', 'Lead', ['Name']),
                    $this->column('first_name', 'First name', 'Lead'),
                    $this->column('last_name', 'Last name', 'Lead'),
                    $this->column('email', 'Email', 'Contact'),
                    $this->column('mobile', 'Mobile', 'Contact', ['Mobile Number']),
                    $this->column('phone', 'Phone number', 'Contact'),
                    $this->column('address', 'Address', 'Contact'),
                    $this->column('status', 'Status', 'Lead'),
                    $this->column('source', 'Lead source', 'Lead', ['Type']),
                    $this->column('salesperson', 'Salesperson', 'Lead'),
                    $this->column('existing_contact', 'Existing contact', 'Lead'),
                    $this->column('viewed_vehicles', 'Viewed vehicles', 'Activity'),
                    $this->column('notes', 'Notes', 'Activity'),
                    $this->column('created_at', 'Created', 'Activity'),
                ],
            ],
            'contacts' => [
                'label' => 'Contacts',
                'default_columns' => ['contact', 'role', 'email', 'phone', 'location', 'created_at'],
                'columns' => [
                    $this->column('contact', 'Contact', 'Contact', ['Name']),
                    $this->column('kind', 'Contact type', 'Contact'),
                    $this->column('role', 'Role', 'Contact', ['Type']),
                    $this->column('status', 'Status', 'Contact'),
                    $this->column('first_name', 'First name', 'Contact'),
                    $this->column('last_name', 'Last name', 'Contact'),
                    $this->column('email', 'Email', 'Contact'),
                    $this->column('alt_email', 'Alternate email', 'Contact'),
                    $this->column('phone', 'Phone number', 'Contact'),
                    $this->column('mobile', 'Mobile', 'Contact', ['Mobile Number']),
                    $this->column('address', 'Address', 'Address'),
                    $this->column('location', 'Location', 'Address'),
                    $this->column('county', 'County', 'Address'),
                    $this->column('created_at', 'Created', 'Activity'),
                ],
            ],
            'parts' => [
                'label' => 'Parts',
                'default_columns' => ['bin', 'code', 'description', 'stock', 'cost_price', 'retail_price'],
                'columns' => [
                    $this->column('bin', 'Bin', 'Part'),
                    $this->column('code', 'Part code', 'Part', ['Code']),
                    $this->column('description', 'Description', 'Part', ['Name']),
                    $this->column('stock', 'Current stock', 'Stock', ['Stock']),
                    $this->column('cost_price', 'Cost price ex VAT', 'Financial', ['Cost Price']),
                    $this->column('retail_price', 'Retail price ex VAT', 'Financial', ['Retail Price']),
                    $this->column('last_supplier', 'Last supplier', 'Purchase'),
                    $this->column('last_order', 'Last order', 'Purchase'),
                    $this->column('last_sale', 'Last sale', 'Sale'),
                    $this->column('rep_code', 'Rep code', 'Part'),
                ],
            ],
            'part_purchases' => [
                'label' => 'Parts Purchases',
                'default_columns' => ['document', 'document_date', 'type', 'supplier', 'supplier_reference', 'gross_total', 'xero_status'],
                'columns' => [
                    $this->column('document', 'Document', 'Document'),
                    $this->column('document_date', 'Document date', 'Document', ['Date']),
                    $this->column('type', 'Document type', 'Document', ['Type']),
                    $this->column('supplier', 'Supplier', 'Supplier', ['Contact']),
                    $this->column('supplier_reference', 'Supplier reference', 'Document', ['Reference']),
                    $this->column('line_count', 'Lines', 'Document'),
                    $this->column('net_total', 'Net total', 'Financial', ['Subtotal']),
                    $this->column('vat_total', 'VAT total', 'Financial', ['VAT']),
                    $this->column('gross_total', 'Gross total', 'Financial', ['Total']),
                    $this->column('xero_status', 'Xero', 'Integration'),
                    $this->column('status', 'Status', 'Document'),
                ],
            ],
            'part_sales' => [
                'label' => 'Parts Sales',
                'default_columns' => ['document', 'document_date', 'type', 'customer', 'reference', 'gross_total', 'xero_status'],
                'columns' => [
                    $this->column('document', 'Document', 'Document'),
                    $this->column('document_date', 'Document date', 'Document', ['Date']),
                    $this->column('type', 'Document type', 'Document', ['Type']),
                    $this->column('customer', 'Customer', 'Customer', ['Contact']),
                    $this->column('reference', 'Reference', 'Document'),
                    $this->column('line_count', 'Lines', 'Document'),
                    $this->column('net_total', 'Net total', 'Financial', ['Subtotal']),
                    $this->column('vat_total', 'VAT total', 'Financial', ['VAT']),
                    $this->column('gross_total', 'Gross total', 'Financial', ['Total']),
                    $this->column('xero_status', 'Xero', 'Integration'),
                    $this->column('status', 'Status', 'Document'),
                ],
            ],
            'quotes' => [
                'label' => 'Quotes',
                'default_columns' => ['document', 'document_date', 'lead', 'status', 'gross_total', 'salesperson'],
                'columns' => [
                    $this->column('document', 'Quote', 'Document'),
                    $this->column('document_date', 'Quote date', 'Document', ['Date']),
                    $this->column('lead', 'Lead', 'Lead', ['Customer']),
                    $this->column('status', 'Status', 'Document'),
                    $this->column('reference', 'Reference', 'Document'),
                    $this->column('line_count', 'Lines', 'Document'),
                    $this->column('document_count', 'Attachments', 'Document'),
                    $this->column('net_total', 'Net total', 'Financial', ['Subtotal']),
                    $this->column('vat_total', 'VAT total', 'Financial', ['VAT']),
                    $this->column('gross_total', 'Gross total', 'Financial', ['Total']),
                    $this->column('salesperson', 'Salesperson', 'Activity'),
                ],
            ],
            'users' => [
                'label' => 'Users',
                'default_columns' => ['user', 'email', 'operational_role', 'access_level', 'status'],
                'columns' => [
                    $this->column('user', 'User', 'User', ['Name']),
                    $this->column('email', 'Email', 'User'),
                    $this->column('operational_role', 'Company role', 'Access', ['Role', 'Type']),
                    $this->column('access_level', 'Access level', 'Access', ['Permissions']),
                    $this->column('status', 'Status', 'Access'),
                    $this->column('pin', 'Technician PIN', 'Technician'),
                    $this->column('admin_access', 'Backoffice access', 'Access'),
                    $this->column('display_order', 'Technician order', 'Technician'),
                    $this->column('created_at', 'Created', 'Activity'),
                ],
            ],
            'vat_rates' => [
                'label' => 'VAT Rates',
                'default_columns' => ['vat_rate', 'type', 'scheme', 'rate', 'parts', 'status', 'usage_count'],
                'columns' => [
                    $this->column('vat_rate', 'VAT rate', 'VAT', ['Name']),
                    $this->column('type', 'Type', 'VAT'),
                    $this->column('scheme', 'Scheme', 'VAT'),
                    $this->column('rate', 'Rate', 'VAT', ['VAT Rate']),
                    $this->column('parts', 'Parts use', 'VAT'),
                    $this->column('include_in_tax_report', 'Tax report', 'Reporting'),
                    $this->column('status', 'Status', 'VAT'),
                    $this->column('usage_count', 'References', 'Activity'),
                    $this->column('locked', 'Locked', 'Activity'),
                ],
            ],
            'payment_partners' => [
                'label' => 'Payment Partners',
                'default_columns' => ['payment_partner', 'capability', 'email', 'phone_number', 'xero_status', 'status'],
                'columns' => [
                    $this->column('payment_partner', 'Payment partner', 'Partner', ['Name']),
                    $this->column('capability', 'Capability', 'Partner', ['Type']),
                    $this->column('email', 'Email', 'Contact'),
                    $this->column('phone_number', 'Phone number', 'Contact'),
                    $this->column('supports_sales_finance', 'Sales finance', 'Capabilities'),
                    $this->column('supports_warranty_claims', 'Warranty claims', 'Capabilities'),
                    $this->column('xero_status', 'Xero contact', 'Integration'),
                    $this->column('warranty_job_cards', 'Warranty job cards', 'Activity'),
                    $this->column('status', 'Status', 'Partner'),
                ],
            ],
            'job_card_pipelines' => [
                'label' => 'Job Card Pipelines',
                'default_columns' => ['pipeline', 'job_status', 'is_default', 'status', 'job_cards'],
                'columns' => [
                    $this->column('pipeline', 'Pipeline', 'Pipeline', ['Name']),
                    $this->column('job_status', 'Used for', 'Pipeline', ['Category']),
                    $this->column('is_default', 'Default', 'Pipeline'),
                    $this->column('status', 'Status', 'Pipeline'),
                    $this->column('job_cards', 'Job cards', 'Activity'),
                    $this->column('created_by', 'Created by', 'Activity'),
                ],
            ],
            'job_cards' => [
                'label' => 'Job Cards',
                'default_columns' => ['status', 'number', 'pipeline', 'date', 'contact', 'registration', 'vehicle', 'technician'],
                'columns' => [
                    $this->column('status', 'Status', 'Job card', ['Status (Jobcard)']),
                    $this->column('number', 'Job card no.', 'Job card', ['Number', 'Number (Jobcard)', 'Job Card No.']),
                    $this->column('pipeline', 'Pipeline', 'Job card', ['Pipeline (Jobcard)']),
                    $this->column('date', 'Date', 'Job card', ['Date (Jobcard)']),
                    $this->column('contact', 'Contact', 'Customer', ['Name', 'Name (Contact)']),
                    $this->column('reg_name', 'Reg/Name', 'Customer'),
                    $this->column('customer_phone', 'Customer phone number', 'Customer'),
                    $this->column('registration', 'Registration', 'Vehicle', ['Registration (Jobcard)']),
                    $this->column('vehicle', 'Vehicle', 'Vehicle'),
                    $this->column('make', 'Make', 'Vehicle'),
                    $this->column('model', 'Model', 'Vehicle'),
                    $this->column('technician', 'Technician', 'Job card'),
                    $this->column('priority', 'Priority', 'Job card'),
                    $this->column('reference', 'Reference', 'Job card'),
                    $this->column('odometer', 'Odometer', 'Vehicle'),
                    $this->column('cost', 'Cost', 'Financial', ['Cost ExVAT']),
                    $this->column('chassis', 'Chassis', 'Vehicle'),
                    $this->column('derivative', 'Derivative', 'Vehicle'),
                    $this->column('engine_cc', 'Engine CC', 'Vehicle'),
                    $this->column('work_category', 'Work category', 'Job card'),
                    $this->column('type', 'Type', 'Job card'),
                ],
            ],
        ];
    }

    /** @return array<int, string> */
    public function keys(): array
    {
        return array_keys($this->definitions());
    }

    public function exists(string $listingKey): bool
    {
        return array_key_exists($listingKey, $this->definitions());
    }

    /** @return array{label:string, default_columns:array<int, string>, columns:array<int, array{key:string, label:string, group:string, aliases?:array<int, string>}>} */
    public function definition(string $listingKey): array
    {
        return $this->definitions()[$listingKey]
            ?? throw new InvalidArgumentException("Unknown list view [{$listingKey}].");
    }

    /** @return array<int, array{key:string, label:string, group:string}> */
    public function columns(string $listingKey): array
    {
        return array_map(
            static fn (array $column): array => [
                'key' => $column['key'],
                'label' => $column['label'],
                'group' => $column['group'],
            ],
            $this->definition($listingKey)['columns'],
        );
    }

    /** @return array<int, string> */
    public function defaultColumns(string $listingKey): array
    {
        return $this->definition($listingKey)['default_columns'];
    }

    /**
     * @param  array<int, mixed>  $columns
     * @return array<int, string>
     */
    public function normalizeColumns(string $listingKey, array $columns): array
    {
        $aliases = [];

        foreach ($this->definition($listingKey)['columns'] as $column) {
            foreach ([$column['key'], $column['label'], ...($column['aliases'] ?? [])] as $alias) {
                $aliases[$this->normalizeLabel($alias)] = $column['key'];
            }
        }

        return collect($columns)
            ->filter(fn (mixed $column): bool => is_string($column))
            ->map(fn (string $column): ?string => $aliases[$this->normalizeLabel($column)] ?? null)
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public function canonicalKey(string $legacySection): ?string
    {
        return match ($this->normalizeLabel($legacySection)) {
            'stock', 'current stock', 'vehicles' => 'vehicles',
            'sold cars', 'sold stock', 'sold vehicles' => 'sold_vehicles',
            'lead manager', 'leads' => 'leads',
            'contacts' => 'contacts',
            'parts' => 'parts',
            'parts purchases', 'buy parts', 'supplier credit notes' => 'part_purchases',
            'parts sales', 'sell parts', 'customer credit notes' => 'part_sales',
            'quotes', 'lead quotes', 'quotations' => 'quotes',
            'users', 'staff', 'technicians' => 'users',
            'vat rates', 'vat types' => 'vat_rates',
            'payment partners', 'payment methods', 'finance companies' => 'payment_partners',
            'job card pipelines', 'jobcard pipelines', 'pipelines' => 'job_card_pipelines',
            'job cards', 'jobcards' => 'job_cards',
            default => null,
        };
    }

    private function column(string $key, string $label, string $group, array $aliases = []): array
    {
        return array_filter([
            'key' => $key,
            'label' => $label,
            'group' => $group,
            'aliases' => $aliases,
        ]);
    }

    private function normalizeLabel(string $value): string
    {
        return (string) Str::of($value)
            ->ascii()
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/', ' ')
            ->squish();
    }
}
