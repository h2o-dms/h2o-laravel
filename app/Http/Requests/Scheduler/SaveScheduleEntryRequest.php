<?php

namespace App\Http\Requests\Scheduler;

use Illuminate\Foundation\Http\FormRequest;

final class SaveScheduleEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'job_card_id' => ['required', 'integer', 'min:1'],
            'technician_id' => ['required', 'integer', 'min:1'],
            'start' => ['required', 'date_format:Y-m-d\TH:i'],
            'expected_start' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'length' => ['required', 'integer', 'between:5,1440'],
            'details' => ['nullable', 'string', 'max:200'],
            'status' => ['required', 'in:active,complete'],
        ];
    }
}
