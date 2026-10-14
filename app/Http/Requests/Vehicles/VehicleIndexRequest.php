<?php

namespace App\Http\Requests\Vehicles;

use App\ListViews\ListSorting;
use App\Models\Vehicle;
use App\Vehicles\VehicleStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VehicleIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Vehicle::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_column(VehicleStatus::stockFilterOptions(), 'value'))],
            'vehicle_type_id' => ['nullable', 'integer', 'min:1'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'ready_for_sale' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'string', app(ListSorting::class)->rule('vehicles', ['newest', 'oldest', 'stock_number', 'price_asc', 'price_desc'])],
            'per_page' => ['nullable', 'integer', Rule::in([25, 50, 100, 200])],
        ];
    }

    /** @return array<string, mixed> */
    public function filters(): array
    {
        return [
            'search' => trim((string) $this->validated('search', '')) ?: null,
            'status' => $this->validated('status'),
            'vehicle_type_id' => $this->integer('vehicle_type_id') ?: null,
            'category_id' => $this->integer('category_id') ?: null,
            'ready_for_sale' => $this->has('ready_for_sale') ? $this->boolean('ready_for_sale') : null,
            'sort' => $this->validated('sort', 'newest'),
            'per_page' => $this->integer('per_page') ?: 25,
        ];
    }
}
