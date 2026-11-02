<?php

namespace App\Http\Requests\VatRates;

use App\Costs\CostCategory;
use App\Models\VatType;
use App\VatRates\VatRateScheme;
use App\VatRates\VatRateType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

abstract class VatRateWriteRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'type' => mb_strtolower(trim((string) $this->input('type'))),
            'scheme' => mb_strtolower(trim((string) $this->input('scheme'))),
            'parts_type' => mb_strtolower(trim((string) $this->input('parts_type'))),
            'cost_categories' => array_values(array_unique(array_filter(
                (array) $this->input('cost_categories', []),
                static fn (mixed $category): bool => is_string($category) && $category !== '',
            ))),
        ]);
    }

    public function rules(): array
    {
        $dealerId = (int) $this->user()?->dealer_id;

        return [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(VatRateType::class)],
            'scheme' => ['required', Rule::enum(VatRateScheme::class)],
            'rate' => ['required', 'decimal:0,2', 'min:0', 'max:100'],
            'parts' => ['required', 'boolean'],
            'parts_type' => ['nullable', 'required_if:parts,true,1', 'in:retail,service'],
            'cost_categories' => ['present', 'array'],
            'cost_categories.*' => [Rule::enum(CostCategory::class)],
            'applies_to_vehicles' => ['required', 'boolean'],
            'include_in_tax_report' => ['required', 'boolean'],
            'replacement_of_id' => [
                'nullable',
                'integer',
                Rule::exists('vat_types', 'id')->where(fn ($query) => $query
                    ->where('dealer_id', $dealerId)
                    ->where('status', '!=', 'deleted')),
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if (in_array($this->input('type'), VatRateType::Overheads->compatibleTypes(), true)
                && $this->input('scheme') !== VatRateScheme::Qualifying->value) {
                $validator->errors()->add('scheme', 'Overhead and transaction VAT rates must use the VAT Qualifying scheme.');
            }

            if ($this->boolean('parts')
                && $this->input('scheme') !== VatRateScheme::Qualifying->value) {
                $validator->errors()->add('parts', 'Parts VAT rates must use the VAT Qualifying scheme.');
            }

            if ($this->duplicateActiveNameExists()) {
                $validator->errors()->add('name', 'An active VAT rate with this name already exists for the dealer.');
            }

            $this->validateReplacement($validator);
        });
    }

    /** @return array<string, mixed> */
    public function vatRateAttributes(): array
    {
        $data = $this->validated();
        $parts = (bool) $data['parts']
            && $data['scheme'] === VatRateScheme::Qualifying->value
            && ! in_array($data['type'], VatRateType::Overheads->compatibleTypes(), true);

        return [
            'name' => $data['name'],
            'type' => $data['type'],
            'scheme' => $data['scheme'],
            'rate' => $data['scheme'] === VatRateScheme::Margin->value && $data['applies_to_vehicles']
                ? '0.00'
                : $data['rate'],
            'parts' => $parts,
            'parts_type' => $parts ? $data['parts_type'] : null,
            'cost_categories' => array_values($data['cost_categories']),
            'applies_to_vehicles' => (bool) $data['applies_to_vehicles'],
            'include_in_tax_report' => (bool) $data['include_in_tax_report'],
        ];
    }

    protected function managedVatRateId(): ?int
    {
        $vatRate = $this->route('vatRate');

        return is_numeric($vatRate) ? (int) $vatRate : null;
    }

    protected function managedVatRate(): ?VatType
    {
        $id = $this->managedVatRateId();

        return $id === null
            ? null
            : VatType::query()->forCurrentDealer()->where('status', '!=', 'deleted')->find($id);
    }

    private function duplicateActiveNameExists(): bool
    {
        return VatType::query()
            ->forCurrentDealer()
            ->where('status', 'active')
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim((string) $this->input('name')))])
            ->when($this->managedVatRateId(), fn ($query, int $id) => $query->whereKeyNot($id))
            ->when($this->integer('replacement_of_id'), fn ($query, int $id) => $query->whereKeyNot($id))
            ->exists();
    }

    private function validateReplacement(Validator $validator): void
    {
        $sourceId = $this->integer('replacement_of_id');

        if ($sourceId === 0) {
            return;
        }

        $source = VatType::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->find($sourceId);

        if ($source === null) {
            return;
        }

        if ($this->input('type') !== $source->type) {
            $validator->errors()->add('type', 'A replacement must keep the same VAT type.');
        }

        if ($this->input('scheme') !== $source->scheme) {
            $validator->errors()->add('scheme', 'A replacement must keep the same VAT scheme.');
        }

        if ($source->parts
            && (! $this->boolean('parts') || $this->input('parts_type') !== $source->parts_type)) {
            $validator->errors()->add('parts', 'A replacement must preserve the existing Parts scope.');
        }

        if ($source->applies_to_vehicles && ! $this->boolean('applies_to_vehicles')) {
            $validator->errors()->add('applies_to_vehicles', 'A replacement must preserve the Vehicles scope.');
        }

        if (array_diff($source->cost_categories ?? [], (array) $this->input('cost_categories', [])) !== []) {
            $validator->errors()->add('cost_categories', 'A replacement must preserve existing cost category scopes.');
        }
    }
}
