<?php

namespace App\Http\Requests\Costs;

use App\Costs\CostCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

abstract class CostWriteRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'description' => trim((string) $this->input('description')),
            'is_internal_warranty' => $this->boolean('is_internal_warranty'),
            'category' => mb_strtolower(trim((string) $this->input('category'))),
            'xero_code' => trim((string) $this->input('xero_code')),
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'category' => ['required', Rule::enum(CostCategory::class)],
            'default_amount' => ['required', 'decimal:0,2', 'min:0', 'max:999999999999.99'],
            'is_internal_warranty' => ['required', 'boolean'],
            'vat_rate' => ['required', 'decimal:0,2', 'min:0', 'max:100'],
            'xero_code' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, mixed> */
    public function costAttributes(): array
    {
        $data = $this->validated();
        $category = CostCategory::from($data['category']);
        $hasNoAccountMapping = in_array($category, [
            CostCategory::Administration,
            CostCategory::QuoteAddOn,
        ], true);

        return [
            'name' => $data['name'],
            'description' => $data['description'] ?? '',
            'category_key' => $category,
            'category' => $category->label(),
            'default_amount' => $data['default_amount'],
            'is_internal_warranty' => $data['is_internal_warranty'],
            'vat_rate' => $category === CostCategory::TaxesAndCharges
                ? '0.00'
                : $data['vat_rate'],
            'xero_code' => $hasNoAccountMapping
                ? null
                : ($data['xero_code'] ?: null),
        ];
    }
}
