<?php

namespace App\Admin\Imports;

use App\Documents\DealerDocumentNumber;
use App\FinancialDocuments\FinancialDocumentDirection;
use App\FinancialDocuments\FinancialDocumentFamily;
use App\FinancialDocuments\FinancialDocumentRegistrar;
use App\FinancialDocuments\FinancialDocumentType;
use App\Models\AppliedCost;
use App\Models\Category;
use App\Models\Contact;
use App\Models\Cost;
use App\Models\CustomField;
use App\Models\Dealer;
use App\Models\DealerImport;
use App\Models\JobCard;
use App\Models\JobCardExtra;
use App\Models\JobCardFault;
use App\Models\JobCardLine;
use App\Models\JobCardNoteCarriedOut;
use App\Models\Keyboard;
use App\Models\Note;
use App\Models\Part;
use App\Models\PartExtra;
use App\Models\PaymentPartner;
use App\Models\Sale;
use App\Models\SaleExtra;
use App\Models\SaleFinancial;
use App\Models\ScheduleEntry;
use App\Models\ScheduleTimeLog;
use App\Models\User;
use App\Models\VatType;
use App\Models\Vehicle;
use App\Models\VehicleExtra;
use App\Models\VehicleModel;
use App\Parts\PartInventoryLedger;
use App\Parts\PartMovementType;
use App\Sales\IrishMarginVatRate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class H2oV3Importer
{
    private array $map = [];

    private int $dealerId;

    private User $actor;

    private string $currency;

    public function import(Dealer $dealer, array $modules, DealerImport $import): array
    {
        $this->map = [];
        $this->dealerId = (int) $dealer->id;
        $this->actor = clone User::findOrFail($import->created_by_user_id);
        $this->actor->dealer_id = $this->dealerId;
        $this->currency = strtoupper($dealer->currency ?: 'EUR');
        foreach ($modules['dealer'] ?? [] as $row) {
            $invoice = $dealer->invoice ?? [];
            // Uploaded paths belong to the source system. Keep the destination's managed logo;
            // a dealer administrator can upload its replacement after importing.
            $dealer->update(['invoice' => array_replace($invoice, ['Footer Text' => data_get($row, 'userDetails.invoice.footer', $invoice['Footer Text'] ?? '')])]);
            foreach ([$row, ...($row['users'] ?? [])] as $user) {
                $this->user($user, 'users', 'userId', (string) ($user['userName'] ?? ''), $user['userEmail'] ?? null, data_get($user, 'userDetails.type', 'dealer'));
            }
        }
        foreach ($modules['mechanics'] ?? [] as $row) {
            $this->user($row, 'mechanics', 'mechId', (string) ($row['mechName'] ?? ''), null, 'serviceman');
        }
        foreach (['contacts', 'suppliers'] as $kind) {
            foreach ($modules[$kind] ?? [] as $row) {
                $supplier = $kind === 'suppliers';
                $name = explode(' ', trim((string) ($row['supName'] ?? '')), 2);
                $contact = Contact::query()->create([
                    'dealer_id' => $this->dealerId, 'first_name' => $supplier ? ($name[0] ?? '') : ($row['custFirstName'] ?? ''),
                    'last_name' => $supplier ? ($name[1] ?? '') : ($row['custLastName'] ?? ''), 'kind' => 'person',
                    'type' => $supplier ? 'supplier' : 'customer', 'status' => $this->status($row[$supplier ? 'supStatus' : 'custStatus'] ?? 'active'),
                    'email' => $row[$supplier ? 'supEmail' : 'custEmail'] ?? '', 'phone_number' => $row[$supplier ? 'supContactNumber' : 'custPhone'] ?? '',
                    'xero_id' => $row[$supplier ? 'supXeroId' : 'custXeroId'] ?? null,
                    'address' => $supplier ? ['line_1' => $row['supAddress'] ?? '', 'country' => 'Ireland'] : [
                        'line_1' => data_get($row, 'custDetails.address', ''), 'line_2' => data_get($row, 'custDetails.address 2', ''),
                        'town' => data_get($row, 'custDetails.address 3', ''), 'county' => data_get($row, 'custDetails.county', ''),
                        'postcode' => data_get($row, 'custDetails.postcode', ''), 'country' => data_get($row, 'custDetails.country', 'Ireland'),
                    ],
                    'gdpr' => array_replace(array_fill_keys(['post', 'sms', 'email', 'phone'], 'no'), $row['custGDPR'] ?? []),
                    'comms' => $row['custComms'] ?? [], 'custom' => $row['custCustomFields'] ?? [],
                ]);
                $this->map[$kind][$row[$supplier ? 'supId' : 'custId']] = $contact->id;
            }
        }
        foreach ($modules['costs'] ?? [] as $row) {
            $cost = Cost::query()->create(['dealer_id' => $this->dealerId, 'category' => $row['costCategory'] ?? 'Service Aftersales', 'name' => $row['costTitle'] ?? '', 'description' => '', 'status' => $this->status($row['costStatus'] ?? 'active'), 'default_amount' => $this->number($row['costAmount'] ?? 0), 'vat_rate' => $this->number($row['costVAT'] ?? 0), 'xero_code' => $row['costXeroCode'] ?? null]);
            $this->map['costs'][$row['costId']] = $cost->id;
        }
        foreach ($modules['lists'] ?? [] as $row) {
            $this->map['lists'][$row['listId']] = Category::query()->create(['dealer_id' => $this->dealerId, 'name' => $row['listTitle'] ?? '', 'order' => 0])->id;
        }
        foreach ($modules['finance'] ?? [] as $row) {
            $this->map['finance'][$row['finId']] = PaymentPartner::query()->create(['dealer_id' => $this->dealerId, 'name' => $row['finCompany'] ?? '', 'status' => $this->status($row['finStatus'] ?? 'active'), 'supports_sales_finance' => true, 'supports_warranty_claims' => false])->id;
        }
        foreach ($modules['vat'] ?? [] as $row) {
            $vat = VatType::query()->create(['dealer_id' => $this->dealerId, 'name' => $row['vatTitle'] ?? '', 'rate' => $this->number($row['vatRate'] ?? 0), 'status' => 'active', 'scheme' => ($row['vatTitle'] ?? '') === 'Margin Sales' ? 'margin' : 'qualifying', 'type' => $row['vatType'] ?? 'purchases', 'parts' => 0]);
            $this->map['vat'][$row['vatId']] = $vat->id;
        }
        foreach ($modules['customfields'] ?? [] as $row) {
            CustomField::query()->create(['dealer_id' => $this->dealerId, 'name' => $row['fieldName'] ?? '', 'section' => $row['fieldLocation'] ?? '', 'status' => $this->status($row['fieldStatus'] ?? 'active'), 'category' => $row['fieldCategory'] ?? '', 'type' => $row['fieldType'] ?? 'text', 'required' => empty($row['fieldRequired']) ? 'no' : 'yes', 'options' => array_map(fn ($value) => ['name' => $value, 'value' => $value], $row['fieldData'] ?? [])]);
        }
        foreach ($modules['keyboards'] ?? [] as $row) {
            $this->map['keyboards'][$row['boardId']] = Keyboard::query()->create(['dealer_id' => $this->dealerId, 'name' => $row['boardTitle'] ?? '', 'positions' => max(1, (int) data_get($row, 'boardNumbers.1', 10) - (int) data_get($row, 'boardNumbers.0', 0)), 'status' => $this->status($row['boardStatus'] ?? 'active')])->id;
        }
        foreach ($modules['parts'] ?? [] as $row) {
            $part = Part::query()->create(['dealer_id' => $this->dealerId, 'name' => $row['partDescription'] ?? '', 'code' => $row['partNumber'] ?? '', 'status' => 'active', 'stock' => 0, 'last_sold' => $this->date($row['partLastSale'] ?? null), 'last_bought' => $this->date($row['partLastOrder'] ?? null)]);
            $this->map['parts'][$row['partId']] = $part->id;
            PartExtra::query()->create(['id' => $part->id, 'stock' => 0, 'replacement_code' => $row['partReplacementCode'] ?? null, 'bin_number' => $row['partBinNumber'] ?? null, 'cost_price' => $this->number($row['partCostPrice'] ?? 0), 'price' => $this->number($row['partExVATPrice'] ?? 0), 'retail_price' => $this->number($row['partExVATPrice'] ?? 0), 'retail_vat' => $this->number($row['partRetailVAT'] ?? 23), 'service_vat' => $this->number($row['partServiceVAT'] ?? 13.5), 'custom' => [], 'xero_p_code' => $row['partXeroPurchaseCode'] ?? '200']);
            $stock = $this->number($row['partStock'] ?? 0, 3);
            if ((float) $stock !== 0.0) {
                app(PartInventoryLedger::class)->post($part, PartMovementType::OpeningBalance, $stock, 'h2ov3:'.$import->id.':part:'.$row['partId'], now(), sourceType: 'dealer_import', sourceId: $import->id, notes: 'Opening balance from H2O V3 package.', minimumBalance: (float) $stock < 0 ? $stock : '0.000');
            }
        }
        foreach ($modules['stock'] ?? [] as $row) {
            $this->vehicle($row);
        }
        // A second pass resolves trade-in IDs even when the other vehicle appears later in the archive.
        foreach ($modules['stock'] ?? [] as $row) {
            foreach ($row['sale'] ?? [] as $sale) {
                $this->sale($row, $sale);
            }
        }
        foreach ($modules['jobcards'] ?? [] as $row) {
            $this->jobCard($row);
        }
        foreach ($modules['events'] ?? [] as $row) {
            ScheduleEntry::query()->create(['dealer_id' => $this->dealerId, 'job_id' => $this->id('jobcards', $row['eventJob'] ?? null), 'user_id' => $this->id('mechanics', $row['eventUser'] ?? null) ?? 0, 'status' => $this->status($row['eventStatus'] ?? 'active'), 'start' => $this->date($row['eventStart'] ?? null, true), 'length' => (int) ($row['eventLength'] ?? 0), 'details' => is_array($row['eventDetails'] ?? null) ? json_encode($row['eventDetails']) : ($row['eventDetails'] ?? '')]);
        }
        foreach ($modules['clock'] ?? [] as $row) {
            ScheduleTimeLog::query()->create(['job_card_id' => $this->id('jobcards', $row['clockJob'] ?? null), 'user_id' => $this->id('mechanics', $row['clockMechanic'] ?? null) ?? 0, 'start' => $this->date($row['clockStart'] ?? null, true), 'end' => $this->date($row['clockEnd'] ?? null), 'updated_by_id' => $import->created_by_user_id, 'status' => empty($row['clockEnd']) ? 'pending' : 'completed']);
        }

        return ['counts' => array_map('count', $modules), 'id_map' => $this->map];
    }

    private function user(array $row, string $kind, string $key, string $name, ?string $email, string $role): void
    {
        $roles = ['dealer' => 'administrator', 'salesman' => 'sales executive', 'serviceman' => 'technician'];
        $email = filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : 'import-'.Str::uuid().'@invalid.local';
        if (User::query()->where('email', $email)->exists()) {
            throw ValidationException::withMessages(['package' => 'An imported user email already exists. Resolve the duplicate before importing.']);
        }
        $user = User::query()->create(['dealer_id' => $this->dealerId, 'name' => $name, 'email' => $email, 'password' => Hash::make(Str::random(64)), 'type' => $roles[$role] ?? 'technician', 'permissions' => $roles[$role] ?? 'technician', 'status' => 'archived', 'legacy_details' => [], 'can_access_admin' => false, 'password_reset_required' => true]);
        $this->map[$kind][$row[$key]] = $user->id;
    }

    private function vehicle(array $row): void
    {
        $model = VehicleModel::query()->firstOrCreate(['make' => ucwords($row['carMake']), 'name' => ucwords($row['carModel'])], ['status' => 'active']);
        $vehicle = Vehicle::query()->create([
            'dealer_id' => $this->dealerId, 'model_id' => $model->id, 'make_name' => $model->make, 'model_name' => $model->name,
            'registration' => $row['carRegistration'], 'chassis' => data_get($row, 'carDetails.chassis', ''), 'trim' => data_get($row, 'carDetails.derivative', ''), 'reg_book' => data_get($row, 'carDetails.reg book', ''),
            'status' => $row['carStatus'] ?? 'stock', 'purchase_price' => $this->number((float) ($row['carPurchasePrice'] ?? 0) + (float) ($row['carVAT'] ?? 0)), 'vat' => $this->number($row['carVAT'] ?? 0),
            'vat_type_id' => $this->id('vat', $row['carVatType'] ?? null), 'date_bought' => $this->date($row['carDateBought'] ?? null, true), 'added_by' => 'H2O V3 import',
            'stock_number' => $row['carStockNumber'] ?? 0, 'supplier_id' => $this->id('suppliers', $row['carSupplier'] ?? null), 'supplier_name' => $this->contactName($this->id('suppliers', $row['carSupplier'] ?? null)),
            'sticker_price' => $this->number($row['carStickerPrice'] ?? 0), 'category_id' => $this->id('lists', $row['carStockList'] ?? null), 'type' => strtolower($row['carType'] ?? 'used'), 'ready_for_sale' => empty($row['carServiceStatus']) ? 'yes' : 'no',
        ]);
        $this->map['stock'][$row['carId']] = $vehicle->id;
        VehicleExtra::query()->create([
            'id' => $vehicle->id, 'colour' => data_get($row, 'carDetails.colour', ''), 'engine' => data_get($row, 'carDetails.engine', ''), 'image' => $row['carImageURL'] ?? null,
            'body' => data_get($row, 'carDetails.body', ''), 'first_reg' => $this->date(data_get($row, 'carDetails.date of first reg')), 'stocking_balance' => $this->number($row['carFinanceOwed'] ?? 0), 'stock_provision' => $this->number($row['carProvision'] ?? 0),
            'year' => $row['carYear'] ?? null, 'fuel' => strtolower(data_get($row, 'carDetails.fuel', '')), 'odometer' => (int) data_get($row, 'carDetails.mileage', 0), 'odometer_type' => 'm',
            'key_location' => $this->id('keyboards', $row['carKeyBoard'] ?? null) ?? 0, 'key_position' => (int) ($row['carKeyPosition'] ?? 0), 'advertise' => $row['carAdvertise'] ?? 'no', 'imported' => strtolower(data_get($row, 'carDetails.imported', 'no')),
            'custom' => $row['carCustomFields'] ?? [], 'import_data' => ['original registration' => data_get($row, 'carDetails.original registration', ''), 'currency' => data_get($row, 'carDetails.currency', ''), 'purchase price' => data_get($row, 'carDetails.purchase price', '')],
            'trade_in' => empty($row['carSupplier']) ? 'yes' : 'no',
        ]);
        foreach (['carServiceNote' => 'service', 'carNote' => 'general'] as $field => $type) {
            if (! empty($row[$field])) {
                Note::query()->create(['dealer_id' => $this->dealerId, 'vehicle_id' => $vehicle->id, 'content' => $row[$field], 'by' => 'H2O V3 import', 'type' => $type, 'status' => 'active']);
            }
        }
        foreach ($row['costs'] ?? [] as $cost) {
            $definition = Cost::find($this->id('costs', $cost['appCost'] ?? null));
            $amount = (float) ($cost['appAmount'] ?? 0);
            $vat = (float) ($cost['appVAT'] ?? 0);
            AppliedCost::query()->create(['dealer_id' => $this->dealerId, 'vehicle_id' => $vehicle->id, 'cost_id' => $definition?->id, 'amount' => $this->number($amount), 'vat' => $this->number($vat), 'gross_amount' => $this->number($amount + $vat), 'vat_rate' => $amount != 0 ? $this->number($vat / $amount * 100) : '0.00', 'date_applied' => $this->date($cost['appDateApplied'] ?? null, true), 'applied_by' => 'H2O V3 import', 'status' => 'active', 'cost_name_snapshot' => $definition?->name ?? '', 'cost_category_snapshot' => $definition?->category ?? '', 'cost_description_snapshot' => '', 'xero_code_snapshot' => $definition?->xero_code]);
        }
    }

    private function sale(array $vehicle, array $row): void
    {
        $customer = $this->id('contacts', $row['saleCustomer'] ?? null);
        $costs = array_sum(array_map(fn ($cost) => (float) ($cost[1] ?? 0), $row['saleCosts'] ?? []));
        $costVat = array_sum(array_map(fn ($cost) => (float) ($cost[2] ?? 0), $row['saleCosts'] ?? []));
        $sale = Sale::query()->create([
            'dealer_id' => $this->dealerId, 'vehicle_id' => $this->id('stock', $vehicle['carId']), 'customer_id' => $customer, 'customer_name' => $this->contactName($customer),
            'date' => $this->date($row['saleDate'] ?? null, true), 'expected_date' => $this->date($row['saleExpectedDate'] ?? null), 'status' => $vehicle['carStatus'] ?? 'sold',
            'retail_price' => $this->number($row['saleInvoice'] ?? 0), 'discount' => '0.00', 'salesperson_id' => $this->id('users', $row['saleSalesman'] ?? null), 'salesperson_name' => $row['saleSalesmanTitle'] ?? '',
            'vat' => $this->number($row['saleVAT'] ?? 0), 'costs' => $this->number($costs), 'costs_vat' => $this->number($costVat), 'net_profit' => $this->number($row['saleNet'] ?? 0), 'gross_profit' => '0.00', 'gross_net_profit' => $this->number($row['saleMargin'] ?? 0),
            'net_invoice' => $this->number($row['saleNetInvoice'] ?? ((float) ($row['saleInvoice'] ?? 0) - (float) ($row['saleVAT'] ?? 0))), 'parts' => '0.00', 'parts_vat' => '0.00', 'days' => Carbon::parse($vehicle['carDateBought'])->diffInDays(Carbon::parse($row['saleDate']), true), 'key_terms' => $vehicle['carRegistration'], 'xero_id' => $row['saleXeroId'] ?? null,
            'payment_partner_id' => $this->id('finance', $row['saleFinance'] ?? null),
        ]);
        $this->map['sales'][$row['saleId'] ?? $vehicle['carId']] = $sale->id;
        SaleExtra::query()->create(['id' => $sale->id, 'recorded_by' => 'H2O V3 import', 'vat_type_id' => $this->id('vat', $row['saleVatId'] ?? null), 'vat_scheme' => strtolower($row['saleVatType'] ?? 'qualifying'), 'odometer' => data_get($vehicle, 'carDetails.mileage', 0), 'odometer_type' => 'm', 'payment_method' => PaymentPartner::find($sale->payment_partner_id)?->name ?? 'Cash', 'trade_in' => strtolower($row['saleTradeIn'] ?? 'no'), 'trade_vehicle_id' => $this->id('stock', $row['saleTradeCar'] ?? null), 'custom_fields' => $row['saleCustomFields'] ?? [], 'sale_costs' => $row['saleCosts'] ?? []]);
        if ($sale->status === 'sold') {
            $net = $this->number((float) $sale->retail_price - (float) $sale->vat);
            $contact = Contact::find($customer);
            $this->register($sale, 'vehicle_sale', $sale->date->toDateString(), $contact, $sale->customer_name, $net, $sale->vat, $sale->retail_price, [[
                'source_type' => 'vehicle_sale', 'source_id' => $sale->id, 'description' => $vehicle['carRegistration'], 'quantity' => '1.000', 'unit_net' => $net,
                'vat_rate' => '0.00', 'net' => $net, 'vat' => $sale->vat, 'gross' => $sale->retail_price,
            ]], $sale->xero_id, 'H2O V3 sale #'.($row['saleId'] ?? $vehicle['carId']));
            SaleFinancial::query()->create(['sale_id' => $sale->id, 'dealer_id' => $this->dealerId, 'currency' => $this->currency, 'vat_scheme' => strtolower($row['saleVatType'] ?? 'qualifying'),
                'sale_vat_rate' => strtolower($row['saleVatType'] ?? '') === 'margin' ? '0.00' : (VatType::find($this->id('vat', $row['saleVatId'] ?? null))?->rate ?? '0.00'),
                'margin_vat_rate' => IrishMarginVatRate::forDate($sale->date), 'calculation_version' => 0,
                'vehicle_retail_gross' => $sale->retail_price, 'invoice_net' => $net, 'invoice_vat' => $sale->vat, 'invoice_gross' => $sale->retail_price,
                'accounting_net_profit' => $sale->net_profit, 'actual_net_profit' => $sale->net_profit, 'accounting_gross_profit' => $sale->gross_net_profit,
                'purchase_gross' => $this->number((float) ($vehicle['carPurchasePrice'] ?? 0) + (float) ($vehicle['carVAT'] ?? 0)), 'purchase_net' => $this->number($vehicle['carPurchasePrice'] ?? 0), 'purchase_vat' => $this->number($vehicle['carVAT'] ?? 0),
                'other_cost_net' => $this->number($costs), 'other_cost_vat' => $this->number($costVat), 'other_cost_gross' => $this->number($costs + $costVat),
                'total_cost_net' => $this->number((float) ($vehicle['carPurchasePrice'] ?? 0) + $costs), 'total_cost_vat' => $this->number((float) ($vehicle['carVAT'] ?? 0) + $costVat),
                'total_cost_gross' => $this->number((float) ($vehicle['carPurchasePrice'] ?? 0) + (float) ($vehicle['carVAT'] ?? 0) + $costs + $costVat),
                'profit_including_finance_subsidy' => $sale->net_profit, 'vehicle_output_vat' => $sale->vat,
                'input_hash' => hash('sha256', json_encode($row)), 'calculated_at' => now(), 'invoice_locked_at' => $sale->date]);
        }
    }

    private function jobCard(array $row): void
    {
        $registration = $row['jobReg'] ?? data_get($row, 'jobStoredDetails.car.reg', '');
        $job = JobCard::query()->create([
            'dealer_id' => $this->dealerId, 'created_by' => 'H2O V3 import', 'contact_id' => $this->id('contacts', data_get($row, 'jobStoredDetails.customer.id')),
            'contact_name' => data_get($row, 'jobStoredDetails.customer.name', ''), 'contact_email' => data_get($row, 'jobStoredDetails.customer.email', ''), 'contact_phone' => data_get($row, 'jobStoredDetails.customer.telephone', ''),
            'registration' => $registration, 'vehicle_id' => Vehicle::query()->where('dealer_id', $this->dealerId)->whereIn('id', array_values($this->map['stock'] ?? []))->where('registration', $registration)->value('id'),
            'status' => $this->status($row['jobStatus'] ?? 'active'), 'date' => $this->date(($row['jobDate'] ?? '').' '.($row['jobDropOff'] ?? ''), true), 'number' => $row['jobNumber'] ?? 0, 'total' => $this->number($row['jobTotal'] ?? 0), 'priority' => $row['jobPriority'] ?? 0,
            'vehicle_make' => data_get($row, 'jobStoredDetails.car.make', ''), 'vehicle_model' => data_get($row, 'jobStoredDetails.car.model', ''), 'vehicle_trim' => '', 'vehicle_vin' => data_get($row, 'jobStoredDetails.car.chassis_no', ''), 'address' => '', 'archived' => 0,
        ]);
        $this->map['jobcards'][$row['jobId']] = $job->id;
        JobCardExtra::query()->create(['id' => $job->id, 'collection' => $this->date(($row['jobDate'] ?? '').' '.($row['jobCollection'] ?? '')), 'technician_id' => $this->id('users', $row['jobTechnician'] ?? null), 'odometer' => data_get($row, 'jobStoredDetails.mileage', 0), 'odometer_type' => 'm', 'instructions' => $row['jobSpecialInstructions'] ?? '', 'next_service' => $this->date(data_get($row, 'jobNextService.date')), 'next_service_odometer' => data_get($row, 'jobNextService.mileage'), 'next_service_odometer_type' => 'm', 'final_check' => data_get($row, 'jobNextService.checkedBy'), 'final_check_date' => $this->date(data_get($row, 'jobNextService.checkedDate')), 'claim_number' => $row['jobClaimNumber'] ?? null, 'promotion_used' => $row['jobPromotion'] ?? null, 'annual_mileage' => $row['jobAnnualMileage'] ?? null, 'reference' => $row['jobReference'] ?? null, 'files' => json_encode(array_values(array_filter([$row['jobFile'] ?? null])))]);
        $documentLines = [];
        $netTotal = 0;
        $vatTotal = 0;
        foreach ($row['lines'] ?? [] as $order => $line) {
            $part = str_contains(strtolower($line['lineType'] ?? ''), 'parts');
            $net = (float) ($line['lineCost'] ?? 0);
            $vat = (float) ($line['lineVAT'] ?? 0);
            $qty = (float) ($line['lineQuantity'] ?? 0);
            $item = $this->id($part ? 'parts' : 'costs', $line['lineTypeId'] ?? null);
            $savedLine = JobCardLine::query()->create(['job_card_id' => $job->id, 'item_id' => $item ?? 0, 'item_type' => $part ? 'part' : 'cost', 'description' => $line['lineDescription'] ?? '', 'qty' => $this->number($qty), 'price' => $qty != 0 ? $this->number($net / $qty) : '0.00', 'vat' => $net != 0 ? $this->number($vat / $net * 100) : '0.00', 'discount' => $this->number($line['lineDiscount'] ?? 0), 'total' => $this->number($net), 'net_amount_snapshot' => $this->number($net), 'vat_amount_snapshot' => $this->number($vat), 'gross_amount_snapshot' => $this->number($net + $vat), 'code' => $part ? (Part::find($item)?->code ?? '') : '', 'processed' => $job->status === 'closed', 'order' => $order]);
            $netTotal += $net;
            $vatTotal += $vat;
            $documentLines[] = ['source_type' => 'job_card_line', 'source_id' => $savedLine->id, 'item_id' => $item ?? 0, 'item_type' => $savedLine->item_type, 'description' => $savedLine->description, 'quantity' => $savedLine->qty, 'unit_net' => $savedLine->price, 'vat_rate' => $savedLine->vat, 'net' => $this->number($net), 'vat' => $this->number($vat), 'gross' => $this->number($net + $vat)];
        }
        foreach ($row['faults'] ?? [] as $fault) {
            JobCardFault::query()->create(['job_card_id' => $job->id, 'description' => $fault['faultComment'] ?? '']);
        }
        foreach ($row['notes'] ?? [] as $note) {
            JobCardNoteCarriedOut::query()->create(['job_id' => $job->id, 'description' => $note['noteComment'] ?? '']);
        }
        if ($job->status === 'closed') {
            $job->update(['closed_at' => $job->date, 'closure_document_date' => $job->date->toDateString(), 'closure_net_total' => $this->number($netTotal), 'closure_vat_total' => $this->number($vatTotal), 'closure_gross_total' => $this->number($netTotal + $vatTotal)]);
            if ($job->contact_id && $documentLines) {
                $this->register($job, 'job_card', $job->date->toDateString(), Contact::find($job->contact_id), $job->contact_name, $this->number($netTotal), $this->number($vatTotal), $this->number($netTotal + $vatTotal), $documentLines, $row['jobXeroId'] ?? null, 'H2O V3 job card #'.$job->number);
            }
        }
    }

    private function register($source, string $sourceType, string $date, ?Contact $contact, string $name, string $net, string $vat, string $gross, array $lines, ?string $xeroId, string $reference): void
    {
        app(FinancialDocumentRegistrar::class)->register($source, $sourceType, [
            'family' => FinancialDocumentFamily::Invoice, 'direction' => FinancialDocumentDirection::Receivable, 'type' => FinancialDocumentType::Invoice,
            'number' => app(DealerDocumentNumber::class)->next($this->dealerId, 'invoice'), 'date' => $date, 'contact' => $contact, 'name' => $name,
            'address' => $contact?->address ?? [], 'email' => $contact?->email, 'phone' => $contact?->phone_number, 'currency' => $this->currency,
            'net' => $net, 'vat' => $vat, 'gross' => $gross, 'lines' => $lines, 'xero_id' => $xeroId, 'reference' => $reference,
        ], $this->actor);
    }

    private function id(string $kind, mixed $source): ?int
    {
        return $source ? ($this->map[$kind][$source] ?? null) : null;
    }

    private function contactName(?int $id): string
    {
        $contact = $id ? Contact::find($id) : null;

        return trim(($contact?->first_name ?? '').' '.($contact?->last_name ?? ''));
    }

    private function status(string $status): string
    {
        return in_array(strtolower($status), ['deleted', 'archived'], true) ? 'archived' : (in_array($status, ['closed', 'completed', 'cancelled'], true) ? $status : 'active');
    }

    private function number(mixed $value, int $precision = 2): string
    {
        if (! is_numeric($value) || ! is_finite((float) $value)) {
            throw ValidationException::withMessages(['package' => 'A monetary or stock value is not a valid number.']);
        }

        return number_format((float) $value, $precision, '.', '');
    }

    private function date(mixed $value, bool $required = false): ?string
    {
        if (empty($value) || str_starts_with(trim((string) $value), '0000-00-00')) {
            if ($required) {
                throw ValidationException::withMessages(['package' => 'A required transaction date is missing.']);
            }

            return null;
        }
        try {
            return Carbon::parse(trim((string) $value))->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            throw ValidationException::withMessages(['package' => 'The package contains an invalid transaction date.']);
        }
    }
}
