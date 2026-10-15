<?php

namespace App\Http\Requests\VehicleSales;

use App\Sales\VehicleSaleAccessories;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class PreviewVehicleSaleFinancialsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasOperationalPermission('sales manager') ?? false;
    }

    public function rules(): array
    {
        $dealerId = (int) $this->user()?->dealer_id;

        return [
            'sale_date' => ['required', 'date_format:Y-m-d'],
            'vat_type_id' => ['required', 'integer', Rule::exists('vat_types', 'id')->where(fn ($query) => $query
                ->where('dealer_id', $dealerId)->where('status', 'active')->where('type', 'sales'))],
            'retail_price' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'discount' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'finance_subsidy' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'charges' => ['array', 'max:50'],
            'charges.*.net_amount' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'charges.*.vat_rate' => ['required', 'numeric', 'min:0', 'max:100'],
        ] + VehicleSaleAccessories::rules();
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ((float) $this->input('discount', 0) > (float) $this->input('retail_price', 0)) {
                $validator->errors()->add('discount', 'The discount cannot exceed the retail price.');
            }
        }];
    }
}
