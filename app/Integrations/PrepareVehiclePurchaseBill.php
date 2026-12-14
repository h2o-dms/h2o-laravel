<?php

namespace App\Integrations;

use App\Contacts\ContactData;
use App\Documents\DealerDocumentNumber;
use App\FinancialDocuments\FinancialDocumentDirection;
use App\FinancialDocuments\FinancialDocumentFamily;
use App\FinancialDocuments\FinancialDocumentRegistrar;
use App\FinancialDocuments\FinancialDocumentType;
use App\Models\AppliedCost;
use App\Models\Contact;
use App\Models\Dealer;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehiclePurchaseBill;
use App\Sales\Financials\DecimalMoney;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class PrepareVehiclePurchaseBill
{
    public function handle(int $vehicleId, User $actor, bool $fromWorkflow = false): VehiclePurchaseBill
    {
        return DB::transaction(function () use ($vehicleId, $actor, $fromWorkflow): VehiclePurchaseBill {
            $dealer = Dealer::query()->whereKey($actor->dealer_id)->lockForUpdate()->firstOrFail();
            $vehicle = Vehicle::query()->forDealer($actor->dealer_id)->with(['extra', 'vatType', 'vehicleType'])->lockForUpdate()->findOrFail($vehicleId);
            if ($fromWorkflow) {
                Gate::forUser($actor)->authorize('create', Vehicle::class);
                abort_unless($vehicle->isCurrentStock(), 422, 'This vehicle is no longer in current stock.');
            } else {
                Gate::forUser($actor)->authorize('prepareSupplierInvoice', $vehicle);
            }
            if ($existing = VehiclePurchaseBill::query()->forDealer($actor->dealer_id)->where('vehicle_id', $vehicle->id)->first()) {
                return $existing;
            }
            $supplier = Contact::query()->forDealer($actor->dealer_id)->whereIn('status', ['active', 'contact'])->whereIn('type', ['supplier', 'both'])->find($vehicle->supplier_id);
            $vatType = $vehicle->vatType;
            if (! $supplier || ! $vehicle->date_bought || ! $vatType || (int) $vatType->dealer_id !== (int) $actor->dealer_id || $vatType->type !== 'purchases') {
                throw ValidationException::withMessages(['vehicle' => 'Select a dealer supplier, purchase date and purchase VAT type before preparing the bill.']);
            }
            if (filled($vehicle->xero_id)) {
                throw ValidationException::withMessages(['vehicle' => 'This vehicle already has a Xero purchase reference. Verify the existing bill before creating another.']);
            }
            $currency = $dealer->currency ?: 'EUR';
            $gross = DecimalMoney::cents((string) $vehicle->purchase_price);
            $vat = DecimalMoney::cents((string) ($vehicle->vat ?? '0.00'));
            $net = $gross - $vat;
            $effectiveRate = $vat === 0 ? '0.00' : (string) $vatType->rate;
            $import = $vehicle->extra?->import_data ?? [];
            if (! $vehicle->extra?->demo_source_id && $vehicle->extra?->imported === 'yes' && (float) ($import['price'] ?? 0) > 0) {
                $currency = match (strtolower((string) ($import['currency'] ?? 'euro'))) {
                    'gbp', 'sterling', 'pound' => 'GBP', 'usd', 'dollar' => 'USD', 'jpy', 'yen' => 'JPY', default => 'EUR'
                };
                $net = DecimalMoney::cents(number_format((float) $import['price'], 2, '.', ''));
                $vat = DecimalMoney::percentage($net, DecimalMoney::rateBasisPoints($effectiveRate));
                $gross = $net + $vat;
            }
            if ($gross <= 0) {
                throw ValidationException::withMessages(['vehicle' => 'Enter a positive purchase price before preparing the Xero supplier invoice.']);
            }
            if ($vat < 0 || $net <= 0 || abs(DecimalMoney::percentage($net, DecimalMoney::rateBasisPoints($effectiveRate)) - $vat) > 1) {
                throw ValidationException::withMessages(['vehicle' => 'The purchase net amount, VAT and selected VAT percentage do not reconcile. Correct them before preparing the bill.']);
            }
            $contact = ContactData::forShow($supplier);
            $bill = VehiclePurchaseBill::query()->create(['dealer_id' => $actor->dealer_id, 'vehicle_id' => $vehicle->id]);
            $settings = app(DealerIntegrationSettings::class);
            $fallback = $settings->xeroAccountCode($actor->dealer_id, $vehicle->isNewVehicle() ? 'new_vehicle_purchases' : 'used_vehicle_purchases');
            $code = $vehicle->vehicleType?->xeroCode('purchase', $vatType->scheme, $fallback) ?? $fallback;
            $lines = [['source_type' => 'vehicle_purchase', 'source_id' => $bill->id, 'item_type' => 'vehicle', 'item_id' => $vehicle->id,
                'code' => $vehicle->stock_number, 'description' => trim($vehicle->make_name.' '.$vehicle->model_name.' '.$vehicle->registration.' VIN '.$vehicle->chassis),
                'quantity' => '1.000', 'unit_net' => DecimalMoney::decimal($net), 'vat_rate' => $effectiveRate,
                'net' => DecimalMoney::decimal($net), 'vat' => DecimalMoney::decimal($vat), 'gross' => DecimalMoney::decimal($gross), 'xero_code' => $code]];
            $costs = $vehicle->extra?->imported === 'yes' ? collect() : AppliedCost::query()->forDealer($actor->dealer_id)
                ->where('vehicle_id', $vehicle->id)->where('status', 'active')->where('is_supplier_invoice', true)->orderBy('id')->get();
            foreach ($costs as $cost) {
                $costNet = DecimalMoney::cents($cost->amount);
                $costVat = DecimalMoney::cents($cost->vat);
                $lines[] = ['source_type' => 'vehicle_purchase_cost', 'source_id' => $cost->id, 'item_type' => 'cost', 'item_id' => $cost->cost_id,
                    'description' => $cost->cost_name_snapshot ?: 'Purchase cost', 'quantity' => '1.000', 'unit_net' => $cost->amount,
                    'vat_rate' => $cost->vat_rate, 'net' => $cost->amount, 'vat' => $cost->vat,
                    'gross' => DecimalMoney::decimal($costNet + $costVat), 'xero_code' => trim((string) $cost->xero_code_snapshot) ?: $code];
                $net += $costNet;
                $vat += $costVat;
                $gross += $costNet + $costVat;
            }
            app(FinancialDocumentRegistrar::class)->register($bill, 'vehicle_purchase', [
                'family' => FinancialDocumentFamily::SupplierInvoice, 'direction' => FinancialDocumentDirection::Payable, 'type' => FinancialDocumentType::Invoice,
                'number' => app(DealerDocumentNumber::class)->next($actor->dealer_id, FinancialDocumentFamily::SupplierInvoice->value),
                'date' => $vehicle->date_bought->toDateString(), 'contact' => $supplier, 'name' => $contact['display_name'],
                'address' => $contact['address'], 'email' => $supplier->email, 'phone' => $supplier->phone_number ?: $supplier->mobile,
                'reference' => $vehicle->extra?->demo_source_id
                    ? trim('Self Invoice '.$vehicle->stock_number.' '.$vehicle->registration)
                    : (trim((string) $vehicle->supplier_reference) ?: trim($vehicle->stock_number.' '.$vehicle->registration)), 'currency' => $currency,
                'net' => DecimalMoney::decimal($net), 'vat' => DecimalMoney::decimal($vat), 'gross' => DecimalMoney::decimal($gross),
                'lines' => $lines,
            ], $actor);

            return $bill->refresh();
        });
    }
}
