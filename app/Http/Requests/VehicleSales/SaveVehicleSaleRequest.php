<?php

namespace App\Http\Requests\VehicleSales;

use App\Models\Sale;
use App\Sales\VehicleSaleStatus;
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
        $this->merge([
            'status' => mb_strtolower(trim((string) $this->input('status'))),
            'key_terms' => trim((string) $this->input('key_terms')),
            'finance_subsidy' => $this->input('finance_subsidy', 0),
        ]);
    }

    public function rules(): array
    {
        $dealerId = (int) $this->user()?->dealer_id;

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
            'status' => ['required', Rule::in(VehicleSaleStatus::values())],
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
            'trade_vehicle_id' => ['nullable', 'integer', Rule::exists('vehicles', 'id')->where(fn ($query) => $query
                ->where('dealer_id', $dealerId)->where('status', 'stock'))],
            'charges' => ['array', 'max:50'],
            'charges.*.description' => ['required', 'string', 'max:255'],
            'charges.*.net_amount' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'charges.*.vat_type_id' => ['nullable', 'integer', Rule::exists('vat_types', 'id')->where(fn ($query) => $query
                ->where('dealer_id', $dealerId)->where('status', 'active'))],
            'charges.*.vat_rate' => ['required', 'numeric', 'min:0', 'max:100'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ((float) $this->input('discount', 0) > (float) $this->input('retail_price', 0)) {
                $validator->errors()->add('discount', 'The discount cannot exceed the retail price.');
            }

            $vehicleId = $this->route('vehicle');
            if (! $vehicleId && $this->route('sale')) {
                $vehicleId = Sale::query()->whereKey($this->route('sale'))->value('vehicle_id');
            }

            if ($vehicleId && (int) $this->input('trade_vehicle_id') === (int) $vehicleId) {
                $validator->errors()->add('trade_vehicle_id', 'The sold vehicle cannot also be its own trade-in.');
            }
        }];
    }
}
