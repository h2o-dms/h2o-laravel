<?php

namespace App\Http\Requests\Vehicles;

use App\CustomFields\DealerCustomFieldManager;
use App\Models\Keyboard;
use App\Models\Vehicle;
use App\Models\VehicleExtra;
use App\Models\VehicleModel;
use App\Vehicles\VehicleStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

abstract class VehicleWriteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'registration' => $this->normalizedRegistration((string) $this->input('registration')),
            'chassis' => strtoupper(preg_replace('/\s+/', '', trim((string) $this->input('chassis'))) ?? ''),
            'make_name' => trim((string) $this->input('make_name')),
            'model_name' => trim((string) $this->input('model_name')),
            'trim' => trim((string) $this->input('trim')),
            'supplier_name' => trim((string) $this->input('supplier_name')),
        ]);
        if ($this->has('salesperson_id')) {
            $this->merge(['salesperson_id' => $this->integer('salesperson_id') ?: null]);
        }
    }

    public function rules(): array
    {
        $dealerId = (int) $this->user()->dealer_id;
        $vehicleId = (int) ($this->route('vehicle') ?: 0);
        $activeVehicleRule = fn ($query) => $query
            ->where('dealer_id', $dealerId)
            ->whereIn('status', VehicleStatus::inventoryCycleValues());

        return [
            'registration' => [
                'required',
                'string',
                'max:255',
                Rule::unique('vehicles', 'registration')->ignore($vehicleId)->where($activeVehicleRule),
            ],
            'chassis' => [
                'required',
                'string',
                'max:255',
                Rule::unique('vehicles', 'chassis')->ignore($vehicleId)->where($activeVehicleRule),
            ],
            'model_id' => ['nullable', 'integer', Rule::exists('models', 'id')->where(fn ($query) => $query
                ->whereIn('id', VehicleModel::query()->availableToDealer($dealerId)->select('id')))],
            'make_name' => ['required', 'string', 'max:255'],
            'model_name' => ['required', 'string', 'max:255'],
            'trim' => ['required', 'string', 'max:255'],
            'reg_book' => ['nullable', 'string', 'max:255'],
            'date_bought' => ['required', 'date'],
            'supplier_id' => [
                'required',
                'integer',
                Rule::exists('contacts', 'id')->where(fn ($query) => $query
                    ->where('dealer_id', $dealerId)
                    ->where('status', 'active')
                    ->whereIn('type', ['supplier', 'both'])),
            ],
            'supplier_name' => ['required', 'string', 'max:255'],
            'supplier_reference' => ['nullable', 'string', 'max:255'],
            'vat_type_id' => [
                'required',
                'integer',
                Rule::exists('vat_types', 'id')->where(fn ($query) => $query
                    ->where('dealer_id', $dealerId)
                    ->where('status', 'active')
                    ->where('type', 'purchases')
                    ->where('parts', 0)),
            ],
            'vehicle_type_id' => [
                'required',
                'integer',
                Rule::exists('vehicle_types', 'id')->where(fn ($query) => $query
                    ->where('dealer_id', $dealerId)
                    ->where('status', 'active')),
            ],
            'category_id' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id')->where('dealer_id', $dealerId),
            ],
            'salesperson_id' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where(fn ($query) => $query
                    ->where('dealer_id', $dealerId)
                    ->where('status', 'active')
                    ->where(function ($users): void {
                        $users->whereRaw("LOWER(TRIM(COALESCE(permissions, ''))) IN (?, ?, ?, ?, ?)", [
                            'sales executive', 'sales manager', 'salesperson', 'administrator', 'super admin',
                        ])->orWhereRaw("LOWER(TRIM(COALESCE(type, ''))) IN (?, ?, ?)", [
                            'sales executive', 'sales manager', 'salesperson',
                        ]);
                    })),
            ],
            'purchase_price' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'sticker_price' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'ready_for_sale' => ['required', 'boolean'],
            'colour' => ['required', 'string', 'max:255'],
            'engine' => ['required', 'string', 'max:255'],
            'emissions' => ['nullable', 'string', 'max:11'],
            'body' => ['required', 'string', 'max:255'],
            'year' => ['required', 'integer', 'min:0', 'max:9999'],
            'first_reg' => ['nullable', 'date'],
            'nct_expiry' => ['nullable', 'date'],
            'fuel' => ['required', 'string', 'max:35'],
            'odometer' => ['nullable', 'integer', 'min:0', 'max:999999999'],
            'odometer_type' => ['required', Rule::in(['km', 'm'])],
            'key_location' => [
                'nullable',
                'integer',
                Rule::exists('keyboards', 'id')->where(fn ($query) => $query
                    ->where('dealer_id', $dealerId)
                    ->where('status', 'active')),
            ],
            'key_position' => ['nullable', 'integer', 'min:1'],
            'advertise' => ['required', 'boolean'],
            'imported' => ['required', 'boolean'],
            'import_data' => ['nullable', 'array'],
            'import_data.original_registration' => ['nullable', 'string', 'max:255'],
            'import_data.currency' => ['nullable', Rule::in(['euro', 'sterling', 'yen'])],
            'import_data.price' => ['nullable', 'numeric', 'min:0'],
            'import_data.exchange_rate' => ['nullable', 'numeric', 'gt:0'],
            'owners' => ['nullable', 'integer', 'min:0', 'max:99'],
            'doors' => ['nullable', 'integer', 'min:0', 'max:99'],
            'bhp' => ['nullable', 'integer', 'min:0', 'max:999'],
            'mpg' => ['nullable', 'numeric', 'min:0', 'max:999'],
            'seats' => ['nullable', 'integer', 'min:0', 'max:99'],
            'transmission' => ['nullable', 'string', 'max:11'],
            'price_check' => ['sometimes', 'nullable', Rule::in(['green', 'orange', 'red', 'x'])],
        ] + app(DealerCustomFieldManager::class)->rules((int) $this->user()->dealer_id, 'current stock');
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['key_location', 'key_position'])) {
                return;
            }

            $keyboardId = $this->integer('key_location');
            $position = $this->integer('key_position');

            if (($keyboardId > 0) !== ($position > 0)) {
                $validator->errors()->add('key_position', 'Choose both a key board and position.');

                return;
            }

            if ($keyboardId === 0) {
                return;
            }

            $keyboard = Keyboard::query()
                ->where('dealer_id', $this->user()->dealer_id)
                ->find($keyboardId);

            if (! $keyboard || $position > (int) $keyboard->positions) {
                $validator->errors()->add('key_position', 'The selected key position is outside this board.');

                return;
            }

            $vehicleId = (int) ($this->route('vehicle') ?: 0);
            $stored = $vehicleId > 0 ? VehicleExtra::query()->find($vehicleId) : null;
            if ($stored && (int) $stored->key_location === $keyboardId && (int) $stored->key_position === $position) {
                return;
            }
            $inUse = Vehicle::query()
                ->forCurrentDealer()
                ->whereIn('status', VehicleStatus::inventoryCycleValues())
                ->when($vehicleId > 0, fn ($query) => $query->whereKeyNot($vehicleId))
                ->whereHas('extra', fn ($query) => $query
                    ->where('key_location', $keyboardId)
                    ->where('key_position', $position))
                ->exists();

            if ($inUse) {
                $validator->errors()->add('key_position', 'This key position is already assigned to a current-stock vehicle.');
            }
        }];
    }

    /** @return array<string, mixed> */
    public function vehicleAttributes(): array
    {
        return $this->safe()->only([
            'registration',
            'chassis',
            'make_name',
            'model_name',
            'trim',
            'reg_book',
            'date_bought',
            'supplier_id',
            'supplier_name',
            'supplier_reference',
            'vat_type_id',
            'salesperson_id',
            'purchase_price',
            'sticker_price',
        ]) + [
            'model_id' => $this->integer('model_id'),
            'category_id' => $this->integer('category_id'),
            'type_id' => $this->integer('vehicle_type_id'),
            'ready_for_sale' => $this->boolean('ready_for_sale') ? 'yes' : 'no',
        ];
    }

    /** @return array<string, mixed> */
    public function extraAttributes(): array
    {
        $attributes = $this->safe()->only([
            'colour',
            'engine',
            'emissions',
            'body',
            'year',
            'first_reg',
            'nct_expiry',
            'fuel',
            'odometer',
            'odometer_type',
            'key_location',
            'key_position',
            'import_data',
            'owners',
            'doors',
            'bhp',
            'mpg',
            'seats',
            'transmission',
            'price_check',
        ]);
        if ($this->filled('price_check')) {
            $existing = $this->route('vehicle') ? VehicleExtra::query()->find((int) $this->route('vehicle')) : null;
            if ($this->input('price_check') !== $existing?->price_check) {
                $attributes['last_check'] = $this->input('price_check') === 'x' ? null : now(config('h2o.display_timezone'))->toDateString();
            }
        }

        return array_replace($attributes, [
            'key_location' => $this->integer('key_location'),
            'key_position' => $this->integer('key_position'),
            'odometer' => $this->integer('odometer'),
            'advertise' => $this->boolean('advertise') ? 'yes' : 'no',
            'imported' => $this->boolean('imported') ? 'yes' : 'no',
            'import_data' => $this->input('import_data') ?? [],
            'custom' => app(DealerCustomFieldManager::class)->mergeValues(
                (int) $this->user()->dealer_id,
                'current stock',
                $this->existingCustomValues(),
                $this->input('custom_fields', []),
            ),
        ]);
    }

    private function existingCustomValues(): array
    {
        $vehicle = $this->route('vehicle');

        return is_numeric($vehicle)
            ? (VehicleExtra::query()->find((int) $vehicle)?->custom ?? [])
            : [];
    }

    private function normalizedRegistration(string $registration): string
    {
        return strtoupper(preg_replace('/\s+/', ' ', trim($registration)) ?? '');
    }
}
