<?php

namespace App\Http\Requests\StockLists;

use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveStockListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Category::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['name' => trim((string) $this->input('name'))]);
    }

    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('categories', 'name')
                    ->ignore((int) ($this->route('stockList') ?? 0) ?: null)
                    ->where(fn ($query) => $query
                        ->where('dealer_id', $this->user()?->dealer_id)
                        ->where('status', 'active')),
            ],
            'order' => ['required', 'integer', 'min:0', 'max:9999'],
        ];
    }
}
