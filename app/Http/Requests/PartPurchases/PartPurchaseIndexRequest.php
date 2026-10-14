<?php

namespace App\Http\Requests\PartPurchases;

use App\ListViews\ListSorting;
use App\Models\PartPurchase;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PartPurchaseIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', PartPurchase::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::in(['invoice', 'credit_note'])],
            'xero' => ['nullable', Rule::in(['synced', 'not_synced'])],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'sort' => ['nullable', 'string', app(ListSorting::class)->rule('part_purchases', ['newest', 'oldest', 'supplier', 'gross_high', 'gross_low'])],
            'per_page' => ['nullable', 'integer', 'in:25,50,100'],
        ];
    }
}
