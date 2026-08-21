<?php

namespace App\Http\Requests\Quotes;

use App\Models\Quote;
use App\Quotes\QuoteLineType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreQuoteTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Quote::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.item_type' => ['required', Rule::enum(QuoteLineType::class)],
            'lines.*.item_id' => ['nullable', 'integer', 'min:1'],
            'lines.*.item_code' => ['nullable', 'string', 'max:255'],
            'lines.*.description' => ['required', 'string', 'max:1000'],
            'lines.*.additional_description' => ['nullable', 'string', 'max:10000'],
            'lines.*.quantity' => ['required', 'decimal:0,3', 'gt:0'],
            'lines.*.unit_price_net' => ['required', 'decimal:0,2', 'min:0'],
            'lines.*.discount_rate' => ['required', 'decimal:0,2', 'between:0,100'],
            'lines.*.vat_rate' => ['required', 'decimal:0,2', 'between:0,100'],
        ];
    }
}
