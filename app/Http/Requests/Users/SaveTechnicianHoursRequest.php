<?php

namespace App\Http\Requests\Users;

use Illuminate\Foundation\Http\FormRequest;

final class SaveTechnicianHoursRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'week_start' => ['required', 'date_format:Y-m-d'],
            'carry_over' => ['required', 'boolean'],
            'hours' => ['required', 'array:mon,tue,wed,thu,fri,sat,sun'],
            'hours.*' => ['required', 'array:available,unavailable,holiday'],
            'hours.*.*' => ['required', 'numeric', 'min:0', 'max:12', 'multiple_of:0.25'],
        ];
    }
}
