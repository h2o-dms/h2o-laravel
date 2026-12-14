<?php

namespace App\Admin;

use App\Costs\CostCategory;
use App\ListViews\ListViewManager;
use App\ListViews\ListViewRegistry;
use App\Models\Category;
use App\Models\Contact;
use App\Models\Cost;
use App\Models\CustomCategory;
use App\Models\Dealer;
use App\Models\EmailTemplate;
use App\Models\JobCardTemplate;
use App\Models\LeadPipeline;
use App\Models\Part;
use App\Models\PartExtra;
use App\Models\PaymentPartner;
use App\Models\Report;
use App\Models\User;
use App\Models\VehicleType;
use App\Parts\PartStockValuation;
use App\VatRates\VatRateDefaults;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class DealerDefaults
{
    public function __construct(
        private readonly ListViewManager $views,
        private readonly ListViewRegistry $registry,
    ) {}

    public function create(Dealer $dealer, User $actor, string $firstName, string $lastName, string $temporaryPassword): void
    {
        $administrator = $this->createUser($dealer, $firstName, $lastName, $dealer->email, 'administrator', $temporaryPassword);
        $this->createUser($dealer, 'Sales', 'Executive', 'salesperson'.$dealer->id.'@sample.invalid', 'sales executive', Str::random(64));
        $this->createUser($dealer, 'Technician', 'Sample', 'technician'.$dealer->id.'@sample.invalid', 'technician', Str::random(64));

        $vatRates = collect(VatRateDefaults::createForDealer($dealer->id, $actor->id))->keyBy('name');
        Category::query()->create(['dealer_id' => $dealer->id, 'name' => 'Sample', 'order' => 0, 'status' => 'active']);
        CustomCategory::query()->create(['dealer_id' => $dealer->id, 'category' => 'Pre Sales', 'status' => 'active']);
        foreach (['New Vehicle', 'Used Vehicle', 'Other Vehicle'] as $name) {
            VehicleType::query()->create(['dealer_id' => $dealer->id, 'name' => $name, 'type' => strtolower($name), 'status' => 'active']);
        }
        foreach ($this->registry->keys() as $listing) {
            $this->views->ensureDefault($administrator, $listing);
        }

        $this->contacts($dealer);
        foreach ([
            ['Unassigned', 'active', 1, '#63C5D7'],
            ['Walk In', 'active', 2, '#20A8C1'],
            ['Online Enquiry', 'active', 3, '#1A7F91'],
            ['Existing Business', 'active', 4, '#086575'],
            ['No Deal Yet', 'closed', 1, '#086575'],
            ['Lost', 'closed', 2, '#05404A'],
            ['Converted', 'closed', 3, '#63C5D7'],
        ] as [$name, $board, $position, $colour]) {
            LeadPipeline::query()->create([
                'dealer_id' => $dealer->id, 'name' => $name, 'board' => $board, 'display_order' => $position,
                'colour' => $colour, 'is_default' => $position === 1, 'status' => 'active', 'job_status' => 'active',
            ]);
        }
        $costs = $this->costs($dealer);
        PaymentPartner::query()->create([
            'dealer_id' => $dealer->id, 'name' => 'Cash Sample', 'status' => 'active',
            'supports_sales_finance' => true, 'supports_warranty_claims' => false,
            'created_by_user_id' => $actor->id, 'updated_by_user_id' => $actor->id,
        ]);

        foreach (['Finance Company (Sample)' => false, 'Warranty Company (Sample)' => true] as $name => $warranty) {
            PaymentPartner::query()->create([
                'dealer_id' => $dealer->id, 'name' => $name, 'status' => 'archived',
                'supports_sales_finance' => ! $warranty, 'supports_warranty_claims' => $warranty,
                'created_by_user_id' => $actor->id, 'updated_by_user_id' => $actor->id,
                'archived_by_user_id' => $actor->id, 'archived_at' => now('UTC'),
            ]);
        }

        $part = Part::query()->create(['dealer_id' => $dealer->id, 'status' => 'active', 'name' => 'Part Sample', 'code' => '0', 'stock' => 0]);
        $serviceVat = $vatRates->get('VAT Rate Parts - Services 13.5%');
        PartExtra::query()->create([
            'id' => $part->id, 'stock' => 0, 'cost_price' => 0, 'price' => 0, 'retail_price' => 0,
            'retail_vat' => 23, 'service_vat' => 13.5, 'custom' => [],
            'retail_vat_type_id' => $vatRates->get('VAT Rate Parts - Retail 23%')->id,
            'service_vat_type_id' => $serviceVat->id,
        ]);
        app(PartStockValuation::class)->record($part);
        $cost = $costs->firstWhere('name', 'Retail Labour');
        JobCardTemplate::query()->create([
            'dealer_id' => $dealer->id, 'title' => 'Jobcard Template Sample', 'status' => 'active', 'faults' => '[]',
            'lines' => json_encode([
                ['item_type' => 'cost', 'item_id' => $cost->id, 'description' => $cost->name, 'additional_description' => $cost->description,
                    'quantity' => '1', 'unit_price_net' => '0.00', 'discount_rate' => '0', 'vat_rate' => (string) $cost->vat_rate],
                ['item_type' => 'part', 'item_id' => $part->id, 'description' => $part->name, 'additional_description' => $part->name,
                    'quantity' => '1', 'unit_price_net' => '0.00', 'discount_rate' => '0', 'vat_rate' => '13.5', 'vat_type_id' => $serviceVat->id],
            ], JSON_THROW_ON_ERROR),
        ]);

        foreach (['Repairs Quote' => ['Repairs Estimate', 'service estimate'], 'Service Invoice' => ['Service Invoice', 'service invoice']] as $name => [$alias, $document]) {
            EmailTemplate::query()->create([
                'dealer_id' => $dealer->id, 'name' => $name, 'alias' => $alias, 'status' => 'active',
                'subject' => 'Please find your '.$document.' from [DEALER]',
                'content' => '<p>Hi [NAME]<br><br>Please find the attached '.$document.' from [DEALER]<br><br>If you have any queries please contact us</p><p>Regards</p><p>[USERNAME]</p><p>[DEALER]</p>',
            ]);
        }
        $this->reports($dealer);
    }

    private function createUser(Dealer $dealer, string $firstName, string $lastName, string $email, string $role, string $password): User
    {
        return User::query()->create([
            'dealer_id' => $dealer->id, 'name' => trim($firstName.' '.$lastName), 'first_name' => $firstName, 'last_name' => $lastName,
            'email' => $email, 'password' => Hash::make($password), 'type' => $role, 'permissions' => $role,
            'status' => 'active', 'password_reset_required' => true, 'date' => now('UTC'),
            'can_access_admin' => false, 'admin_permissions' => [], 'legacy_details' => [],
        ]);
    }

    private function contacts(Dealer $dealer): void
    {
        foreach (['customer' => 'Customer', 'supplier' => 'Supplier', 'both' => 'Both'] as $type => $firstName) {
            Contact::query()->create([
                'dealer_id' => $dealer->id, 'kind' => 'person', 'first_name' => $firstName, 'last_name' => 'Sample',
                'phone_number' => '12345678910', 'mobile' => '12345678910', 'email' => $type.'@sample.invalid',
                'status' => 'active', 'type' => $type, 'created_date' => now('UTC'), 'custom' => [], 'xero_id' => null,
                'address' => ['address line 1' => '131', 'address line 2' => 'CarrigWood', 'town' => 'Tallaght', 'county' => 'Dublin', 'postcode' => 'D24 FW9Y', 'country' => 'Ireland'],
                'gdpr' => array_fill_keys(['post', 'sms', 'email', 'phone'], 'no'),
                'comms' => array_fill_keys(['dealer survey', 'dealer marketing', 'dealer service', 'dealer courtesy', 'dealer sales', 'dealer promo', 'dealer comms', 'manufacturer comms', 'manufacturing marketing', 'manufacturer survey'], 'no'),
            ]);
        }
    }

    private function costs(Dealer $dealer): Collection
    {
        $costs = collect();
        foreach ([
            [CostCategory::Reconditioning, 'Re-Con', [0, 13.5, 23]],
            [CostCategory::Administration, 'Admin', [0, 13.5, 23]],
            [CostCategory::Transactions, 'Transactions', [0, 13.5, 23]],
            [CostCategory::TaxesAndCharges, 'Local Taxes', [0]],
            [CostCategory::Warranty, 'Insurance Product', [0]],
            [CostCategory::ServiceAftersales, 'Retail Labour', [13.5]],
            [CostCategory::ServiceAftersales, 'Sales Labour', [13.5]],
            [CostCategory::ServiceAftersales, 'Warranty Labour', [13.5]],
            [CostCategory::QuoteAddOn, 'Quote Add ons', [0, 13.5, 23]],
        ] as [$category, $prefix, $rates]) {
            foreach ($rates as $rate) {
                $name = count($rates) > 1 ? $prefix.' '.$rate.'%' : $prefix;
                $costs->push(Cost::query()->create([
                    'dealer_id' => $dealer->id, 'category' => $category->label(), 'category_key' => $category->value,
                    'status' => 'active', 'name' => $name, 'description' => $name, 'default_amount' => 0, 'vat_rate' => $rate,
                ]));
            }
        }

        return $costs;
    }

    private function reports(Dealer $dealer): void
    {
        $start = now()->startOfYear()->toDateString();
        $end = now()->endOfYear()->toDateString();
        $december = now()->startOfYear()->month(12)->toDateString();
        $period = static fn (string $field, string $from): array => [
            ['field' => $field, 'operator' => '>=', 'value' => $from, 'boolean' => 'and'],
            ['field' => $field, 'operator' => '<=', 'value' => $end, 'boolean' => 'and'],
        ];
        foreach ([
            ['Contact Report', 'contacts',
                ['status', 'first_name', 'last_name', 'phone', 'mobile', 'email', 'address_line_1', 'address_line_2', 'town', 'county', 'postcode', 'country',
                    'dealer_comms', 'dealer_courtesy', 'dealer_marketing', 'dealer_promo', 'dealer_sales', 'dealer_service', 'dealer_survey',
                    'manufacturer_comms', 'manufacturer_survey', 'manufacturer_marketing', 'consent_phone', 'consent_post', 'consent_sms', 'consent_email', 'type'],
                [['field' => 'status', 'operator' => '=', 'value' => 'active', 'boolean' => 'and']]],
            ['Sold Vehicles', 'sold vehicles',
                ['sale_date', 'stock_number', 'customer', 'make', 'model', 'registration', 'days_in_stock', 'purchase_net', 'purchase_gross',
                    'administration_cost_net', 'reconditioning_cost_net', 'aftersales_cost_net', 'taxes_and_charges_net', 'parts_cost_net', 'supplier',
                    'date_purchased', 'purchase_vat_type', 'purchase_vat', 'imported', 'sale_vat_type', 'invoice_net', 'invoice_gross',
                    'accounting_gross_profit', 'accounting_vat_payable', 'accounting_net_profit', 'actual_net_profit'],
                $period('sale_date', $start)],
            ['Current Stock Report', 'stock',
                ['stock_number', 'registration', 'make', 'model', 'derivative', 'odometer', 'colour', 'days_in_stock', 'purchase_net', 'purchase_gross', 'key_location'],
                [['field' => 'vehicle_status', 'operator' => '=', 'value' => ['stock', 'awaiting invoice'], 'boolean' => 'and']]],
            ['Job Card Report', 'job cards',
                ['job_date', 'job_number', 'pipeline', 'job_status', 'customer', 'make', 'model', 'registration', 'odometer', 'technician'],
                $period('job_date', $start)],
            ['Current Stock Parts Report', 'parts',
                ['bin_number', 'code', 'name', 'stock', 'cost_price', 'service_price'],
                [['field' => 'parts_mode', 'operator' => '=', 'value' => 'Current Stock', 'boolean' => 'and']]],
            ['Parts Sold Report', 'parts',
                ['code', 'name', 'cost_price', 'service_price', 'last_sale', 'total_sold_quantity', 'total_sold_value'],
                $period('parts_sale_date', $december)],
        ] as [$title, $section, $fields, $rules]) {
            Report::query()->create([
                'dealer_id' => $dealer->id, 'title' => $title, 'section' => $section, 'created_by' => 'System',
                'created_by_user_id' => null, 'created_date' => now('UTC'), 'status' => 'active', 'is_system' => true,
                'fields' => $fields, 'rules' => $rules, 'share' => [], 'updated_at' => now('UTC'),
            ]);
        }
    }
}
