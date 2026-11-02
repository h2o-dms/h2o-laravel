<?php

namespace App\Sales;

use App\Documents\DealerDocumentNumber;
use App\FinancialDocuments\FinancialDocumentDirection;
use App\FinancialDocuments\FinancialDocumentFamily;
use App\FinancialDocuments\FinancialDocumentRegistrar;
use App\FinancialDocuments\FinancialDocumentType;
use App\Integrations\DealerIntegrationSettings;
use App\Models\Contact;
use App\Models\FinancialDocument;
use App\Models\Part;
use App\Models\Sale;
use App\Models\User;
use App\Sales\Financials\DecimalMoney;
use DomainException;

final class PostVehicleSaleInvoice
{
    public function __construct(
        private readonly DealerDocumentNumber $numbers,
        private readonly FinancialDocumentRegistrar $documents,
        private readonly DealerIntegrationSettings $integrations,
    ) {}

    public function handle(Sale $sale, User $actor): FinancialDocument
    {
        $sale->load([
            'charges', 'customer', 'dealer', 'financial', 'financialDocument',
            'vehicle.vehicleType',
        ]);

        if ($sale->financialDocument) {
            return $sale->financialDocument;
        }

        if (! $sale->financial || ! $sale->customer || ! $sale->vehicle) {
            throw new DomainException('A complete vehicle sale financial snapshot is required before invoicing.');
        }

        $financial = $sale->financial;
        $vehicleNet = DecimalMoney::cents($financial->invoice_net)
            - DecimalMoney::cents($financial->sale_charges_net);
        $vehicleVat = DecimalMoney::cents($financial->invoice_vat)
            - DecimalMoney::cents($financial->sale_charges_vat);
        $vehicleGross = $vehicleNet + $vehicleVat;
        $vehicle = $sale->vehicle;
        $customer = $sale->customer;
        $vehicleCode = $this->integrations->xeroAccountCode(
            (int) $sale->dealer_id,
            $this->isNewVehicle($sale) ? 'new_vehicle_sales' : 'used_vehicle_sales',
        );
        $vehicleCode = $vehicle->vehicleType?->xeroCode('sales', $financial->vat_scheme, $vehicleCode) ?? $vehicleCode;
        $vehicleDescription = trim(implode(' ', array_filter([
            $vehicle->registration,
            $vehicle->make_name,
            $vehicle->model_name,
            $vehicle->trim,
        ]))) ?: "Vehicle #{$vehicle->getKey()}";
        $lines = [[
            'source_type' => 'vehicle_sale_vehicle',
            'source_id' => (int) $sale->getKey(),
            'item_id' => (int) $vehicle->getKey(),
            'item_type' => 'vehicle',
            'code' => $vehicle->stock_number ? (string) $vehicle->stock_number : $vehicle->registration,
            'description' => $vehicleDescription,
            'quantity' => '1.000',
            'unit_net' => DecimalMoney::decimal($vehicleNet),
            'discount' => '0.00',
            'vat_rate' => (string) ($financial->vat_scheme === 'margin'
                ? $financial->margin_vat_rate
                : $financial->sale_vat_rate),
            'net' => DecimalMoney::decimal($vehicleNet),
            'vat' => DecimalMoney::decimal($vehicleVat),
            'gross' => DecimalMoney::decimal($vehicleGross),
            'xero_code' => $vehicleCode,
        ]];

        foreach ($sale->charges->where('status', 'active')->sortBy('sort_order') as $charge) {
            $lines[] = [
                'source_type' => 'vehicle_sale_charge',
                'source_id' => (int) $charge->getKey(),
                'description' => $charge->description,
                'quantity' => '1.000',
                'unit_net' => (string) $charge->net_amount,
                'discount' => '0.00',
                'vat_rate' => (string) $charge->vat_rate,
                'net' => (string) $charge->net_amount,
                'vat' => (string) $charge->vat_amount,
                'gross' => (string) $charge->gross_amount,
                'xero_code' => $vehicleCode,
            ];
        }

        foreach (VehicleSaleAccessories::charges($sale->extra?->sale_accessories ?? []) as $accessory) {
            $part = Part::query()->forDealer($sale->dealer_id)->with('extra')->find($accessory['part_id']);
            $lines[] = [
                'source_type' => 'vehicle_sale_accessory', 'source_id' => $accessory['line_id'],
                'item_type' => 'part', 'item_id' => $accessory['part_id'], 'description' => $accessory['description'],
                'quantity' => $accessory['quantity'], 'unit_net' => $accessory['unit_net'], 'discount' => '0.00',
                'vat_rate' => $accessory['vat_rate'], 'net' => $accessory['net_amount'], 'vat' => $accessory['vat_amount'],
                'gross' => $accessory['gross_amount'],
                'xero_code' => $part?->extra?->xero_s_code ?: $this->integrations->xeroAccountCode((int) $sale->dealer_id, 'job_card_parts_sales'),
            ];
        }

        return $this->documents->register($sale, 'vehicle_sale', [
            'family' => FinancialDocumentFamily::Invoice,
            'direction' => FinancialDocumentDirection::Receivable,
            'type' => FinancialDocumentType::Invoice,
            'number' => $this->numbers->next((int) $sale->dealer_id, FinancialDocumentFamily::Invoice->value),
            'date' => $sale->date->setTimezone(config('h2o.display_timezone'))->toDateString(),
            'contact' => $customer,
            'name' => $this->contactName($customer),
            'address' => $customer->address ?? [],
            'email' => $customer->email,
            'phone' => $customer->mobile ?: $customer->phone_number,
            'reference' => $vehicle->registration ?: ($vehicle->stock_number ? (string) $vehicle->stock_number : null),
            'currency' => $financial->currency ?: ($sale->dealer?->currency ?: 'EUR'),
            'net' => (string) $financial->invoice_net,
            'vat' => (string) $financial->invoice_vat,
            'gross' => (string) $financial->invoice_gross,
            'xero_id' => $sale->xero_id,
            'lines' => $lines,
        ], $actor);
    }

    private function isNewVehicle(Sale $sale): bool
    {
        $type = strtolower(trim(implode(' ', array_filter([
            $sale->vehicle?->vehicleType?->type,
            $sale->vehicle?->vehicleType?->name,
        ]))));

        return str_contains($type, 'new');
    }

    private function contactName(Contact $contact): string
    {
        return trim((string) $contact->name)
            ?: trim(implode(' ', array_filter([$contact->first_name, $contact->last_name])))
            ?: "Contact #{$contact->getKey()}";
    }
}
