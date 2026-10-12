<?php

namespace App\Http\Requests\JobCards;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveJobCardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $firstRegistration = trim((string) $this->input('date_first_reg'));

        if (preg_match('/^\d{4}-\d{2}-\d{2}(?:T|\s)/', $firstRegistration) === 1) {
            $firstRegistration = substr($firstRegistration, 0, 10);
        }

        $this->merge(['date_first_reg' => $firstRegistration]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'contact_id' => ['nullable', 'integer', 'min:1'],
            'link_vehicle_to_contact' => ['sometimes', 'boolean'],
            'reassign_vehicle_contact' => ['sometimes', 'boolean'],
            'vehicle_id' => ['nullable', 'integer', 'min:1'],
            'registration' => ['required', 'string', 'max:255'],
            'vehicle_make' => ['nullable', 'string', 'max:255'],
            'vehicle_model' => ['nullable', 'string', 'max:255'],
            'vehicle_trim' => ['nullable', 'string', 'max:255'],
            'vehicle_vin' => ['nullable', 'string', 'max:255'],
            'vehicle_engine' => ['nullable', 'string', 'max:10'],
            'vehicle_fuel' => ['nullable', 'string', 'max:50'],
            'date_first_reg' => ['nullable', 'date_format:Y-m-d'],
            'previous_registration' => ['nullable', 'string', 'max:100'],
            'date' => ['required', 'date_format:Y-m-d\TH:i'],
            'status' => ['required', 'in:active'],
            'priority' => ['required', 'integer', 'between:0,2'],
            'job_card_pipeline_id' => ['nullable', 'integer', 'min:1'],
            'job_card_work_category_id' => [Rule::requiredIf((bool) $this->user()?->dealer?->closed_pipeline_enabled), 'nullable', 'integer', 'min:1'],
            'warranty_partner_id' => ['nullable', 'integer', 'min:1'],
            'reference' => ['nullable', 'string', 'max:255'],
            'claim_number' => ['nullable', 'string', 'max:255'],
            'instructions' => ['nullable', 'string', 'max:10000'],
            'job_description' => ['nullable', 'string', 'max:2000'],
            'advisor_notes' => ['nullable', 'string', 'max:2000'],
            'technician_id' => ['nullable', 'integer', 'min:1'],
            'odometer' => ['nullable', 'integer', 'min:0'],
            'odometer_type' => ['nullable', 'in:km,miles'],
            'next_service' => ['nullable', 'date_format:Y-m-d'],
            'next_service_odometer' => ['nullable', 'integer', 'min:0'],
            'next_service_odometer_type' => ['nullable', 'in:km,miles'],
            'faults' => ['present', 'array', 'max:50'],
            'faults.*' => ['required', 'string', 'max:1000'],
            'lines' => ['present', 'array', 'max:200'],
            'lines.*.item_type' => ['required', 'in:part,cost'],
            'lines.*.item_id' => ['required', 'integer', 'min:1'],
            'lines.*.description' => ['required', 'string', 'max:1000'],
            'lines.*.additional_description' => ['nullable', 'string', 'max:10000'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999.99'],
            'lines.*.unit_price_net' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'lines.*.discount_rate' => ['required', 'numeric', 'between:0,100'],
            'lines.*.vat_type_id' => ['nullable', 'integer', 'min:1'],
            'lines.*.vat_rate' => ['required', 'numeric', 'between:0,100'],
            'schedules' => ['present', 'array', 'max:50'],
            'schedules.*.id' => ['nullable', 'integer', 'min:1'],
            'schedules.*.user_id' => ['required', 'integer', 'min:1'],
            'schedules.*.start' => ['required', 'date_format:Y-m-d\TH:i'],
            'schedules.*.length' => ['required', 'integer', 'between:5,1440'],
            'schedules.*.details' => ['nullable', 'string', 'max:200'],
            'vehicle_detail' => ['present', 'array'],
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
        ];
    }

    public function attributes(): array
    {
        return ['job_card_work_category_id' => 'closed pipeline'];
    }
}
