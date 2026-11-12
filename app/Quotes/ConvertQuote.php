<?php

namespace App\Quotes;

use App\Http\Requests\JobCards\SaveJobCardRequest;
use App\Http\Requests\VehicleSales\SaveVehicleSaleRequest;
use App\Integrations\DealerIntegrationSettings;
use App\Integrations\MotorcheckLookupException;
use App\Integrations\MotorcheckVehicleLookup;
use App\JobCards\SaveJobCard;
use App\Models\Contact;
use App\Models\Dealer;
use App\Models\JobCard;
use App\Models\Link;
use App\Models\Part;
use App\Models\PartSale;
use App\Models\Quote;
use App\Models\QuoteLine;
use App\Models\Sale;
use App\Models\User;
use App\Models\VatType;
use App\Models\Vehicle;
use App\Models\VehicleModel;
use App\Parts\Sales\PostPartSale;
use App\Sales\Financials\DecimalMoney;
use App\Sales\SaveVehicleSale;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class ConvertQuote
{
    public function __construct(
        private SaveVehicleSale $sales,
        private SaveJobCard $jobs,
        private PostPartSale $parts,
    ) {}

    /** @param array<string, mixed> $data */
    public function handle(Quote $quote, array $data, User $actor): Model
    {
        if ($data['type'] === 'job' && $quote->type === 'service' && ! QuoteConversion::target($quote) && $quote->lead?->customer_id) {
            Gate::forUser($actor)->authorize('view', $quote);
            Gate::forUser($actor)->authorize('create', JobCard::class);
            $reg = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $data['registration'] ?? ''));
            $stock = Vehicle::query()->forDealer((int) $actor->dealer_id)
                ->whereIn('status', ['stock', 'booked', 'awaiting invoice', 'awaiting approval'])
                ->whereRaw("REPLACE(REPLACE(UPPER(registration), ' ', ''), '-', '') = ?", [$reg])->exists();
            if (! $stock && $reg !== '') {
                $link = Link::query()->forDealer((int) $actor->dealer_id)->where('status', 'active')
                    ->whereRaw("REPLACE(REPLACE(UPPER(registration), ' ', ''), '-', '') = ?", [$reg])->orderByDesc('id')->first();
                $data['vehicle_snapshot'] = ['vehicle_make' => $link?->make, 'vehicle_model' => $link?->model,
                    'vehicle_trim' => $link?->trim, 'vehicle_vin' => $link?->vin, 'previous_registration' => $link?->previous_registration];
                if (app(DealerIntegrationSettings::class)->motorcheckAvailable((int) $actor->dealer_id)) {
                    try {
                        $vehicle = app(MotorcheckVehicleLookup::class)->lookup((int) $actor->dealer_id, $reg)['vehicle'];
                        $data['vehicle_snapshot'] = array_replace($data['vehicle_snapshot'], [
                            'vehicle_make' => $vehicle['make_name'], 'vehicle_model' => $vehicle['model_name'],
                            'vehicle_trim' => $vehicle['trim'], 'vehicle_vin' => $vehicle['chassis'],
                            'vehicle_engine' => $vehicle['engine'], 'vehicle_fuel' => $vehicle['fuel'],
                            'date_first_reg' => $vehicle['first_reg'], 'previous_registration' => $vehicle['original_registration'],
                        ]);
                    } catch (MotorcheckLookupException $exception) {
                        report($exception);
                    }
                }
            }
        }

        return DB::transaction(function () use ($quote, $data, $actor): Model {
            Dealer::query()->whereKey($actor->dealer_id)->lockForUpdate()->firstOrFail();
            $quote = Quote::query()->forDealer((int) $actor->dealer_id)
                ->with(['lead', 'quoteLines'])->lockForUpdate()->findOrFail($quote->getKey());
            Gate::forUser($actor)->authorize('view', $quote);
            if (QuoteConversion::target($quote)) {
                throw ValidationException::withMessages(['quote' => 'This quote has already been converted.']);
            }
            $expectedType = $data['type'] === 'sale' ? 'sales' : 'service';
            if ($quote->type !== $expectedType) {
                throw ValidationException::withMessages(['type' => 'This conversion is not available for this quote type.']);
            }
            $contact = Contact::query()->forDealer((int) $actor->dealer_id)
                ->whereIn('status', ['active', 'contact'])->whereIn('type', ['customer', 'both'])
                ->find($quote->lead?->customer_id);
            if (! $contact) {
                throw ValidationException::withMessages(['contact_id' => 'Link an active customer contact to the lead before converting.']);
            }

            $target = match ($data['type']) {
                'sale' => $this->sale($quote, $contact, $data, $actor),
                'job' => $this->job($quote, $contact, $data, $actor),
                'parts' => $this->parts($quote, $contact, $actor),
            };
            $quote->update(['converted_type' => $data['type'], 'converted_id' => $target->getKey()]);

            return $target;
        }, 3);
    }

    private function sale(Quote $quote, Contact $contact, array $data, User $actor): Model
    {
        Gate::forUser($actor)->authorize('create', Sale::class);
        $vehicle = Vehicle::query()->forDealer((int) $actor->dealer_id)->with(['extra', 'vatType'])
            ->lockForUpdate()->findOrFail($data['vehicle_id'] ?? null);
        $stockLine = $quote->quoteLines->first(fn (QuoteLine $line): bool => $line->item_type === 'stock'
            && (int) $line->item_id === (int) $vehicle->getKey());
        if (! $stockLine || (float) $stockLine->quantity !== 1.0) {
            throw ValidationException::withMessages(['vehicle_id' => 'Select a vehicle quoted with quantity 1.']);
        }
        $vat = VatType::query()->forDealer((int) $actor->dealer_id)->where('status', 'active')
            ->where('type', 'sales')->where('applies_to_vehicles', true)->find($data['vat_type_id'] ?? null);
        if (! $vat || $vat->scheme !== $vehicle->vatType?->scheme) {
            throw ValidationException::withMessages(['vat_type_id' => 'Select an active vehicle sales VAT rate for the vehicle VAT scheme.']);
        }
        $charges = [];
        $deposits = [];
        $tradeValue = '0.00';
        foreach ($quote->quoteLines as $line) {
            if ($line->item_type === 'stock' || $line->item_type === 'part') {
                continue;
            }
            if (strcasecmp(trim((string) $line->code), 'Trade In') === 0) {
                $tradeValue = DecimalMoney::decimal(abs(DecimalMoney::cents((string) $line->net_amount)));
            } elseif (strcasecmp(trim((string) $line->description), 'Deposit to be Paid') === 0
                || strcasecmp(trim((string) $line->additional_description), 'Deposit to be Paid') === 0) {
                $deposits[] = ['amount' => (string) $line->gross_amount, 'note' => $line->description, 'source' => 'quote', 'received' => false];
            } else {
                $charges[] = ['description' => $line->description, 'net_amount' => $line->net_amount,
                    'vat_rate' => $line->vat_rate, 'vat_type_id' => $line->vat_type_id];
            }
        }
        $trade = $quote->trade_in;
        $tradeVehicle = $trade ? [
            'model_id' => VehicleModel::matchNames($trade['make'] ?? '', $trade['model'] ?? '', (int) $actor->dealer_id)?->id,
            'registration' => $trade['reg'] ?? '', 'chassis' => $trade['chassis'] ?? '',
            'make_name' => $trade['make'] ?? '', 'model_name' => $trade['model'] ?? '',
            'trim' => $trade['derivative'] ?? '', 'colour' => $trade['colour'] ?? '',
            'engine' => $trade['engine'] ?? '', 'body' => $trade['body'] ?? '',
            'fuel' => $trade['fuel'] ?? '', 'year' => $trade['year'] ?? null,
            'odometer' => $trade['mileage'] ?? 0, 'odometer_type' => ($trade['odometer_type'] ?? 'km') === 'miles' ? 'm' : 'km',
            'first_reg' => $trade['firstReg'] ?? null, 'nct_expiry' => $trade['nctExpiry'] ?? null,
            'date_bought' => now(config('h2o.display_timezone'))->toDateString(),
            'purchase_price' => $tradeValue, 'vehicle_type_id' => $data['trade_in_vehicle_type_id'] ?? null,
            'vat_type_id' => $data['trade_in_vat_type_id'] ?? null, 'ready_for_sale' => false,
            'advertise' => false, 'imported' => ! empty($trade['previousReg']),
            'import_data' => ['original_registration' => $trade['previousReg'] ?? null],
            'doors' => $trade['doors'] ?? null, 'seats' => $trade['seats'] ?? null,
            'transmission' => $trade['transmission'] ?? null, 'emissions' => isset($trade['emissions']) ? (string) $trade['emissions'] : null,
            'bhp' => $trade['bhp'] ?? null, 'mpg' => $trade['mpg'] ?? null, 'owners' => $trade['owners'] ?? null,
            'road_tax' => $trade['roadTax'] ?? null, 'tax_class' => $trade['taxClass'] ?? null,
        ] : null;
        $payload = [
            'customer_id' => $contact->getKey(), 'salesperson_id' => $data['salesperson_id'] ?? $quote->lead?->salesperson_id,
            'vat_type_id' => $vat->getKey(), 'status' => 'awaiting invoice',
            'sale_date' => now(config('h2o.display_timezone'))->toDateString(),
            'retail_price' => $stockLine->gross_amount, 'discount' => '0.00', 'finance_subsidy' => '0.00',
            'payment_partner_id' => null, 'key_terms' => $quote->note ?? '',
            'odometer' => $vehicle->extra?->odometer, 'odometer_type' => $vehicle->extra?->odometer_type ?: 'km',
            'charges' => $charges, 'has_trade_in' => $trade !== null, 'trade_in_vehicle' => $tradeVehicle,
        ];
        $request = SaveVehicleSaleRequest::create('/', 'POST', $payload);
        $request->setUserResolver(fn (): User => $actor);
        $validator = Validator::make($payload, $request->rules());
        $validator->after($request->after());
        $payload = $validator->validate();
        $sale = $this->sales->handle($vehicle, $payload, $actor);
        $sale->extra->update([
            'deposit_payments' => $deposits,
            'invoiced_method' => $quote->apr_name_snapshot ? [['apr' => $quote->apr_name_snapshot, 'periods' => $quote->apr_periods_snapshot]] : [],
        ]);

        return $sale;
    }

    private function job(Quote $quote, Contact $contact, array $data, User $actor): Model
    {
        Gate::forUser($actor)->authorize('create', JobCard::class);
        $lines = $quote->quoteLines->filter(fn (QuoteLine $line): bool => in_array($line->item_type, ['part', 'cost'], true))
            ->map(function (QuoteLine $line) use ($actor): array {
                $vatTypeId = $line->vat_type_id;
                $rate = $line->vat_rate;
                if ($line->item_type === 'part') {
                    $part = Part::query()->forDealer((int) $actor->dealer_id)->with('extra.serviceVatType')->findOrFail($line->item_id);
                    $vatTypeId = $part->extra?->service_vat_type_id;
                    $rate = $part->extra?->serviceVatType?->rate ?? $part->extra?->service_vat ?? $rate;
                }

                return [...QuoteData::line($line), 'vat_type_id' => $vatTypeId, 'vat_rate' => $rate];
            })->values()->all();
        if (! $lines) {
            throw ValidationException::withMessages(['quote' => 'This quote has no cost or part lines to convert to a job card.']);
        }
        $registration = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $data['registration'] ?? ''));
        $vehicle = $registration === '' ? null : Vehicle::query()->forDealer((int) $actor->dealer_id)
            ->whereIn('status', ['stock', 'booked', 'awaiting invoice', 'awaiting approval'])
            ->whereRaw("REPLACE(REPLACE(UPPER(registration), ' ', ''), '-', '') = ?", [$registration])
            ->orderByDesc('id')->first();
        $payload = ($data['vehicle_snapshot'] ?? []) + [
            'vehicle_id' => $vehicle?->id,
            'contact_id' => $contact->getKey(), 'registration' => $registration,
            'date' => now(config('h2o.display_timezone'))->format('Y-m-d\TH:i'),
            'status' => 'active', 'priority' => 0, 'lines' => $lines, 'faults' => [], 'schedules' => [], 'vehicle_detail' => [],
            'reference' => QuoteData::documentLabel($quote), 'instructions' => $quote->note,
        ];
        $payload = Validator::make($payload, (new SaveJobCardRequest)->rules())->validate() + ['vehicle_detail' => []];

        return $this->jobs->handle($payload, $actor);
    }

    private function parts(Quote $quote, Contact $contact, User $actor): Model
    {
        Gate::forUser($actor)->authorize('create', PartSale::class);
        $lines = $quote->quoteLines->where('item_type', 'part')->map(fn (QuoteLine $line): array => [
            'part_id' => $line->item_id, 'quantity' => (string) $line->quantity,
            'unit_price_net' => (string) $line->unit_price_net, 'discount_rate' => (string) $line->discount_rate,
            'vat_rate' => (string) $line->vat_rate, 'additional_description' => $line->additional_description,
        ])->values()->all();
        if (! $lines) {
            throw ValidationException::withMessages(['quote' => 'This quote has no part lines to invoice.']);
        }

        return $this->parts->handle([
            'type' => 'invoice', 'customer_id' => $contact->getKey(), 'lines' => $lines,
            'document_date' => now(config('h2o.display_timezone'))->toDateString(),
            'reference' => 'Quote '.QuoteData::documentLabel($quote),
        ], $actor);
    }
}
