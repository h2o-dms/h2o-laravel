<?php

namespace App\Integrations;

use App\Contacts\ContactData;
use App\Documents\DealerDocumentNumber;
use App\FinancialDocuments\FinancialDocumentDirection;
use App\FinancialDocuments\FinancialDocumentFamily;
use App\FinancialDocuments\FinancialDocumentRegistrar;
use App\FinancialDocuments\FinancialDocumentType;
use App\Models\Contact;
use App\Models\Dealer;
use App\Models\Integration;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehiclePurchaseBill;
use App\Sales\Financials\DecimalMoney;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class PrepareVehiclePurchaseBill
{
    public function handle(int $vehicleId, User $actor): VehiclePurchaseBill
    {
        Gate::forUser($actor)->authorize('updateAny', Integration::class);

        return DB::transaction(function () use ($vehicleId, $actor): VehiclePurchaseBill {
            $dealer = Dealer::query()->whereKey($actor->dealer_id)->lockForUpdate()->firstOrFail();
            $vehicle = Vehicle::query()->forDealer($actor->dealer_id)->with(['extra', 'vatType', 'vehicleType'])->lockForUpdate()->findOrFail($vehicleId);
            Gate::forUser($actor)->authorize('view', $vehicle);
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
            if ($vehicle->extra?->imported === 'yes' && (float) ($import['price'] ?? 0) > 0) {
                $currency = match (strtolower((string) ($import['currency'] ?? 'euro'))) {
                    'gbp', 'sterling', 'pound' => 'GBP', 'usd', 'dollar' => 'USD', default => 'EUR'
                };
                $net = DecimalMoney::cents(number_format((float) $import['price'], 2, '.', ''));
                $vat = DecimalMoney::percentage($net, DecimalMoney::rateBasisPoints($effectiveRate));
                $gross = $net + $vat;
            }
            if ($gross <= 0 || $vat < 0 || $net <= 0 || abs(DecimalMoney::percentage($net, DecimalMoney::rateBasisPoints($effectiveRate)) - $vat) > 1) {
                throw ValidationException::withMessages(['vehicle' => 'The purchase net amount, VAT and selected VAT percentage do not reconcile. Correct them before preparing the bill.']);
            }
            $contact = ContactData::forShow($supplier);
            $bill = VehiclePurchaseBill::query()->create(['dealer_id' => $actor->dealer_id, 'vehicle_id' => $vehicle->id]);
            $settings = app(DealerIntegrationSettings::class);
            $code = $vehicle->vehicleType?->xero_p_code ?: $settings->xeroAccountCode($actor->dealer_id, $vehicle->isNewVehicle() ? 'new_vehicle_purchases' : 'used_vehicle_purchases');
            app(FinancialDocumentRegistrar::class)->register($bill, 'vehicle_purchase', [
                'family' => FinancialDocumentFamily::SupplierInvoice, 'direction' => FinancialDocumentDirection::Payable, 'type' => FinancialDocumentType::Invoice,
                'number' => app(DealerDocumentNumber::class)->next($actor->dealer_id, FinancialDocumentFamily::SupplierInvoice->value),
                'date' => $vehicle->date_bought->toDateString(), 'contact' => $supplier, 'name' => $contact['display_name'],
                'address' => $contact['address'], 'email' => $supplier->email, 'phone' => $supplier->phone_number ?: $supplier->mobile,
                'reference' => trim($vehicle->stock_number.' '.$vehicle->registration), 'currency' => $currency,
                'net' => DecimalMoney::decimal($net), 'vat' => DecimalMoney::decimal($vat), 'gross' => DecimalMoney::decimal($gross),
                'lines' => [['source_type' => 'vehicle_purchase', 'source_id' => $bill->id, 'item_type' => 'vehicle', 'item_id' => $vehicle->id,
                    'code' => $vehicle->stock_number, 'description' => trim($vehicle->make_name.' '.$vehicle->model_name.' '.$vehicle->registration.' VIN '.$vehicle->chassis),
                    'quantity' => '1.000', 'unit_net' => DecimalMoney::decimal($net), 'vat_rate' => $effectiveRate,
                    'net' => DecimalMoney::decimal($net), 'vat' => DecimalMoney::decimal($vat), 'gross' => DecimalMoney::decimal($gross), 'xero_code' => $code]],
            ], $actor);

            return $bill->refresh();
        });
    }
}
