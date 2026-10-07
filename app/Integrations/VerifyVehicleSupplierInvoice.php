<?php

namespace App\Integrations;

use App\Models\Contact;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehiclePurchaseBill;
use App\Sales\Financials\DecimalMoney;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class VerifyVehicleSupplierInvoice
{
    public function __construct(private XeroAccountingClient $client) {}

    public function handle(Vehicle $vehicle, User $actor): array
    {
        Gate::forUser($actor)->authorize('sendSupplierInvoiceToXero', $vehicle);
        $id = $vehicle->xero_id;
        if (! Str::isUuid($id ?? '') || VehiclePurchaseBill::query()->forDealer($actor->dealer_id)->where('vehicle_id', $vehicle->id)->exists()) {
            $this->invalid('Open the prepared purchase bill to check its Xero export, or provide the existing supplier invoice link.');
        }
        $supplier = Contact::query()->forDealer($actor->dealer_id)->find($vehicle->supplier_id);
        if (! $supplier || ! Str::isUuid($supplier->xero_id ?? '') || ! $vehicle->date_bought) {
            $this->invalid('Select the linked Xero supplier and purchase date before checking this invoice.');
        }
        $currency = $vehicle->dealer->currency ?: 'EUR';
        $gross = DecimalMoney::cents((string) $vehicle->purchase_price);
        $import = $vehicle->extra?->import_data ?? [];
        if ($vehicle->extra?->imported === 'yes' && (float) ($import['price'] ?? 0) > 0) {
            $currency = match (strtolower((string) ($import['currency'] ?? 'euro'))) {
                'gbp', 'sterling', 'pound' => 'GBP', 'jpy', 'yen' => 'JPY', 'usd', 'dollar' => 'USD', default => 'EUR'
            };
            $net = DecimalMoney::cents(number_format((float) $import['price'], 2, '.', ''));
            if ((float) $vehicle->vat !== 0.0 && ! $vehicle->vatType) {
                $this->invalid('Select the purchase VAT type before checking this imported supplier invoice.');
            }
            $rate = (float) $vehicle->vat === 0.0 ? '0' : (string) $vehicle->vatType->rate;
            $gross = $net + DecimalMoney::percentage($net, DecimalMoney::rateBasisPoints($rate));
        }
        $tenant = $this->client->connection($actor->dealer_id)['tenant_id'];
        try {
            $response = $this->client->send($actor->dealer_id, $tenant, 'GET', 'Invoices/'.$id)->throw();
        } catch (ConnectionException|RequestException $exception) {
            $this->invalid('The existing supplier invoice could not be retrieved from Xero. Check the organisation and saved invoice link.');
        }
        $remote = $response->json('Invoices.0');
        $date = (string) ($remote['DateString'] ?? $remote['Date'] ?? '');
        if (preg_match('~^/Date\((\d+)~', $date, $match)) {
            $date = gmdate('Y-m-d', (int) ($match[1] / 1000));
        }
        if (! is_array($remote) || ($remote['InvoiceID'] ?? '') !== $id || ($remote['Type'] ?? '') !== 'ACCPAY'
            || ($remote['Contact']['ContactID'] ?? '') !== $supplier->xero_id || ($remote['CurrencyCode'] ?? '') !== $currency
            || substr($date, 0, 10) !== $vehicle->date_bought->toDateString()
            || ! in_array($remote['Status'] ?? '', ['DRAFT', 'SUBMITTED', 'AUTHORISED', 'PAID'], true)
            || $gross <= 0 || DecimalMoney::cents((string) ($remote['Total'] ?? -1)) !== $gross) {
            $this->invalid('The existing Xero invoice does not match this vehicle’s supplier, purchase date, currency and total. Review the saved link before sending again.');
        }

        return ['remote_id' => $id, 'remote_number' => $remote['InvoiceNumber'] ?? null, 'status' => $remote['Status'],
            'currency' => $currency, 'total' => $remote['Total'], 'amount_due' => $remote['AmountDue'] ?? null,
            'message' => 'The supplier invoice already exists in Xero. Its saved link has been verified.'];
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['xero' => $message]);
    }
}
