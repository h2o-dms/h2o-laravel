<?php

namespace App\Http\Requests\VatRates;

use App\ListViews\ListSorting;
use App\Models\VatType;
use App\VatRates\VatRateScheme;
use App\VatRates\VatRateType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class VatRateIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', VatType::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::enum(VatRateType::class)],
            'scheme' => ['nullable', Rule::enum(VatRateScheme::class)],
            'parts' => ['nullable', 'in:retail,service,not_parts'],
            'status' => ['nullable', 'in:active,archived'],
            'sort' => ['nullable', 'string', app(ListSorting::class)->rule('vat_rates', ['name', 'newest', 'type', 'rate_high', 'rate_low'])],
            'per_page' => ['nullable', 'integer', 'in:25,50,100'],
        ];
    }
}
