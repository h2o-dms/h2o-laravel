<?php

namespace App\Http\Requests\Analytics;

use Illuminate\Foundation\Http\FormRequest;

final class AnalyticsFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canAccessApp() ?? false;
    }

    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'department' => ['nullable', 'in:all,sales,service,compare'],
            'compare' => ['nullable', 'in:target,previous_period,previous_year'],
            'salesperson_id' => ['nullable', 'integer', 'min:1'],
            'technician_id' => ['nullable', 'integer', 'min:1'],
            'vehicle_type_id' => ['nullable', 'integer', 'min:1'],
            'work_category_id' => ['nullable', 'integer', 'min:1'],
            'closed_pipeline_id' => ['nullable', 'integer', 'min:1'],
            'pipeline_id' => ['nullable', 'integer', 'min:1'],
            'fuel' => ['nullable', 'string', 'max:80'],
        ];
    }

    /** @return array<string, mixed> */
    public function filters(): array
    {
        return array_filter($this->validated(), static fn (mixed $value): bool => filled($value));
    }
}
