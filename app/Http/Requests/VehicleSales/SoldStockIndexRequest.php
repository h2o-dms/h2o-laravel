<?php

namespace App\Http\Requests\VehicleSales;

use App\ListViews\ListSorting;
use App\Models\Sale;
use App\Sales\VehicleSaleStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SoldStockIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Sale::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(VehicleSaleStatus::values())],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
            'sort' => ['nullable', 'string', app(ListSorting::class)->rule('sold_vehicles', ['newest', 'oldest', 'price_asc', 'price_desc'])],
            'per_page' => ['nullable', 'integer', Rule::in([25, 50, 100, 200])],
        ];
    }

    /** @return array<string, mixed> */
    public function filters(): array
    {
        return [
            'search' => trim((string) $this->validated('search', '')) ?: null,
            'status' => $this->validated('status'),
            'date_from' => $this->validated('date_from'),
            'date_to' => $this->validated('date_to'),
            'sort' => $this->validated('sort', 'newest'),
            'per_page' => $this->integer('per_page') ?: 25,
        ];
    }
}
