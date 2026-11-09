<?php

namespace App\Http\Requests\Vehicles;

use App\Models\Dealer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class DemoVehicleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $dealerId = (int) $this->user()->dealer_id;
        $dealer = Dealer::query()->findOrFail($dealerId);

        return [
            'sale_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', ...($dealer->active_period_start ? ['after_or_equal:'.$dealer->active_period_start->toDateString()] : []), ...($dealer->active_period_end ? ['before_or_equal:'.$dealer->active_period_end->toDateString()] : [])],
            'sale_price' => ['required', 'decimal:0,2', 'min:0.01', 'max:99999999.99'],
            'vehicle_type_id' => ['required', 'integer', Rule::exists('vehicle_types', 'id')->where('dealer_id', $dealerId)->where('status', 'active')],
            'vat_type_id' => ['required', 'integer', Rule::exists('vat_types', 'id')->where('dealer_id', $dealerId)->where('status', 'active')->where('type', 'purchases')->where('parts', 0)],
            'advertise' => ['required', 'boolean'],
        ];
    }
}
