<?php

namespace App\Http\Requests\JobCards;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateTechnicianJobCardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'vehicle_detail' => ['required', 'array'],
            'vehicle_detail.mileage' => ['nullable', 'string', 'max:100'],
            'vehicle_detail.odometer_type' => ['nullable', 'in:km,miles'],
            'vehicle_detail.tyre_size' => ['nullable', 'string', 'max:100'],
            'vehicle_detail.lf' => ['nullable', 'string', 'max:100'],
            'vehicle_detail.rf' => ['nullable', 'string', 'max:100'],
            'vehicle_detail.lr' => ['nullable', 'string', 'max:100'],
            'vehicle_detail.rr' => ['nullable', 'string', 'max:100'],
            'vehicle_detail.spare' => ['nullable', 'string', 'max:100'],
            'vehicle_detail.nut_location' => ['nullable', 'string', 'max:100'],
            'vehicle_detail.fb' => ['nullable', 'string', 'max:100'],
            'vehicle_detail.rb' => ['nullable', 'string', 'max:100'],
            'vehicle_detail.oil_type' => ['nullable', 'string', 'max:100'],
            'vehicle_detail.oil_amount' => ['nullable', 'string', 'max:100'],
            'vehicle_detail.gear_oil' => ['nullable', 'string', 'max:100'],
            'vehicle_detail.coolant_amount' => ['nullable', 'string', 'max:100'],
            'vehicle_detail.ad_blue_amount' => ['nullable', 'string', 'max:100'],
            'work_carried_out' => ['present', 'array', 'max:50'],
            'work_carried_out.*' => ['required', 'string', 'max:1000'],
            'work_outstanding' => ['present', 'array', 'max:50'],
            'work_outstanding.*' => ['required', 'string', 'max:2000'],
        ];
    }
}
