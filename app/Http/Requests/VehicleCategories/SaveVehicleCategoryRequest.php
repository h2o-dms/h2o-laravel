<?php

namespace App\Http\Requests\VehicleCategories;

use App\Models\VehicleType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveVehicleCategoryRequest extends FormRequest
{
    public const TYPES = [
        'new vehicle',
        'used vehicle',
        'balance sheet vehicle',
        'other vehicle',
        'vehicles for hire',
    ];

    public function authorize(): bool
    {
        return $this->user()?->can('create', VehicleType::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'type' => mb_strtolower(trim((string) $this->input('type'))),
            'xero_purchase_code' => trim((string) $this->input('xero_purchase_code')),
            'xero_sales_code' => trim((string) $this->input('xero_sales_code')),
            'include_current_stock_calc' => $this->boolean('include_current_stock_calc'),
            'include_days_in_stock_calc' => $this->boolean('include_days_in_stock_calc'),
            'include_vehicle_stock_calc' => $this->boolean('include_vehicle_stock_calc'),
            'include_retail_average_calc' => $this->boolean('include_retail_average_calc'),
            'include_sold_days_in_stock_calc' => $this->boolean('include_sold_days_in_stock_calc'),
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('vehicle_types', 'name')
                    ->ignore((int) ($this->route('vehicleCategory') ?? 0) ?: null)
                    ->where(fn ($query) => $query
                        ->where('dealer_id', $this->user()?->dealer_id)
                        ->where('status', 'active')),
            ],
            'type' => ['required', Rule::in(self::TYPES)],
            'xero_purchase_code' => ['nullable', 'string', 'max:100'],
            'xero_sales_code' => ['nullable', 'string', 'max:100'],
            'xero_purchase_margin_code' => ['sometimes', 'nullable', 'string', 'max:100'],
            'xero_sales_margin_code' => ['sometimes', 'nullable', 'string', 'max:100'],
            'xero_purchase_qualifying_code' => ['sometimes', 'nullable', 'string', 'max:100'],
            'xero_sales_qualifying_code' => ['sometimes', 'nullable', 'string', 'max:100'],
            'include_current_stock_calc' => ['required', 'boolean'],
            'include_days_in_stock_calc' => ['required', 'boolean'],
            'include_vehicle_stock_calc' => ['required', 'boolean'],
            'include_retail_average_calc' => ['required', 'boolean'],
            'include_sold_days_in_stock_calc' => ['required', 'boolean'],
        ];
    }

    /** @return array<string, mixed> */
    public function attributesForModel(): array
    {
        $data = $this->validated();

        return array_intersect_key($data, array_flip(['xero_purchase_margin_code', 'xero_sales_margin_code', 'xero_purchase_qualifying_code', 'xero_sales_qualifying_code'])) + [
            'name' => $data['name'],
            'type' => $data['type'],
            'xero_p_code' => $data['xero_purchase_code'] ?: null,
            'xero_s_code' => $data['xero_sales_code'] ?: null,
            'include_current_stock_calc' => $data['include_current_stock_calc'],
            'include_days_in_stock_calc' => $data['include_days_in_stock_calc'],
            'include_vehicle_stock_calc' => $data['include_vehicle_stock_calc'],
            'include_retail_average_calc' => $data['include_retail_average_calc'],
            'include_sold_days_in_stock_calc' => $data['include_sold_days_in_stock_calc'],
        ];
    }
}
