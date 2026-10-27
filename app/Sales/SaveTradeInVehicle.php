<?php

namespace App\Sales;

use App\CustomFields\DealerCustomFieldManager;
use App\Models\Contact;
use App\Models\User;
use App\Models\VatType;
use App\Models\Vehicle;
use App\Models\VehicleExtra;
use App\Models\VehicleType;
use App\Vehicles\VehicleStatus;

final class SaveTradeInVehicle
{
    public function __construct(private readonly DealerCustomFieldManager $customFields) {}

    /** @param array<string, mixed> $data */
    public function handle(array $data, Contact $customer, User $actor, ?Vehicle $vehicle = null): Vehicle
    {
        $dealerId = (int) $actor->dealer_id;
        $vehicleType = VehicleType::query()->where('dealer_id', $dealerId)->where('status', 'active')
            ->findOrFail($data['vehicle_type_id']);
        $vatType = VatType::query()->where('dealer_id', $dealerId)->where('status', 'active')
            ->where('type', 'purchases')->where('parts', 0)->findOrFail($data['vat_type_id']);
        $purchasePrice = round((float) $data['purchase_price'], 2);
        $existingCustom = $vehicle?->extra?->custom ?? [];

        $vehicle ??= new Vehicle([
            'dealer_id' => $dealerId,
            'created_date' => now('UTC'),
            'added_by' => $actor->name,
            'stock_number' => ((int) Vehicle::query()->where('dealer_id', $dealerId)->max('stock_number')) + 1,
        ]);

        $vehicle->fill([
            'dealer_id' => $dealerId,
            'registration' => $data['registration'],
            'chassis' => $data['chassis'],
            'model_id' => (int) ($data['model_id'] ?? 0),
            'make_name' => $data['make_name'],
            'model_name' => $data['model_name'],
            'trim' => $data['trim'],
            'reg_book' => $data['reg_book'] ?? '',
            'status' => VehicleStatus::TradeIn->value,
            'purchase_price' => $purchasePrice,
            'vat_type_id' => $vatType->getKey(),
            'date_bought' => $data['date_bought'],
            'supplier_id' => $customer->getKey(),
            'supplier_name' => $this->contactName($customer),
            'salesperson_id' => array_key_exists('salesperson_id', $data) ? $data['salesperson_id'] : $vehicle->salesperson_id,
            'sticker_price' => $data['sticker_price'] ?? 0,
            'category_id' => (int) ($data['category_id'] ?? 0),
            'type' => strtolower((string) $vehicleType->type),
            'ready_for_sale' => ! empty($data['ready_for_sale']) ? 'yes' : 'no',
            'vat' => $this->inclusiveVat($purchasePrice, (float) $vatType->rate),
            'total_cost' => $purchasePrice,
            'total_cost_inc_vat' => $purchasePrice,
            'archive' => false,
            'archive_reason' => null,
            'archive_by' => null,
            'type_id' => $vehicleType->getKey(),
        ])->save();

        $priceCheck = $data['price_check'] ?? $vehicle->extra?->price_check ?: 'orange';
        $lastCheck = $vehicle->extra?->last_check;
        if (filled($data['price_check'] ?? null) && $priceCheck !== $vehicle->extra?->price_check) {
            $lastCheck = $priceCheck === 'x' ? null : now(config('h2o.display_timezone'))->toDateString();
        }
        VehicleExtra::query()->updateOrCreate(['id' => $vehicle->getKey()], [
            'colour' => $data['colour'],
            'engine' => $data['engine'],
            'body' => $data['body'],
            'first_reg' => $data['first_reg'] ?? null,
            'nct_expiry' => $data['nct_expiry'] ?? null,
            'year' => $data['year'],
            'fuel' => $data['fuel'],
            'odometer' => $data['odometer'] ?? 0,
            'odometer_type' => $data['odometer_type'],
            'key_location' => $data['key_location'] ?? 0,
            'key_position' => $data['key_position'] ?? 0,
            'advertise' => ! empty($data['advertise']) ? 'yes' : 'no',
            'imported' => ! empty($data['imported']) ? 'yes' : 'no',
            'import_data' => $data['import_data'] ?? [],
            'custom' => $this->customFields->mergeValues(
                $dealerId,
                'current stock',
                $existingCustom,
                $data['custom_fields'] ?? [],
            ),
            'trade_in' => 'yes',
            'trade_in_contact_id' => $customer->getKey(),
            'price_check' => $priceCheck,
            'last_check' => $lastCheck,
            'features' => $vehicle->extra?->features ?? [],
            'exciting_features' => $vehicle->extra?->exciting_features ?? [],
            'emissions' => $data['emissions'] ?? null,
            'mpg' => $data['mpg'] ?? null,
            'owners' => $data['owners'] ?? null,
            'doors' => $data['doors'] ?? null,
            'bhp' => $data['bhp'] ?? null,
            'seats' => $data['seats'] ?? null,
            'transmission' => $data['transmission'] ?? null,
            'road_tax' => $data['road_tax'] ?? $vehicle->extra?->road_tax,
            'tax_class' => $data['tax_class'] ?? $vehicle->extra?->tax_class,
        ]);

        return $vehicle->fresh(['extra']);
    }

    private function inclusiveVat(float $amount, float $rate): float
    {
        return $rate <= 0 ? 0 : round(($amount / (100 + $rate)) * $rate, 2);
    }

    private function contactName(Contact $contact): string
    {
        return trim((string) $contact->name)
            ?: trim(implode(' ', array_filter([$contact->first_name, $contact->last_name])))
            ?: "Contact #{$contact->getKey()}";
    }
}
