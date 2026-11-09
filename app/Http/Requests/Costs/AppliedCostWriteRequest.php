<?php

namespace App\Http\Requests\Costs;

use App\Models\Cost;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

abstract class AppliedCostWriteRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'description' => trim((string) $this->input('description')),
        ]);
    }

    public function rules(): array
    {
        $dealerId = (int) $this->user()?->dealer_id;

        return [
            'cost_id' => [
                'required',
                'integer',
                Rule::exists('costs', 'id')->where(fn ($query) => $query
                    ->where('dealer_id', $dealerId)
                    ->where('status', 'active')->whereNotIn('category_key', ['overhead', 'transactions', 'quote_add_on'])),
            ],
            'net_amount' => ['required', 'decimal:0,2', 'min:0.01', 'max:999999999999.99'],
            'date_applied' => ['required', 'date_format:Y-m-d'],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function selectedCost(): Cost
    {
        return Cost::query()
            ->forCurrentDealer()
            ->where('status', 'active')->whereNotIn('category_key', ['overhead', 'transactions', 'quote_add_on'])
            ->findOrFail($this->integer('cost_id'));
    }
}
