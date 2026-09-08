<?php

namespace App\Http\Requests\Costs;

use App\Costs\CostCategory;
use App\Models\Cost;
use App\Models\VatType;
use App\VatRates\VatRateType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Validator;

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
            'purchase_vat_type_id' => $this->integer('purchase_vat_type_id') ?: null,
            'sales_vat_type_id' => $this->integer('sales_vat_type_id') ?: null,
            'overhead_vat_type_id' => $this->integer('overhead_vat_type_id') ?: null,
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
            'purchase_vat_type_id' => ['nullable', 'integer', $this->vatTypeRule(
                'purchase_vat_type_id',
                VatRateType::Purchases,
            )],
            'sales_vat_type_id' => ['nullable', 'integer', $this->vatTypeRule(
                'sales_vat_type_id',
                VatRateType::Sales,
            )],
            'overhead_vat_type_id' => ['nullable', 'integer', $this->vatTypeRule(
                'overhead_vat_type_id',
                VatRateType::Overheads,
            )],
            'xero_code' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $category = CostCategory::from($this->validated('category'));

            foreach ($this->vatFields() as $field => $type) {
                $id = $this->integer($field);

                if ($id === 0) {
                    continue;
                }

                $vatType = VatType::query()
                    ->where('dealer_id', (int) $this->user()?->dealer_id)
                    ->where('type', $type->value)
                    ->find($id);

                if ($vatType === null) {
                    continue;
                }

                $existingCost = $this->existingCost();
                $isExistingDefault = $existingCost?->{$field} === $id
                    && $existingCost->category_key === $category;
                $categories = $vatType->cost_categories ?? [];

                if (! $isExistingDefault && ! in_array($category->value, $categories, true)) {
                    $validator->errors()->add(
                        $field,
                        "This VAT rate is not available for the {$category->label()} cost category.",
                    );
                }
            }
        });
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

        $vatTypes = VatType::query()
            ->where('dealer_id', (int) $this->user()?->dealer_id)
            ->whereIn('id', array_filter([
                $data['purchase_vat_type_id'] ?? null,
                $data['sales_vat_type_id'] ?? null,
                $data['overhead_vat_type_id'] ?? null,
            ]))
            ->get()
            ->keyBy('id');
        $defaultVatType = $vatTypes->get($data['purchase_vat_type_id'] ?? 0)
            ?? $vatTypes->get($data['sales_vat_type_id'] ?? 0)
            ?? $vatTypes->get($data['overhead_vat_type_id'] ?? 0);

        return [
            'name' => $data['name'],
            'description' => $data['description'] ?? '',
            'category_key' => $category,
            'category' => $category->label(),
            'default_amount' => $data['default_amount'],
            'is_internal_warranty' => $data['is_internal_warranty'],
            'vat_rate' => $category === CostCategory::TaxesAndCharges
                ? '0.00'
                : ($defaultVatType?->rate ?? $data['vat_rate']),
            'purchase_vat_type_id' => $data['purchase_vat_type_id'] ?? null,
            'sales_vat_type_id' => $data['sales_vat_type_id'] ?? null,
            'overhead_vat_type_id' => $data['overhead_vat_type_id'] ?? null,
            'xero_code' => $hasNoAccountMapping
                ? null
                : ($data['xero_code'] ?: null),
        ];
    }

    private function vatTypeRule(string $field, VatRateType $type): Exists
    {
        $existingId = $this->existingCost()?->{$field};

        return Rule::exists('vat_types', 'id')->where(function ($query) use ($existingId, $type): void {
            $query
                ->where('dealer_id', (int) $this->user()?->dealer_id)
                ->where('type', $type->value)
                ->where(function ($query) use ($existingId): void {
                    $query->where('status', 'active');

                    if ($existingId) {
                        $query->orWhere('id', $existingId);
                    }
                });
        });
    }

    /** @return array<string, VatRateType> */
    private function vatFields(): array
    {
        return [
            'purchase_vat_type_id' => VatRateType::Purchases,
            'sales_vat_type_id' => VatRateType::Sales,
            'overhead_vat_type_id' => VatRateType::Overheads,
        ];
    }

    private function existingCost(): ?Cost
    {
        if (! $this->route('cost')) {
            return null;
        }

        return once(fn (): ?Cost => Cost::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->find($this->route('cost')));
    }
}
