<?php

namespace App\Http\Requests\VatRates;

use Illuminate\Validation\Validator;

final class UpdateVatRateRequest extends VatRateWriteRequest
{
    public function authorize(): bool
    {
        $vatRate = $this->managedVatRate();

        return $vatRate !== null
            && ($this->user()?->can('update', $vatRate) ?? false);
    }

    public function withValidator(Validator $validator): void
    {
        parent::withValidator($validator);

        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $vatRate = $this->managedVatRate();

            if ($vatRate === null || ! $vatRate->isInUse()) {
                return;
            }

            if ($this->input('type') !== $vatRate->type) {
                $validator->errors()->add('type', 'The type cannot be changed after this VAT rate is used.');
            }

            if ($this->input('scheme') !== $vatRate->scheme) {
                $validator->errors()->add('scheme', 'The scheme cannot be changed after this VAT rate is used.');
            }

            if (round((float) $this->input('rate'), 2) !== round((float) $vatRate->rate, 2)) {
                $validator->errors()->add('rate', 'The rate cannot be changed after this VAT rate is used.');
            }

            if ($vatRate->parts && ! $this->boolean('parts')) {
                $validator->errors()->add('parts', 'The Parts scope cannot be removed after this VAT rate is used.');
            }

            if ($vatRate->parts && $this->input('parts_type') !== $vatRate->parts_type) {
                $validator->errors()->add('parts_type', 'The existing Parts context cannot be changed after this VAT rate is used.');
            }

            if ($vatRate->applies_to_vehicles && ! $this->boolean('applies_to_vehicles')) {
                $validator->errors()->add('applies_to_vehicles', 'The Vehicles scope cannot be removed after this VAT rate is used.');
            }

            $removedCategories = array_diff(
                $vatRate->cost_categories ?? [],
                (array) $this->input('cost_categories', []),
            );

            if ($removedCategories !== []) {
                $validator->errors()->add('cost_categories', 'Existing cost category scopes cannot be removed after this VAT rate is used.');
            }
        });
    }
}
