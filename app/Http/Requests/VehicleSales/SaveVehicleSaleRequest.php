<?php

namespace App\Http\Requests\VehicleSales;

use App\CustomFields\DealerCustomFieldManager;
use App\Models\Keyboard;
use App\Models\Sale;
use App\Models\SaleExtra;
use App\Models\VatType;
use App\Models\Vehicle;
use App\Models\VehicleModel;
use App\Sales\VehicleSaleAccessories;
use App\Sales\VehicleSaleStatus;
use App\Vehicles\VehicleStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class SaveVehicleSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $sale = $this->route('sale');

        return $sale
            ? ($this->user()?->can('update', Sale::query()->with('financial')->findOrFail($sale)) ?? false)
            : ($this->user()?->can('create', Sale::class) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $tradeIn = $this->input('trade_in_vehicle');
        if (is_array($tradeIn)) {
            $tradeIn['registration'] = strtoupper(preg_replace('/\s+/', ' ', trim((string) ($tradeIn['registration'] ?? ''))) ?? '');
            $tradeIn['chassis'] = strtoupper(preg_replace('/\s+/', '', trim((string) ($tradeIn['chassis'] ?? ''))) ?? '');
            foreach (['make_name', 'model_name', 'trim'] as $field) {
                $tradeIn[$field] = trim((string) ($tradeIn[$field] ?? ''));
            }
        }

        $this->merge([
            'status' => mb_strtolower(trim((string) $this->input('status'))),
            'key_terms' => trim((string) $this->input('key_terms')),
            'finance_subsidy' => $this->input('finance_subsidy', 0),
            'has_trade_in' => $this->boolean('has_trade_in'),
            'trade_in_vehicle' => $tradeIn,
        ]);
    }

    public function rules(): array
    {
        $dealerId = (int) $this->user()?->dealer_id;
        $tradeVehicleId = $this->existingTradeVehicleId();
        $activeVehicleRule = fn ($query) => $query
            ->where('dealer_id', $dealerId)
            ->whereIn('status', VehicleStatus::inventoryCycleValues());

        return [
            'customer_id' => ['required', 'integer', Rule::exists('contacts', 'id')->where(fn ($query) => $query
                ->where('dealer_id', $dealerId)
                ->whereIn('status', ['active', 'contact'])
                ->whereIn('type', ['customer', 'both']))],
            'salesperson_id' => ['required', 'integer', Rule::exists('users', 'id')->where(fn ($query) => $query
                ->where('dealer_id', $dealerId)->where('status', 'active')
                ->where(function ($query): void {
                    $query->whereRaw("LOWER(TRIM(COALESCE(permissions, ''))) IN (?, ?, ?, ?, ?)", [
                        'sales executive', 'sales manager', 'salesperson', 'administrator', 'super admin',
                    ])->orWhereRaw("LOWER(TRIM(COALESCE(type, ''))) IN (?, ?, ?)", [
                        'sales executive', 'sales manager', 'salesperson',
                    ]);
                }))],
            'vat_type_id' => ['required', 'integer', Rule::exists('vat_types', 'id')->where(fn ($query) => $query
                ->where('dealer_id', $dealerId)->where('status', 'active')->where('type', 'sales'))],
            'status' => ['required', Rule::in(VehicleSaleStatus::editableValues())],
            'sale_date' => ['required', 'date_format:Y-m-d'],
            'expected_date' => ['nullable', 'date_format:Y-m-d'],
            'retail_price' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'discount' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'finance_subsidy' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'odometer' => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'odometer_type' => ['required', Rule::in(['km', 'miles'])],
            'warranty_expiry' => ['nullable', 'date_format:Y-m-d'],
            'key_terms' => ['nullable', 'string', 'max:2000'],
            'payment_partner_id' => ['nullable', 'integer', Rule::exists('payment_partners', 'id')->where(fn ($query) => $query
                ->where('dealer_id', $dealerId)->where('status', 'active')->where('supports_sales_finance', true))],
            'finance_details' => ['nullable', 'array'],
            'finance_details.finance_type' => ['nullable', 'string', 'max:100'],
            'finance_details.repayment' => ['nullable', 'numeric', 'min:0'],
            'finance_details.term' => ['nullable', 'integer', 'min:1', 'max:240'],
            'finance_details.apr' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'finance_details.buy_back' => ['nullable', 'numeric', 'min:0'],
            'finance_details.settlement' => ['nullable', 'numeric', 'min:0'],
            'finance_details.cash_deposit' => ['nullable', 'numeric', 'min:0'],
            'finance_details.bank_reference_number' => ['nullable', 'string', 'max:255'],
            'has_trade_in' => ['required', 'boolean'],
            'trade_in_vehicle' => [Rule::excludeIf(fn (): bool => ! $this->boolean('has_trade_in')), 'required', 'array'],
            'trade_in_vehicle.registration' => [Rule::requiredIf(fn (): bool => $this->boolean('has_trade_in')), 'string', 'max:255', Rule::unique('vehicles', 'registration')->ignore($tradeVehicleId)->where($activeVehicleRule)],
            'trade_in_vehicle.chassis' => [Rule::requiredIf(fn (): bool => $this->boolean('has_trade_in')), 'string', 'max:255', Rule::unique('vehicles', 'chassis')->ignore($tradeVehicleId)->where($activeVehicleRule)],
            'trade_in_vehicle.model_id' => ['nullable', 'integer', Rule::exists('models', 'id')->where(fn ($query) => $query
                ->whereIn('id', VehicleModel::query()->availableToDealer($dealerId)->select('id')))],
            'trade_in_vehicle.make_name' => [Rule::requiredIf(fn (): bool => $this->boolean('has_trade_in')), 'string', 'max:255'],
            'trade_in_vehicle.model_name' => [Rule::requiredIf(fn (): bool => $this->boolean('has_trade_in')), 'string', 'max:255'],
            'trade_in_vehicle.trim' => [Rule::requiredIf(fn (): bool => $this->boolean('has_trade_in')), 'string', 'max:255'],
            'trade_in_vehicle.reg_book' => ['nullable', 'string', 'max:255'],
            'trade_in_vehicle.date_bought' => [Rule::requiredIf(fn (): bool => $this->boolean('has_trade_in')), 'date_format:Y-m-d'],
            'trade_in_vehicle.vat_type_id' => [Rule::requiredIf(fn (): bool => $this->boolean('has_trade_in')), 'integer', Rule::exists('vat_types', 'id')->where(fn ($query) => $query
                ->where('dealer_id', $dealerId)->where('status', 'active')->where('type', 'purchases')->where('parts', 0))],
            'trade_in_vehicle.vehicle_type_id' => [Rule::requiredIf(fn (): bool => $this->boolean('has_trade_in')), 'integer', Rule::exists('vehicle_types', 'id')->where(fn ($query) => $query
                ->where('dealer_id', $dealerId)->where('status', 'active'))],
            'trade_in_vehicle.category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('dealer_id', $dealerId)],
            'trade_in_vehicle.purchase_price' => [Rule::requiredIf(fn (): bool => $this->boolean('has_trade_in')), 'numeric', 'min:0', 'max:99999999.99'],
            'trade_in_vehicle.sticker_price' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'trade_in_vehicle.ready_for_sale' => [Rule::requiredIf(fn (): bool => $this->boolean('has_trade_in')), 'boolean'],
            'trade_in_vehicle.colour' => [Rule::requiredIf(fn (): bool => $this->boolean('has_trade_in')), 'string', 'max:255'],
            'trade_in_vehicle.engine' => [Rule::requiredIf(fn (): bool => $this->boolean('has_trade_in')), 'string', 'max:255'],
            'trade_in_vehicle.emissions' => ['nullable', 'string', 'max:11'],
            'trade_in_vehicle.body' => [Rule::requiredIf(fn (): bool => $this->boolean('has_trade_in')), 'string', 'max:255'],
            'trade_in_vehicle.year' => [Rule::requiredIf(fn (): bool => $this->boolean('has_trade_in')), 'integer', 'min:0', 'max:9999'],
            'trade_in_vehicle.first_reg' => ['nullable', 'date_format:Y-m-d'],
            'trade_in_vehicle.nct_expiry' => ['nullable', 'date_format:Y-m-d'],
            'trade_in_vehicle.fuel' => [Rule::requiredIf(fn (): bool => $this->boolean('has_trade_in')), 'string', 'max:35'],
            'trade_in_vehicle.odometer' => ['nullable', 'integer', 'min:0', 'max:999999999'],
            'trade_in_vehicle.odometer_type' => [Rule::requiredIf(fn (): bool => $this->boolean('has_trade_in')), Rule::in(['km', 'm'])],
            'trade_in_vehicle.key_location' => ['nullable', 'integer', Rule::exists('keyboards', 'id')->where(fn ($query) => $query
                ->where('dealer_id', $dealerId)->where('status', 'active'))],
            'trade_in_vehicle.key_position' => ['nullable', 'integer', 'min:1'],
            'trade_in_vehicle.advertise' => [Rule::requiredIf(fn (): bool => $this->boolean('has_trade_in')), 'boolean'],
            'trade_in_vehicle.imported' => [Rule::requiredIf(fn (): bool => $this->boolean('has_trade_in')), 'boolean'],
            'trade_in_vehicle.import_data' => ['nullable', 'array'],
            'trade_in_vehicle.import_data.original_registration' => ['nullable', 'string', 'max:255'],
            'trade_in_vehicle.import_data.currency' => ['nullable', Rule::in(['euro', 'sterling', 'yen'])],
            'trade_in_vehicle.import_data.price' => ['nullable', 'numeric', 'min:0'],
            'trade_in_vehicle.import_data.exchange_rate' => ['nullable', 'numeric', 'gt:0'],
            'trade_in_vehicle.owners' => ['nullable', 'integer', 'min:0', 'max:99'],
            'trade_in_vehicle.doors' => ['nullable', 'integer', 'min:0', 'max:99'],
            'trade_in_vehicle.bhp' => ['nullable', 'integer', 'min:0', 'max:999'],
            'trade_in_vehicle.mpg' => ['nullable', 'numeric', 'min:0', 'max:999'],
            'trade_in_vehicle.seats' => ['nullable', 'integer', 'min:0', 'max:99'],
            'trade_in_vehicle.transmission' => ['nullable', 'string', 'max:11'],
            'trade_in_vehicle.price_check' => ['sometimes', 'nullable', Rule::in(['green', 'orange', 'red', 'x'])],
            'trade_in_vehicle.salesperson_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('dealer_id', $dealerId)->where('status', 'active')],
            'trade_in_vehicle.road_tax' => ['nullable', 'string', 'max:4'],
            'trade_in_vehicle.tax_class' => ['nullable', 'string', 'max:100'],
            'company' => ['sometimes', 'nullable', 'string', Rule::in(collect($this->user()->dealer->multi_address ?? [])->pluck('location')->filter()->push('')->all())],
            'charges' => ['array', 'max:50'],
            'charges.*.description' => ['required', 'string', 'max:255'],
            'charges.*.net_amount' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'charges.*.vat_type_id' => ['nullable', 'integer', Rule::exists('vat_types', 'id')->where(fn ($query) => $query
                ->where('dealer_id', $dealerId)->where('status', 'active'))],
            'charges.*.vat_rate' => ['required', 'numeric', 'min:0', 'max:100'],
        ] + VehicleSaleAccessories::rules() + $this->tradeInCustomFieldRules($dealerId);
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ((float) $this->input('discount', 0) > (float) $this->input('retail_price', 0)) {
                $validator->errors()->add('discount', 'The discount cannot exceed the retail price.');
            }

            if (! $this->boolean('has_trade_in')) {
                return;
            }

            $allowance = (float) $this->input('trade_in_vehicle.purchase_price', 0);
            $vehicleSalePrice = max(
                0,
                (float) $this->input('retail_price', 0) - (float) $this->input('discount', 0),
            );
            if ($allowance > $vehicleSalePrice) {
                $validator->errors()->add(
                    'trade_in_vehicle.purchase_price',
                    'The trade-in allowance cannot exceed the vehicle sales invoice before additional charges.',
                );
            }

            $vatTypeId = (int) $this->input('trade_in_vehicle.vat_type_id', 0);
            if ($vatTypeId > 0 && ! $validator->errors()->has('trade_in_vehicle.vat_type_id')) {
                $vatType = VatType::query()
                    ->where('dealer_id', $this->user()->dealer_id)
                    ->find($vatTypeId);

                if ($vatType?->scheme !== 'margin') {
                    $validator->errors()->add(
                        'trade_in_vehicle.vat_type_id',
                        'VAT qualifying vehicles cannot be accepted as trade-ins. Record the vehicle as a separate purchase instead.',
                    );
                }
            }

            $keyboardId = (int) $this->input('trade_in_vehicle.key_location');
            $position = (int) $this->input('trade_in_vehicle.key_position');
            if (($keyboardId > 0) !== ($position > 0)) {
                $validator->errors()->add('trade_in_vehicle.key_position', 'Choose both a key board and position.');

                return;
            }

            if ($keyboardId === 0 || $validator->errors()->hasAny([
                'trade_in_vehicle.key_location',
                'trade_in_vehicle.key_position',
            ])) {
                return;
            }

            $keyboard = Keyboard::query()->where('dealer_id', $this->user()->dealer_id)->find($keyboardId);
            if (! $keyboard || $position > (int) $keyboard->positions) {
                $validator->errors()->add('trade_in_vehicle.key_position', 'The selected key position is outside this board.');

                return;
            }

            $inUse = Vehicle::query()->forCurrentDealer()->whereIn('status', VehicleStatus::inventoryCycleValues())
                ->when($this->existingTradeVehicleId() > 0, fn ($query) => $query->whereKeyNot($this->existingTradeVehicleId()))
                ->whereHas('extra', fn ($query) => $query->where('key_location', $keyboardId)->where('key_position', $position))
                ->exists();

            if ($inUse) {
                $validator->errors()->add('trade_in_vehicle.key_position', 'This key position is already assigned to an active vehicle.');
            }
        }];
    }

    private function existingTradeVehicleId(): int
    {
        $saleId = (int) ($this->route('sale') ?: 0);

        return $saleId > 0
            ? (int) SaleExtra::query()->whereKey($saleId)->value('trade_vehicle_id')
            : 0;
    }

    private function tradeInCustomFieldRules(int $dealerId): array
    {
        return collect(app(DealerCustomFieldManager::class)->rules($dealerId, 'current stock'))
            ->mapWithKeys(function (mixed $rules, string $field): array {
                $rules = collect($rules)->map(fn (mixed $rule): mixed => $rule === 'required'
                    ? Rule::requiredIf(fn (): bool => $this->boolean('has_trade_in'))
                    : $rule)->all();

                return ['trade_in_vehicle.'.$field => $rules];
            })
            ->all();
    }
}
